import { laboratory, demo, metrics, Participant } from './harness.mjs'
import { pacedClass } from './pace.mjs'
import { cpus,freemem,totalmem } from 'node:os'
import { writeFileSync } from 'node:fs'
import { setTimeout as delay } from 'node:timers/promises'

const paced=process.env.CBT_LOAD_PROFILE==='paced'
const cohorts=process.argv.length>2 ? process.argv.slice(2).map(Number) : (paced?[30,100]:[30,100,300,500])
if(!cohorts.length||new Set(cohorts).size!==cohorts.length||cohorts.some(n=>![30,100,300,500].includes(n)))
  throw Error('Pilih 30, 100, 300 atau 500. Tiap ukuran hanya boleh sekali.')
const reports=[]
const round=v=>Math.round(v*100)/100
const cpuTimes=()=>cpus().reduce(([idle,total],{times})=>[idle+times.idle,total+Object.values(times).reduce((a,b)=>a+b,0)],[0,0])
const cpuUse=(a,b)=>round(100*(1-(b[0]-a[0])/Math.max(1,b[1]-a[1])))
const mib=bytes=>round(bytes/1048576)
const used=()=>mib(totalmem()-freemem())
async function dbStatus(db){
  const [rows]=await db.query("SHOW GLOBAL STATUS WHERE Variable_name IN ('Questions','Threads_connected','Threads_running','Connections','Slow_queries','Innodb_deadlocks')")
  return Object.fromEntries(rows.map(r=>[r.Variable_name,Number(r.Value)]))
}
function summary(calls) {
  const sorted=calls.map(c=>c.ms).sort((a,b)=>a-b)
  const pct=p=>round(sorted[Math.max(0,Math.ceil(p*sorted.length)-1)]||0)
  const errors=calls.filter(c=>!c.ok).length
  const statuses={}
  for(const c of calls)statuses[c.status]=(statuses[c.status]||0)+1
  return {requests:calls.length,errors,errorPercent:round(errors*100/Math.max(1,calls.length)),
    avgMs:round(sorted.reduce((s,t)=>s+t,0)/Math.max(1,sorted.length)),p50Ms:pct(.5),p95Ms:pct(.95),p99Ms:pct(.99),maxMs:pct(1),statuses}
}

async function benchmark(db,workers,n,slowLimit,opcache,cached){
  const students=demo.students.slice(0,n).map(x=>new Participant(x))
  const proctors=demo.proctors.map(x=>new Participant(x))
  const startCPU=cpuTimes(),ram=used()
  const before=await dbStatus(db)
  metrics.reset()
  let peak=ram,peakDB=0,activeDB=0,peakCPU=0,lastCPU=startCPU,samples=0
  let sampling=false
  const sample=async()=>{
    if(sampling)return
    sampling=true
    try {
      const now=cpuTimes()
      peakCPU=Math.max(peakCPU,cpuUse(lastCPU,now))
      lastCPU=now
      peak=Math.max(peak,used())
      const status=await dbStatus(db)
      peakDB=Math.max(peakDB,status.Threads_connected)
      activeDB=Math.max(activeDB,status.Threads_running)
      samples++
    } finally {sampling=false}
  }
  const count=students.length
  const errors=[]
  const t0=performance.now()
  const timer=setInterval(()=>sample().catch(()=>errors.push('telemetri MySQL')),1000)
  let stopPoll=false,polling=null,plan=null
  const stage=async (label,actors,fn)=>{
    const responses=await Promise.allSettled(actors.map(fn))
    const failed=responses.filter(r=>r.status==='rejected')
    if(failed.length){
      errors.push(label+' gagal untuk '+failed.length+' akun, '+failed[0].reason.message)
      throw Error(label)
    }
  }
  const pulse=()=>stage('koneksi',students,async s=>{
    const {body}=await s.post('koneksi')
    if(body.status!=='IN_PROGRESS')throw Error('Status tidak aktif')
  })
  try {
    await stage('pengawas',proctors,p=>p.login())
    if(!paced) {
      await stage('formulir',students,s=>s.http('formulir','/masuk',null,{html:true}))
      await stage('login',students,s=>s.signIn())
      await stage('beranda',students,s=>s.home())
      console.log(n+' peserta berhasil masuk')
    }
    polling=(async()=>{
      let index=0
      while(!stopPoll){
        try { await proctors[index++%proctors.length].poll() }
        catch {errors.push('monitor')}
        for(let i=0;i<20&&!stopPoll;i++)await delay(100)
      }
    })()
    if(paced) {
      plan=await pacedClass(students,stage,errors)
    } else {
    await stage('mulai',students,s=>s.start())
    await pulse()
    const group=students.slice(0,Math.min(8,n))
    await stage('penguncian',group,async(s,i)=>{
      const state=(await s.post('koneksi')).body
      await proctors[i%proctors.length].action(s,'lock',state.generation)
      const locked=(await s.post('koneksi')).body
      if(locked.status!=='LOCKED')throw Error('Kunci tidak berlaku')
      const issued=await proctors[i%proctors.length].action(s,'code',locked.generation)
      s.code=issued.code
    })
    await stage('buka',group,async s=>{
      const {body}=await s.post('buka',{code:s.code});delete s.code
      if(body.status!=='IN_PROGRESS')throw Error('Belum dapat melanjutkan')
    })
    for(let position=1;position<=7;position++){
      await stage('soal',students,s=>s.question(position))
      await stage('media',students,s=>s.pictures())
      await stage('simpan',students,async(s,i)=>{
        const payload=s.answer()
        const response=await s.post('simpan',payload)
        if(position===1 && i%10===0) {
          // Simulasikan hilangnya tanda terima sesudah server memproses jawaban.
          const retry=await s.post('simpan',payload,{metric:'kirim-ulang'})
          if(!retry.body.duplicate || retry.body.revision!==response.body.revision)throw Error('Revisi berubah saat mengirim ulang')
        }
        if(response.body.revision!==1 || !response.body.answered)throw Error('Gagal menyimpan jawaban')
      })
      if(position%2===0) await pulse()
      console.log(n+' peserta menyimpan soal '+position)
    }
    await stage('pengumpulan',students,async s=>{
      const {body}=await s.post('kumpulkan',{confirm:true})
      if(body.status!=='SUBMITTED'||!body.receipt)throw Error('Tanda terima tidak ada')
    })
    }
    await stage('monitor',proctors,p=>p.poll())
    const [rows]=await db.query("SELECT COUNT(*) AS n, SUM(answered) AS total FROM exam_attempts WHERE id IN (?) AND status='SUBMITTED' AND active IS NULL",[students.map(s=>s.attempt)])
    if(rows[0].n!==count||Number(rows[0].total)!==7*count)errors.push('Rekonsiliasi akhir gagal')
  } catch(error) {
    if(!errors.length)errors.push(error.message)
  } finally {
    stopPoll=true
    clearInterval(timer)
    if(polling)await polling
    while(sampling)await delay(10)
  }
  const elapsed=(performance.now()-t0)/1000
  const after=await dbStatus(db)
  const report={
    ...(paced?{profile:'paced',plan}:{}),
    students:n,workers,opcache,cached,complete:!errors.length,problems:[...new Set(errors)].slice(0,8),
    durationSeconds:round(elapsed),...summary(metrics.calls),requestsPerSecond:round(metrics.calls.length/elapsed),maxRequestsInFlight:metrics.peak,
    cpuHostPercent:cpuUse(startCPU,cpuTimes()),cpuHostPeakPercent:peakCPU,logicalCPUs:cpus().length,
    hostRamMiB:mib(totalmem()),initialUsedMiB:ram,peakUsedMiB:peak,peakDeltaMiB:round(peak-ram),
    db:{samples,deadlocks:after.Innodb_deadlocks===undefined?null:after.Innodb_deadlocks-before.Innodb_deadlocks,questions:after.Questions-before.Questions,slowThresholdSeconds:slowLimit,slowQueries:after.Slow_queries-before.Slow_queries,
      connections:after.Connections-before.Connections,peakConnected:peakDB,peakRunning:activeDB},
    endpoints:Object.fromEntries([...new Set(metrics.calls.map(x=>x.label))].map(label=>[label,summary(metrics.calls.filter(c=>c.label===label))]))
  }
  reports.push(report)
  const file=process.env.CBT_RESULT||'load-results.json'
  if(!file.endsWith('.json') || [process.env.CBT_STATS,process.env.CBT_ACCOUNTS].includes(file))throw Error('Gunakan berkas hasil .json tersendiri.')
  writeFileSync(file,JSON.stringify(reports,null,2)+'\n')
  console.log('Hasil '+n+' peserta, '+report.requests+' permintaan, p95 '+report.p95Ms+' ms, '+report.errors+' galat.')
  if(!report.complete||report.errors) throw Error('Tahap dihentikan. '+report.problems.join(', '))
}

await laboratory(async(db,{workers,opcache,cached})=>{
  const [[settings]]=await db.query('SELECT @@global.long_query_time AS threshold')
  for(const n of cohorts){
    await benchmark(db,workers,n,Number(settings.threshold),opcache,cached)
    if(freemem()<512*1048576)throw Error('Memori tersedia kurang dari 512 MiB. Hentikan sebelum tahap berikutnya.')
  }
})
