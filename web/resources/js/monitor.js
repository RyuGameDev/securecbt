const root=document.querySelector('#monitor')
const target=document.querySelector('#monitor-data')
const info=document.querySelector('#last-poll')
const pause=document.querySelector('#pause-watch')
let tag=root.dataset.tag, now=Number(root.dataset.now), base=performance.now(), paused=false, loading=false, timer, failures=0
const timeString = t=>new Date(t*1000).toLocaleTimeString('id-ID',{timeZone:root.dataset.zone,hourCycle:'h23'})
function schedule() {
    clearTimeout(timer)
    if(paused) return
    const delay=Math.max(document.hidden?40000:6500,Math.min(60000,4000*2**failures))
    timer=setTimeout(refresh,delay*(.9+Math.random()*.2))
}
function remaining() {
    if(paused) return
    const at=now+(performance.now()-base)/1000
    for (const span of target.querySelectorAll('[data-until]')) {
        const left=Math.ceil(Math.max(0,Number(span.dataset.until)-at))
        span.textContent=[Math.floor(left/3600),Math.floor(left/60)%60,left%60].map(n=>String(n).padStart(2,'0')).join(':')
    }
}
function editing() {
    return target.contains(document.activeElement)||!!target.querySelector('details[open]')
}
async function refresh() {
    if(loading) return
    if(editing()) {
        info.textContent='Pembaruan ditunda selama pemeriksaan peserta.'
        schedule()
        return
    }
    loading=true
    const controller=new AbortController()
    const timeout=setTimeout(()=>controller.abort(),15000)
    try {
        const res=await fetch(location.href,{cache:'no-store',headers:{Accept:'application/json','If-None-Match':tag},signal:controller.signal})
        if([401,403,419].includes(res.status)) {
            target.replaceChildren()
            paused=true
            info.textContent='Sesi tidak tersedia. Masuk kembali atau hubungi administrator.'
            return
        }
        if(!res.ok && res.status!==304) throw new Error()
        now=Number(res.headers.get('X-CBT-Now'))||now
        base=performance.now()
        if(res.status!==304) {
            const content=await res.json()
            if(editing()) return
            const scroll=target.querySelector('.table-responsive')?.scrollLeft
            target.innerHTML=content.html
            if(scroll) target.querySelector('.table-responsive').scrollLeft=scroll
            tag=res.headers.get('ETag')
        }
        remaining()
        failures=0
        info.textContent='Diperbarui pukul '+timeString(now)+(paused?' · Otomatis dijeda':'')
    } catch {
        failures++
        info.textContent='Koneksi bermasalah. Data terakhir pukul '+timeString(now)+'.'
    } finally {
        clearTimeout(timeout)
        loading=false
        schedule()
    }
}
pause.addEventListener('click',()=>{
    paused=!paused
    pause.textContent=paused?'Lanjutkan otomatis':'Jeda otomatis'
    info.textContent=paused?'Pembaruan otomatis dijeda.':'Memperbarui…'
    if(paused) clearTimeout(timer)
    else refresh()
})
document.querySelector('#poll').addEventListener('click',refresh)
document.addEventListener('visibilitychange',()=>{if(!paused) document.hidden?schedule():refresh()})
setInterval(remaining,1000)
schedule()
