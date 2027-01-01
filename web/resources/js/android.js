const native=window.SchoolExam
const calls=new Map()
const csrf=document.querySelector('meta[name="csrf-token"]')?.content
const waiting=ms=>new Promise(resolve=>setTimeout(resolve,ms))
export const hasAndroid=!!native && typeof native.postMessage==='function'
if(hasAndroid) native.onmessage=event=>{
    try {
        const response=JSON.parse(event.data)
        const pair=calls.get(response.request)
        if(!pair) return
        clearTimeout(pair.timeout)
        calls.delete(response.request)
        if(response.ok) pair.resolve(response.value)
        else pair.reject(new Error('Perangkat tidak dapat memproses bukti keamanan atau sesi sedang dikunci.'))
    } catch { /* Pesan asing tidak diterima. */ }
}

export function device(action,params={}) {
    if(!hasAndroid) return Promise.reject(new Error('Buka sesi dengan aplikasi Android yang digunakan saat memulai ujian.'))
    return new Promise((resolve,reject)=>{
        const request=crypto.randomUUID()
        const timeout=setTimeout(()=>{
            calls.delete(request)
            reject(new Error('Aplikasi tidak merespons. Periksa perangkat bersama pengawas.'))
        },action==='provision'?45000:10000)
        calls.set(request,{resolve,reject,timeout})
        native.postMessage(JSON.stringify({...params,action,request}))
    })
}

export function signedHeaders(url,body,session,attempt) {
    const target=new URL(url,document.baseURI)
    if(target.origin!==location.origin || target.search || target.hash) throw new Error('Alamat permintaan tidak sesuai.')
    return device('sign',{session,attempt:Number(attempt),path:target.pathname,body})
}

export async function send(url,params,session=null) {
    const body=JSON.stringify(params)
    const headers={'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':csrf}
    if(session) Object.assign(headers,await signedHeaders(url,body,session,0))
    const controller=new AbortController()
    const timeout=setTimeout(()=>controller.abort(),30000)
    try {
        const response=await fetch(url,{method:'POST',headers,body,cache:'no-store',redirect:'error',signal:controller.signal})
        const result=await response.json()
        if(!response.ok) throw new Error(Object.values(result.errors||{}).flat()[0]||({
            403:'Bukti perangkat ditolak. Pastikan aplikasi resmi dan perangkat memenuhi kebijakan.',
            404:'Permintaan verifikasi kedaluwarsa. Silakan ulangi.',
            409:'Percobaan terikat pada sesi lain. Hubungi pengawas.',
            419:'Sesi berakhir. Masuk kembali dan hubungi pengawas.',
            429:'Terlalu banyak percobaan. Tunggu satu menit.',
            503:'Daftar kepercayaan Android di server belum siap. Hubungi pengawas.'
        }[response.status]||'Verifikasi tidak dapat dilanjutkan. Hubungi pengawas.'))
        return result
    } finally { clearTimeout(timeout) }
}

export function setupAndroid(area) {
    const message=document.querySelector('#client-message')
    const form=area.querySelector('#start-exam,#transfer-exam')
    const limited=document.querySelector('#supervised-key')
    if(!hasAndroid || !form || !message) return
    const api=area.dataset.root+'/android/'
    const button=form.querySelector('button[type="submit"],button:not([type])')
    message.textContent='Aplikasi Android terhubung. Kunci perangkat akan diperiksa saat Anda melanjutkan.'
    if(limited) document.querySelector('#supervised-field').hidden=false
    form.addEventListener('submit',async event=>{
        event.preventDefault()
        if(button.disabled) return
        button.disabled=true
        if(limited) limited.disabled=true
        message.className='alert alert-info'
        try {
            message.textContent='Menunggu verifikasi perangkat…'
            const kind=limited?.checked?'supervised':'attested'
            const challenge=await send(api+'tantangan',{kind})
            const registration=await device('provision',challenge)
            const approved=await send(api+'verifikasi',registration)
            await device('bind',{id:challenge.id,session:approved.session,now:approved.now})
            if(approved.pending) {
                message.textContent='Tunjukkan sidik kunci ini kepada pengawas di perangkat Anda. '+approved.fingerprint.toUpperCase()+' · Menunggu persetujuan…'
                let ok=false
                for(let i=0;i<56;i++) {
                    await waiting(5000)
                    const status=await send(api+'status',{session:approved.session})
                    if(status.approved) {ok=true;break}
                }
                if(!ok) throw new Error('Waktu persetujuan habis. Silakan ulangi bersama pengawas.')
            }
            const fields=Object.fromEntries(new FormData(form))
            delete fields._token
            const result=await send(form.action,fields,approved.session)
            const next=new URL(result.url)
            if(next.origin!==location.origin || next.pathname!=='/siswa/ujian/'+result.attempt) throw new Error('Alamat sesi tidak sesuai.')
            location.replace(next.href)
        } catch(error) {
            message.className='alert alert-warning'
            message.textContent=error instanceof TypeError || error.name==='AbortError'?'Koneksi terputus. Periksa jadwal sebelum mencoba kembali.':error.message
            button.disabled=false
            if(limited) limited.disabled=false
        }
    })
}
