// Sinyal peramban bersifat terbatas. Hanya server yang menetapkan status percobaan.
export function monitor({main,request,randomId,heartbeat,notify}) {
    const active=new AbortController()
    const listen=(target,type,handler)=>target.addEventListener(type,handler,{signal:active.signal})
    const full=document.querySelector('#fullscreen')
    const panel=document.querySelector('#question-panel')
    const queue=[]
    const last=new Map()
    let sending=false, away=null, paused=false, retry
    async function flush() {
        if(sending || !navigator.onLine || active.signal.aborted) return
        sending=true
        clearTimeout(retry)
        try {
            while(queue.length && !active.signal.aborted) {
                try {
                    const row=queue[0]
                    const response=await request('kejadian',row)
                    if(response.event_id!==row.event_id) break
                    queue.shift()
                } catch(error) {
                    if(!error.status || error.status===429) {
                        retry=setTimeout(flush,error.status===429?60000:5000)
                        break
                    }
                    queue.shift()
                    if([401,403,409,410,419].includes(error.status)) break
                }
            }
        } finally { sending=false }
    }
    function record(type,duration_ms=null) {
        if(active.signal.aborted || paused || performance.now()-(last.get(type)??-Infinity)<500 || queue.length>=32) return
        last.set(type,performance.now())
        queue.push({event_id:randomId(),type,duration_ms})
        flush()
    }
    function hide() {
        main.classList.add('covered')
        if (away===null) { away=performance.now();record('TAB_HIDDEN') }
    }
    function restore() {
        if(away!==null) {
            record('TAB_RETURN',Math.min(86400000,Math.max(0,Math.round(performance.now()-away))))
            away=null
        }
        main.classList.remove('covered')
        flush()
        heartbeat()
    }
    listen(document,'visibilitychange',()=>document.hidden?hide():restore())
    listen(document,'freeze',()=>{record('PAGE_FREEZE');hide()})
    listen(window,'pagehide',()=>{record('PAGE_HIDE');hide()})
    listen(window,'blur',()=>record('FOCUS_LOST'))
    listen(window,'focus',()=>record('FOCUS_RESTORED'))
    listen(window,'offline',()=>record('NETWORK_DISCONNECTED'))
    listen(window,'online',()=>{record('NETWORK_RESTORED');flush()})
    listen(main,'exam:locked',()=>{paused=true})
    listen(main,'exam:resumed',()=>{paused=false})
    if(document.fullscreenEnabled && document.documentElement.requestFullscreen && main.dataset.client==='browser') {
        full.hidden=false
        listen(full,'click',async()=>{
            try { await document.documentElement.requestFullscreen() }
            catch { notify('Perangkat tidak mengizinkan layar penuh. Tetap di halaman ujian.') }
        })
        listen(document,'fullscreenchange',()=>{
            full.hidden=!!document.fullscreenElement
            if(!document.fullscreenElement) record('FULLSCREEN_EXIT')
        })
    }
    for(const name of ['copy','cut','paste','dragstart','contextmenu','drop']) {
        listen(panel,name,event=>{
            event.preventDefault()
            if(['copy','cut','paste'].includes(name)) record('CLIPBOARD_BLOCKED')
        })
    }
    listen(document,'keydown',event=>{
        if(paused || !event.ctrlKey && !event.metaKey) return
        if(['p','s','u','c','v','x'].includes(event.key.toLowerCase())) event.preventDefault()
    })
    listen(main,'exam:done',()=>{
        clearTimeout(retry)
        queue.length=0
        full.hidden=true
        main.classList.remove('covered')
        active.abort()
    })
    if(document.hidden) hide()
}
