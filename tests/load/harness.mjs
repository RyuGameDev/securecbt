import { readFileSync,existsSync,mkdtempSync,unlinkSync,rmdirSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { spawn,spawnSync } from 'node:child_process'
import { setTimeout as delay } from 'node:timers/promises'
import { request } from 'node:http'
import { createServer } from 'node:net'
import { join,relative } from 'node:path'
import { CookieJar } from 'tough-cookie'
import mysql from 'mysql2/promise'
import { randomUUID } from 'node:crypto'

const getJSON=path=>JSON.parse(readFileSync(path,'utf8').replace(/^\uFEFF/,''))
export const host='127.0.0.1'
const root=fileURLToPath(new URL('../../web/',import.meta.url))
const base=process.env.CBT_URL
if(!/^http:\/\/127\.0\.0\.1:\d{4,5}$/.test(base||'') || !process.env.CBT_STATS || !process.env.CBT_ACCOUNTS)
  throw Error('Tetapkan CBT_URL, CBT_STATS dan CBT_ACCOUNTS untuk laboratorium lokal.')
export const demo=getJSON(process.env.CBT_ACCOUNTS)
const settings=getJSON(process.env.CBT_STATS)
const {user,password,port,database}=settings
const firstPort=Number(new URL(base).port)
if (firstPort<1024||firstPort>65000||settings.host!==host || !/^[a-zA-Z0-9_]+_load_test$/.test(database)
  || !user || user==='root' || !password || !Number.isInteger(port) || demo.students?.length!==500 ||
  demo.students[499].username!=='000500' || !demo.exam || demo.proctors?.length!==4 || existsSync(join(root,'bootstrap/cache/config.php')))
  throw Error('Diperlukan pangkalan data *_load_test pada loopback, pengguna terbatas, demo 500 akun dan tanpa config cache.')
const php=process.env.CBT_PHP||'php'
const hasOpcache=spawnSync(php,['-r',"echo extension_loaded('Zend OPcache')?'1':'0';"],{windowsHide:true,encoding:'utf8'}).stdout==='1'
const options=[...(!hasOpcache&&process.platform==='win32'&&process.env.CBT_LOAD_OPCACHE==='1'?['-d','zend_extension=php_opcache.dll']:[]),
  '-d','opcache.enable_cli=1','-d','opcache.validate_timestamps=0','-d','opcache.max_accelerated_files=20000']
const opcache=spawnSync(php,[...options,'-r',"echo function_exists('opcache_get_status')&&opcache_get_status(false)?'1':'0';"],{windowsHide:true,encoding:'utf8'}).stdout==='1'
const workers=Number(process.env.CBT_WORKERS||4)
if(!Number.isInteger(workers)||workers<2||workers>8) throw Error('Gunakan 2–8 worker lokal.')
const ports=Array.from({length:workers},(_,i)=>firstPort+i)
const children=[]
let generated
const removeCaches=()=>{
  if(!generated)return
  for(const name of ['config.php','routes.php']) {
    const file=join(generated,name)
    if(existsSync(file))unlinkSync(file)
  }
  rmdirSync(generated)
  generated=null
}
let cursor=0
const nextPort=()=>ports[(cursor++)%ports.length]
const retire=()=>{for(const c of children)if(c.exitCode===null&&!c.killed)c.kill()}
process.on('exit',()=>{retire();removeCaches()})
for(const signal of ['SIGINT','SIGTERM'])process.once(signal,()=>{retire();process.exit(1)})

async function available(port) {
  return new Promise((resolve,reject)=>{
    const server=createServer()
    server.on('error',()=>reject(Error('Port loopback '+port+' sudah dipakai.')))
    server.listen(port,host,()=>server.close(resolve))
  })
}

export async function laboratory(run) {
  const db=await mysql.createConnection({host,user,password,port,database,connectTimeout:5000})
  try {
    const [[record]]=await db.execute('SELECT COUNT(*) AS n FROM exam_participants AS p JOIN exams AS e ON e.id=p.exam_id WHERE p.exam_id=? AND e.mode="PRACTICE" AND e.state="scheduled" AND e.title="Latihan numerasi dan aljabar"',[demo.exam])
    if(record.n!==500)throw Error('Kohor sintetis tidak cocok.')
    await Promise.all(ports.map(available))
    const env={...process.env,APP_URL:base,APP_ENV:'local',APP_DEBUG:'false',DB_URL:'',DB_HOST:host,DB_PORT:String(port),
      DB_DATABASE:database, DB_USERNAME:user, DB_PASSWORD:password,DB_CONNECTION:'mysql',MEDIA_DISK:'local',
      EXAM_STRICT_MODE:'false', EXAM_ALLOW_REGULAR_BROWSER:'true',CACHE_STORE:'database',SESSION_DRIVER:'database',
      QUEUE_CONNECTION:'sync',SESSION_SECURE_COOKIE:'false'}
    const cached=process.env.CBT_LARAVEL_CACHE!=='0'
    if(cached){
      generated=mkdtempSync(join(root,'bootstrap/cache/cbt-test-'))
      env.APP_CONFIG_CACHE=relative(root,join(generated,'config.php'))
      env.APP_ROUTES_CACHE=relative(root,join(generated,'routes.php'))
      for(const action of ['config:cache','route:cache']) {
        const result=spawnSync(php,['artisan',action,'--no-interaction'],{cwd:root,env,windowsHide:true,encoding:'utf8'})
        if(result.status!==0) throw Error('Pembuatan cache gagal untuk '+action)
      }
    }
    for (const p of ports) {
      const child=spawn(php,[...options,'-S',host+':'+p,'../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'],
        {cwd:join(root,'public'),env,windowsHide:true,stdio:'ignore'})
      child.once('error',()=>{child.startFailed=true})
      children.push(child)
    }
    for(const p of ports) {
      let ready=false
      for(let i=0;i<40&&!ready;i++) {
        if(children.some(c=>c.exitCode!==null||c.startFailed))throw Error('Worker PHP tidak bisa dijalankan.')
        await delay(100)
        try {ready=(await fetch('http://'+host+':'+p+'/masuk',{redirect:'manual',signal:AbortSignal.timeout(5000)})).status===200}catch{}
      }
      if(!ready)throw Error('Worker tidak merespons pada '+p+'.')
    }
    await run(db,{workers,opcache,cached,workerPids:children.map(c=>c.pid)})
  } finally {
    retire()
    await db.end()
  }
}

let pending=0
export const metrics={calls:[],peak:0,reset(){this.calls=[];this.peak=0}}

export class Participant {
  constructor(credentials) {
    this.account=credentials
    this.jar=new CookieJar()
    this.token=null
    this.attempt=null
  }
  async http(label,path,data,options={}) {
    const start=performance.now(),port=nextPort()
    const timeout=process.env.CBT_LOAD_PROFILE==='paced' ? (path.startsWith('/siswa/ujian/')?12000:30000) : 120000
    const entry={label,ok:false,status:0}
    metrics.calls.push(entry)
    metrics.peak=Math.max(metrics.peak,++pending)
    try {
      const url=base+path
      const headers={host:new URL(base).host,accept:options.html?'text/html':'application/json',
        cookie:await this.jar.getCookieString(url),connection:'close'}
      if (this.token) headers['x-csrf-token']=this.token
      if (options.etag) headers['if-none-match']=options.etag
      let payload
      if (data) {
        payload=JSON.stringify(data)
        headers['content-type']='application/json'
        headers['content-length']=Buffer.byteLength(payload)
      }
      const response=await new Promise((resolve,reject)=>{
        const req=request({host,port,path,method:data?'POST':'GET',headers,agent:false,signal:AbortSignal.timeout(timeout)},res=>{
          const chunks=[]
          res.on('data',chunk=>chunks.push(chunk))
          res.on('error',reject)
          res.on('end',()=>resolve({status:res.statusCode,headers:res.headers,bytes:Buffer.concat(chunks)}))
        })
        req.on('error',reject)
        req.end(payload)
      })
      entry.status=response.status
      if(!(options.ok||[200]).includes(response.status))throw Error(label+' HTTP '+response.status)
      for (const cookie of response.headers['set-cookie']||[]) await this.jar.setCookie(cookie,url)
      let value
      if(options.image) {
        if(!response.headers['content-type']?.startsWith('image/') || !response.bytes.length) throw Error('Gambar tidak dapat dibaca.')
        value=response.bytes.length
      } else if(options.html) {
        value=response.bytes.toString('utf8')
        this.token=value.match(/<meta name="csrf-token" content="([^"]+)"/)?.[1]??this.token
      } else if(response.status!==304) value=JSON.parse(response.bytes.toString('utf8'))
      entry.ok=true
      return {status:response.status,body:value,etag:response.headers.etag}
    } catch(error) {
      throw Error(label+' gagal ('+(entry.status||error.code||error.name)+')')
    } finally {
      entry.ms=performance.now()-start
      pending--
    }
  }
  async login() {
    await this.http('formulir','/masuk',null,{html:true})
    await this.signIn()
    await this.home()
  }
  async signIn(){await this.http('login','/masuk',this.account,{html:true,ok:[302]})}
  async home(){await this.http('beranda','/beranda',null,{html:true})}
  async start(){
    const {body}=await this.http('mulai','/siswa/jadwal/'+demo.exam+'/mulai',{rules:1})
    if (!Number.isInteger(body.attempt))throw Error('Percobaan tidak tersimpan.')
    this.attempt=body.attempt
    return this.attempt
  }
  post(name,payload={},options={}){
    return this.http(options.metric||name,'/siswa/ujian/'+this.attempt+'/'+name,payload,options)
  }
  async question(position){
    const {body}=await this.post('soal',{position})
    if(!body?.question||body.question.position!==position||body.question.key_data)throw Error('Kontrak soal tidak sesuai.')
    this.q=body.question
    return this.q
  }
  answer() {
    const q=this.q
    const answer=({
      short:()=> 'Modus',numeric:()=>'-1',essay:()=> 'Eliminasi menghasilkan harga buku 7000 dan pulpen 3000.',
      multiple:()=>q.options.slice(0,2).map(o=>o.id),
      single:()=>q.options[0].id,boolean:()=>'true',
      matching:()=>Object.fromEntries(q.prompts.map((p,i)=>[p.id,q.options[i].id]))
    })[q.kind]()
    return {position:q.position,question_id:q.id,revision:q.revision,request_id:randomUUID(),flagged:false,answer}
  }
  async pictures(){
    const html=[this.q.body,...this.q.options.map(o=>o.html),...this.q.prompts.map(o=>o.html)].join(' ')
    const ids=[...new Set([...html.matchAll(/data-media="([a-f0-9-]{36})"/g)].map(m=>m[1]))]
    for (const id of ids) await this.post('gambar',{position:this.q.position,id},{image:true})
  }
  async action(other,action,generation){
    const path='/pengawasan/'+demo.exam+'/percobaan/'+other.attempt
    const {body}=await this.http('pengawas-'+action,path,{action,generation,reason:'Pemeriksaan beban sintetis',confirm:true})
    return body
  }
  async poll() {
    const response=await this.http('monitor','/pengawasan/'+demo.exam,null,{ok:[200,304],etag:this.tag})
    this.tag=response.etag
    if(response.status===200&&!response.body?.html)throw Error('Tabel pemantauan tidak tersedia.')
  }
}
