import { setTimeout as delay } from 'node:timers/promises'

// Kelompok bertahap dengan heartbeat mandiri. Kegagalan dibiarkan tercatat tanpa retry
// agar terlihat permintaan yang akan mencapai batas waktu UI.
export async function pacedClass(students,stage,errors) {
  let active=0, peak=0, completed=0, pulses=0
  const arrivalMs=375
  await stage('kelas bertahap',students,async(s,i)=>{
    await delay(arrivalMs*i)
    await s.login()
    await s.start()
    peak=Math.max(peak,++active)
    const stop=new AbortController()
    const ticker=(async()=>{
      let tick=0
      while(!stop.signal.aborted){
        const jitter=(i*379+tick++*853)%1401
        try {await delay(9300+jitter,null,{signal:stop.signal})}
        catch(e){ if(e.name==='AbortError')return; throw e }
        try {
          const {body}=await s.post('koneksi')
          if(body.status!=='IN_PROGRESS') errors.push('Status heartbeat berubah')
          pulses++
        }catch {errors.push('Heartbeat melewati batas waktu atau ditolak')}
      }
    })()
    try {
      for(let position=1;position<=7;position++) {
        await s.question(position)
        await s.pictures()
        await delay(12000+(i*1511+position*2671)%6001)
        const {body}=await s.post('simpan',s.answer())
        if(body.revision!==1 || !body.answered)throw Error('Revisi simpan tidak sesuai')
      }
      stop.abort()
      await ticker
      const {body}=await s.post('kumpulkan',{confirm:true})
      if(body.status!=='SUBMITTED'||!body.receipt)throw Error('Tanda terima tidak ada')
      completed++
      if(completed%10===0)console.log(completed+' dari '+students.length+' peserta bertahap mengumpulkan')
    } finally {
      stop.abort()
      await ticker
      active--
    }
  })
  return {arrivalMs,readingMs:[12000,18000],heartbeatMs:[9300,10700],workTimeoutMs:12000,
    peakActive:peak,completed,heartbeats:pulses}
}
