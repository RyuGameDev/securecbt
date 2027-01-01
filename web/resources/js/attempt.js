import { device, signedHeaders } from './android.js'
import { sebHeaders } from './seb.js'
import { monitor } from './browser-guard.js'
import { typeset } from './math.js'

const $ = id => document.getElementById(id)
const main = document.querySelector('[data-attempt]')
const config = main.dataset
const csrf = document.querySelector('meta[name="csrf-token"]').content
const android = config.client==='android'
const sequential = config.navigation === 'sequential'
const interval = Number(config.heartbeat)*1000
const count = Number(config.count)
const types = {single:'Pilih satu jawaban',multiple:'Pilih semua jawaban yang benar',boolean:'Tentukan benar atau salah',matching:'Pasangkan setiap pernyataan',short:'Isian singkat',numeric:'Isian angka',essay:'Esai'}
const sleep = ms=>new Promise(resolve=>setTimeout(resolve,ms))
const randomId = () => {
    if (crypto.randomUUID) return crypto.randomUUID()
    const data=crypto.getRandomValues(new Uint8Array(16))
    data[6]=(data[6]&15)|64
    data[8]=(data[8]&63)|128
    return Array.from(data,(b,i)=>([4,6,8,10].includes(i)?'-':'')+b.toString(16).padStart(2,'0')).join('')
}
const element = (tag, name, text) => {
    const el = document.createElement(tag)
    if (name) el.className = name
    if (tag==='i') el.setAttribute('aria-hidden','true')
    if (text != null) el.textContent = text
    return el
}
let deadline = performance.now()+(Number(config.deadline)-Number(config.now))*1000
let current, nav=[], urls=[], locked=false, done=false, busy=false, online=false, expired=false
let pending=false, storing=null, timer=null, lastContact=performance.now(), lastServer=0, conflict=false, loading=0
let pulseTimer, clockTimer, stateVersion=2*Number(config.generation)-(config.status==='LOCKED'?1:0)
const channels = { working:'working', disconnected:'connection-pane', locked:'exam-locked', done:'exam-done' }

function screen(which) {
    for (const [key,id] of Object.entries(channels)) $(id).hidden = key !== which
    if (which !== 'working' && $('confirmation').open) $('confirmation').close()
}
function alertUser(text='') {
    $('exam-alert').hidden = !text
    $('exam-alert').textContent = text
}
function markOnline(ok) {
    online=ok
    $('online').className = ok ? 'online' : 'offline'
    $('online').textContent = ok ? 'Terhubung' : 'Koneksi terganggu'
    if(ok) lastContact=performance.now()
}
function forget() {
    loading++
    current=null
    nav=[]
    $('body-question').replaceChildren()
    $('answer-input').replaceChildren()
    $('navigator').replaceChildren()
    urls.forEach(url=>URL.revokeObjectURL(url))
    urls=[]
}
function sessionState(data, roundTrip=0) {
    if (done) return
    if (typeof data.generation==='number' && !['EXPIRED','SUBMITTED'].includes(data.status)) {
        const next=data.generation*2-(data.status==='LOCKED'?1:0)
        if(next<stateVersion) { data.stale=true;return }
        stateVersion=next
    }
    if (data.now && data.now >= lastServer) {
        lastServer = data.now
        deadline = performance.now() + (data.deadline-data.now)*1000 - roundTrip/2
        if (data.deadline>data.now) expired=false
        tick()
    }
    if (data.status==='LOCKED' && !locked) {
        locked=true
        pending=false
        clearTimeout(timer)
        forget()
        screen('locked')
        $('save-state').textContent='Pengerjaan dijeda'
        main.dispatchEvent(new CustomEvent('exam:locked'))
    }
    if (['SUBMITTED','EXPIRED'].includes(data.status)) {
        done=true
        pending=false
        forget()
        clearTimeout(timer)
        clearTimeout(pulseTimer)
        clearInterval(clockTimer)
        screen('done')
        alertUser()
        $('save-state').textContent='Ujian dikumpulkan'
        $('receipt').textContent=(data.status==='EXPIRED'?'Waktu habis. Jawaban terakhir yang diterima server telah dikumpulkan.':'Pengumpulan berhasil.')+(data.receipt?' Waktu server '+data.receipt+'.':'')
        if(config.client==='seb' && data.quit && new URL(data.quit).origin===location.origin) {
            $('seb-quit').href=data.quit
            $('seb-quit').hidden=false
            $('back-schedule').hidden=true
        }
        main.dispatchEvent(new CustomEvent('exam:done'))
        if(android) device('finish',{attempt:Number(config.attempt),status:data.status}).catch(()=>alertUser('Ujian sudah dikumpulkan. Buka kembali aplikasi jika pembatasan masih aktif.'))
        if(document.fullscreenElement) document.exitFullscreen().catch(()=>{})
    }
}
function tick() {
    const left=Math.max(0,Math.ceil((deadline-performance.now())/1000))
    $('timer').textContent = [Math.floor(left/3600), Math.floor(left/60)%60, left%60].map(n=>String(n).padStart(2,'0')).join(':')
    $('timer').parentElement.parentElement.classList.toggle('urgent',left<=300)
    if (!done && left===0 && !expired) {
        expired=true
        $('working').hidden=true
        alertUser('Waktu pada perangkat mencapai tenggat. Memeriksa pengumpulan di server…')
        setTimeout(heartbeat,350)
    }
    if(!done && !locked && !expired && config.mode!=='PRACTICE' && performance.now()-lastContact>Math.max(30000,interval*3)) screen('disconnected')
}

async function request(endpoint,payload={},binary=false) {
    const started=performance.now()
    const body=JSON.stringify(payload)
    const headers={'Content-Type':'application/json', Accept:'application/json','X-CSRF-TOKEN':csrf}
    const url=config.root+'/'+endpoint
    if(android) Object.assign(headers,await signedHeaders(url,body,config.session,config.attempt))
    if(config.client==='seb') {
        try { Object.assign(headers,await sebHeaders(config.session)) }
        catch {
            screen('none')
            conflict=true
            alertUser('Pemeriksaan API SEB gagal. Minta pengawas memeriksa aplikasi dan konfigurasi.')
            throw Object.assign(new Error('SEB'),{status:403})
        }
    }
    const controller=new AbortController()
    const timeout=setTimeout(()=>controller.abort(),12000)
    try {
        const res=await fetch(url,{method:'POST',headers,body,cache:'no-store',redirect:'error',signal:controller.signal})
        if (!res.ok && res.status>=500) throw new Error('server')
        if (binary && res.ok && res.headers.get('content-type')?.startsWith('image/')) {
            const blob=await res.blob()
            markOnline(true)
            return blob
        }
        const data=await res.json()
        markOnline(true)
        sessionState(data,performance.now()-started)
        if (!res.ok) {
            const fallback = {
                401:'Sesi sudah berakhir. Hubungi pengawas sebelum masuk ulang.',
                403:'Akses ditolak. Periksa klien ujian atau hubungi pengawas.',
                404:'Soal atau gambar tidak tersedia. Hubungi pengawas.',
                409:'Sesi atau data sudah berubah. Periksa jadwal dan hubungi pengawas.',
                419:'Sesi berakhir. Hubungi pengawas.',
                422:'Periksa kembali isian Anda.',
                429:'Terlalu banyak permintaan. Tunggu sebentar.'
            }
            const message=Object.values(data.errors||{}).flat()[0]||fallback[res.status]||'Permintaan tidak dapat diproses.'
            if (([401,403,419].includes(res.status) || res.status===409 && endpoint!=='simpan') && !binary) {
                conflict=true
                forget()
                screen('none')
                $('session-recovery').hidden=false
                alertUser(message)
            }
            if (!locked && !done && !binary) alertUser(message)
            throw Object.assign(new Error(message),{status:res.status})
        }
        return data
    } catch(error) {
        if (!error.status) markOnline(false)
        throw error
    } finally {clearTimeout(timeout)}
}

let syncing=null
async function drain() {
    let local=await device('state')
    while(local.events.length && !done) {
        const row=local.events[0]
        if(local.masked) screen('disconnected')
        const data=await request('kejadian',row)
        if(done) return
        if (data.event_id!==row.event_id) throw new Error('Insiden belum dikonfirmasi.')
        local=await device('sync',{status:data.status,event:data.event_id,now:data.now,generation:data.generation})
    }
}
async function syncPending() {
    if(!android || done || conflict) return
    if(!syncing) syncing=drain().finally(()=>{syncing=null})
    return syncing
}
let pulseActive=false, pulseQueued=false
async function heartbeat() {
    if(done || conflict) return
    if(pulseActive) {
        pulseQueued=true
        return
    }
    pulseActive=true
    try { await pollStatus() }
    finally {
        pulseActive=false
        if(pulseQueued && !done && !conflict) {
            pulseQueued=false
            clearTimeout(pulseTimer)
            pulseTimer=setTimeout(heartbeat,100)
        }
    }
}
async function pollStatus() {
    clearTimeout(pulseTimer)
    if(done || conflict) return
    try {
        await syncPending()
        if(done) return
        const data=await request('koneksi')
        if(android && !data.stale && !done) {
            const local=await device('sync',{status:data.status,now:data.now,generation:data.generation})
            if(local.masked) throw new Error('Menunggu sinkronisasi aplikasi.')
        }
        if (data.status==='IN_PROGRESS' && !data.stale && !done && !expired) {
            if (locked || (!current && !busy)) {
                locked=false
                main.dispatchEvent(new CustomEvent('exam:resumed'))
                await navigate()
            } else if (current && !busy) {
                screen('working')
                if (!pending && !conflict && !storing && $('exam-alert').textContent.includes('tenggat')) alertUser()
            }
        }
    } catch(error) {
        if(!done && !conflict && !error.status) markOnline(false)
    }
    if (!done && !conflict) {
        clearTimeout(pulseTimer)
        pulseTimer=setTimeout(heartbeat,(locked?Math.min(5000,interval):interval)*(0.93+Math.random()*.14))
    }
}

function value() {
    const area=$('answer-input')
    switch(current.kind) {
        case 'single': case 'boolean': return area.querySelector(':checked')?.value??null
        case 'multiple': return [...area.querySelectorAll(':checked')].map(item=>item.value)
        case 'matching': return Object.fromEntries([...area.querySelectorAll('select')].filter(item=>item.value).map(item=>[item.name,item.value]))
        default: return area.querySelector('input,textarea').value
    }
}
function scheduleSave() {
    if (locked || done || expired || conflict || !current) return
    pending=true
    $('save-state').textContent='Perubahan belum tersimpan'
    clearTimeout(timer)
    timer=setTimeout(store, ['essay','short','numeric'].includes(current.kind)?550:180)
}
async function persist() {
    while(pending && current && !locked && !done && !expired && !conflict) {
        const snapshot={position:current.position,question_id:current.id,revision:current.revision,answer:value(),flagged:current.flagged,request_id:randomId()}
        pending=false
        $('save-state').textContent='Menyimpan…'
        let failures=0
        while(!locked && !done && !expired && !conflict) {
            try {
                const result=await request('simpan',snapshot)
                if(result.stale || !current || current.id!==snapshot.question_id || locked || done) return false
                current.revision=result.revision
                nav[current.position-1]={position:current.position,answered:result.answered,flagged:result.flagged}
                renderNav()
                if(!pending) {
                    $('save-state').textContent='Tersimpan di server'
                    alertUser()
                }
                break
            } catch(error) {
                if(locked || done) return false
                if(error.status && error.status!==429) {
                    $('save-state').textContent='Jawaban belum tersimpan'
                    if (error.status===409) {
                        conflict=true
                        $('session-recovery').hidden=false
                        alertUser('Jawaban belum tersimpan karena sesi atau revisi di server berubah. Hubungi pengawas sebelum memuat ulang. Perubahan yang belum diterima akan hilang saat halaman dimuat ulang.')
                    }
                    pending=true
                    return false
                }
                failures++
                $('save-state').textContent='Belum tersimpan · mencoba lagi'
                await sleep(Math.min(15000,700*2**Math.min(failures,5))+Math.random()*300)
            }
        }
    }
    return !(pending || locked || done || expired || conflict)
}
function store() {
    clearTimeout(timer)
    if (!storing) storing=persist().finally(()=>{ storing=null })
    return storing
}
function renderNav() {
    const area=$('navigator')
    area.replaceChildren()
    let answered=0, flags=0
    for (const item of nav) {
        const button=element('button','nav-number',item.position)
        button.type='button'
        button.dataset.position=item.position
        let label='Soal '+item.position+(item.answered?', terjawab':', belum terjawab')
        if(item.answered) {answered++;button.classList.add('answered')}
        if(item.flagged) {flags++;button.classList.add('flagged');label+=', ragu-ragu'}
        if(item.position===current.position) button.setAttribute('aria-current','step')
        button.setAttribute('aria-label',label)
        button.title=label
        button.disabled=sequential || busy
        button.addEventListener('click',()=>navigate(item.position))
        area.append(button)
    }
    $('nav-count').textContent=answered+' / '+count
    const summary=$('summary')
    summary.replaceChildren()
    for (const [icon,label,n] of [['check-square-fill','Terjawab',answered],['square','Belum dijawab',count-answered],['flag-fill','Ragu-ragu',flags]]) {
        const dt=element('dt')
        dt.append(element('i','bi bi-'+icon),document.createTextNode(label))
        summary.append(dt,element('dd','',n))
    }
    $('confirm-summary').textContent=answered+' soal terjawab, '+(count-answered)+' belum dijawab, dan '+flags+' ditandai ragu-ragu.'
}

function rich(html,tag='div') {
    const el=element(tag,'rich-content')
    el.dataset.math=''
    // HTML berasal dari versi soal yang disanitasi server.
    el.innerHTML=html
    return el
}
function renderAnswer(q) {
    const area=$('answer-input')
    area.replaceChildren()
    if(['single','boolean','multiple'].includes(q.kind)) {
        q.options.forEach((opt,i)=>{
            const label=element('label','exam-option')
            const field=element('input','form-check-input')
            field.type=q.kind==='multiple'?'checkbox':'radio'
            field.name='jawaban'
            field.value=opt.id
            field.checked=Array.isArray(q.value)?q.value.includes(opt.id):q.value===opt.id
            label.append(field, element('span','fw-semibold',String.fromCharCode(65+i)+'.'),rich(opt.html))
            area.append(label)
        })
        const clear=element('button','btn btn-sm btn-light mt-2','Hapus pilihan')
        clear.type='button'
        clear.addEventListener('click',()=>{area.querySelectorAll('input').forEach(n=>n.checked=false);scheduleSave()})
        area.append(clear)
    } else if(q.kind==='matching') {
        const list=element('ol','match-list')
        list.type='A'
        for (const item of q.options) {
            const li=element('li')
            li.append(rich(item.html))
            list.append(li)
        }
        area.append(list)
        for (const [index,p] of q.prompts.entries()) {
            const line=element('div','match-row')
            const desc=rich(p.html)
            desc.id='prompt-'+p.id
            const select=element('select','form-select')
            select.id='pair-'+p.id
            const label=element('label','visually-hidden','Pasangan untuk pernyataan '+(index+1))
            label.htmlFor=select.id
            select.setAttribute('aria-describedby',desc.id)
            select.name=p.id
            select.add(new Option('Pilih pasangan',''))
            q.options.forEach((opt,i)=>select.add(new Option(String.fromCharCode(65+i),opt.id)))
            select.value=q.value?.[p.id]||''
            line.append(desc,label,select)
            area.append(line)
        }
    } else {
        const field=element(q.kind==='essay'?'textarea':'input','form-control')
        field.setAttribute('aria-label','Jawaban Anda')
        field.autocomplete='off'
        field.spellcheck=false
        field.maxLength=q.kind==='essay'?12000:500
        field.placeholder='Tulis jawaban Anda'
        if(q.kind==='essay') field.rows=9
        if(q.kind==='numeric') field.inputMode='decimal'
        field.value=q.value??''
        area.append(field)
    }
}
async function loadPictures() {
    const generation=++loading
    const container=$('question-panel')
    const grouped=new Map()
    for(const image of container.querySelectorAll('img[data-media]')) {
        const id=image.dataset.media
        if(!grouped.has(id)) grouped.set(id,[])
        grouped.get(id).push(image)
    }
    for(const [id,pictures] of grouped) {
        if (generation!==loading || !current) return
        try {
            const blob=await request('gambar',{id,position:current.position},true)
            if(generation!==loading || !current) return
            const url=URL.createObjectURL(blob)
            urls.push(url)
            pictures.forEach(image=>{image.src=url})
        } catch {
            if (generation!==loading || !current) return
            const btn=element('button','btn btn-light my-2','Gambar tidak dimuat · Coba lagi')
            btn.type='button'
            btn.addEventListener('click',()=>{btn.remove();loadPictures()})
            pictures[0].after(btn)
        }
    }
}
function showFlag() {
    $('flag').setAttribute('aria-pressed',String(current.flagged))
    $('flag').replaceChildren(element('i',current.flagged?'bi bi-flag-fill':'bi bi-flag'),document.createTextNode(current.flagged?'Ditandai ragu-ragu':'Ragu-ragu'))
}
function render(data) {
    forget()
    current=data.question
    nav=data.nav
    alertUser()
    screen('working')
    $('save-state').textContent=current.revision?'Tersimpan di server':'Belum ada jawaban tersimpan'
    $('question-number').textContent='Soal '+current.position+' dari '+count
    $('kind').textContent=types[current.kind]+' · '+current.weight+' poin'
    $('body-question').innerHTML=current.body
    renderAnswer(current)
    showFlag()
    renderNav()
    $('previous').hidden=sequential || current.position===1
    $('next').hidden=current.position===count
    typeset($('question-panel'))
    loadPictures()
    window.scrollTo({top:0})
    $('question-number').focus({preventScroll:true})
}
function busyState(state) {
    busy=state
    $('question-panel').inert=state
    $('finish').disabled=state
    document.querySelectorAll('.nav-number').forEach(button=>button.disabled=state||sequential)
}
async function navigate(position=null) {
    if(busy || done || locked || conflict || expired) return
    if(position && current && position===current.position) return
    if(sequential && current && position && !window.confirm('Lanjut ke soal berikutnya? Anda tidak dapat kembali ke soal ini.')) return
    busyState(true)
    try {
        if(!await store()) return
        const payload=position ? {position}: {}
        if(sequential && current && position) Object.assign(payload,{advance:true,from:current.position})
        const data=await request('soal',payload)
        if (!data.stale && !locked && !done && !expired) render(data)
    } catch(error) {
        if(!error.status && !locked && !done) {
            if (sequential || !current) { forget();screen('disconnected') }
            else alertUser('Soal belum dapat dimuat. Tetap di halaman ini dan coba lagi setelah terhubung.')
        }
    } finally { busyState(false) }
}

$('answer-input').addEventListener('input',scheduleSave)
$('previous').addEventListener('click',()=>navigate(current.position-1))
$('next').addEventListener('click',()=>navigate(current.position+1))
$('flag').addEventListener('click',()=>{current.flagged=!current.flagged;showFlag();scheduleSave()})
$('finish').addEventListener('click',async()=>{
    busyState(true)
    try { if (await store()) $('confirmation').showModal() }
    finally {busyState(false)}
})
$('cancel').addEventListener('click',()=>$('confirmation').close())
$('confirm').addEventListener('click',async()=>{
    $('confirm').disabled=true
    $('cancel').disabled=true
    try { await request('kumpulkan',{confirm:true}) }
    catch(error) {
        $('confirmation').close()
        if(!error.status && !done) {
            alertUser('Pengumpulan belum terkonfirmasi. Memeriksa status di server. Jika ujian masih berjalan, periksa koneksi dan coba kembali.')
            await heartbeat()
        }
    } finally { $('confirm').disabled=false; $('cancel').disabled=false }
})
$('retry').addEventListener('click',heartbeat)
$('refresh-status').addEventListener('click',heartbeat)
$('unlock-form')?.addEventListener('submit',async e=>{
    e.preventDefault()
    try {
        const result=await request('buka',{code:$('unlock-code').value})
        if(result.status==='IN_PROGRESS') await heartbeat()
    } catch(error) {
        alertUser(error.status===429?'Terlalu banyak percobaan. Tunggu satu menit.':'Kode tidak valid atau sudah kedaluwarsa. Minta bantuan pengawas.')
    } finally {$('unlock-code').value=''}
})
window.addEventListener('offline',()=>markOnline(false))
window.addEventListener('online',heartbeat)
window.addEventListener('beforeunload',event=>{
    if ((pending||storing) && !done && !locked) {event.preventDefault();event.returnValue=''}
})
window.addEventListener('pageshow',event=>{ if(event.persisted) location.reload() })
monitor({main,request,randomId,heartbeat,notify:alertUser})
if(config.status==='LOCKED') sessionState({status:'LOCKED',generation:Number(config.generation)})
clockTimer=setInterval(tick,500)
tick()
async function initialize() {
    if(android) {
        try {
            await device('begin',{session:config.session,attempt:Number(config.attempt),now:Number(config.now),locked,generation:Number(config.generation)})
            window.addEventListener('cbt-device-state',heartbeat)
        } catch {
            conflict=true
            screen('none')
            $('session-recovery').hidden=false
            alertUser('Perangkat tidak memiliki kunci untuk sesi ini. Minta pengawas memeriksa aplikasi atau mengalihkan sesi.')
            return
        }
    }
    if (locked || android) await heartbeat()
    else await navigate().finally(()=>{if(!done)pulseTimer=setTimeout(heartbeat,interval)})
}
initialize()
