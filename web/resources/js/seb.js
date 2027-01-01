const token=document.querySelector('meta[name="csrf-token"]')?.content
let pending
function uuid() {
    if(crypto.randomUUID) return crypto.randomUUID()
    const bytes=crypto.getRandomValues(new Uint8Array(16))
    bytes[6]=bytes[6]&15|64
    bytes[8]=bytes[8]&63|128
    return [...bytes].map((v,i)=>([4,6,8,10].includes(i)?'-':'')+v.toString(16).padStart(2,'0')).join('')
}

async function readKeys() {
    const api=window.SafeExamBrowser
    const security=api?.security
    if(!security) return {kind:'seb_headers',headers:{}}
    if((!security.browserExamKey || !security.configKey) && typeof security.updateKeys==='function') {
        await new Promise((resolve,reject)=>{
            const timer=setTimeout(()=>reject(new Error('SEB tidak memberikan kunci dalam waktu yang tersedia.')),7000)
            security.updateKeys(()=>{clearTimeout(timer);resolve()})
        })
    }
    const valid=/^[a-f0-9]{64}$/i
    if(!valid.test(security.browserExamKey)||!valid.test(security.configKey)||!api.version) throw new Error('Kunci SEB belum tersedia. Periksa pengaturan melalui pengawas.')
    return {kind:'seb_js',headers:{'X-CBT-SEB-BEK':security.browserExamKey,'X-CBT-SEB-CK':security.configKey,'X-CBT-SEB-Version':api.version}}
}

export async function sebHeaders(session) {
    pending??=readKeys()
    const {headers}=await pending
    return {...headers,'X-CBT-SEB':session,'X-CBT-Nonce':uuid()}
}

async function transmit(url,params,headers) {
    const request=await fetch(url,{method:'POST',cache:'no-store',redirect:'error',credentials:'same-origin',
        headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':token,...headers},
        body:JSON.stringify(params)})
    const result=await request.json()
    if(!request.ok) throw new Error(Object.values(result.errors||{}).flat()[0]||'Verifikasi gagal. Gunakan aplikasi dan konfigurasi resmi, kemudian periksa kembali koneksi SEB.')
    return result
}

export async function setupSeb(area) {
    const form=area.querySelector('#start-exam,#transfer-exam')
    const message=document.querySelector('#client-message')
    const checker=document.querySelector('#seb-check')
    if(!form || !message) return
    const submit=form.querySelector('button[type="submit"],button:not([type])')
    submit.disabled=true
    if(!checker) {
        message.textContent=document.querySelector('#seb-enter')?'Buka konfigurasi di Safe Exam Browser, lalu pilih Periksa koneksi SEB.':'Gunakan aplikasi Android sekolah atau hubungi pengawas untuk ketersediaan konfigurasi SEB.'
        return
    }
    try {
        message.textContent='Memeriksa versi dan kunci SEB…'
        pending=readKeys()
        const {kind,headers}=await pending
        const proof=await transmit(checker.dataset.url,{kind,page:checker.dataset.page},headers)
        message.className='alert alert-success'
        message.textContent='Konfigurasi SEB terverifikasi · '+proof.platform+' '+proof.version
        form.addEventListener('submit',async event=>{
            event.preventDefault()
            if(submit.disabled) return
            submit.disabled=true
            try {
                const params=Object.fromEntries(new FormData(form))
                delete params._token
                const result=await transmit(form.action,params,await sebHeaders(proof.session))
                const next=new URL(result.url)
                if(next.origin!==location.origin || next.pathname!=='/siswa/ujian/'+result.attempt) throw new Error('Alamat tidak sesuai.')
                location.replace(next.href)
            } catch(error) {
                message.className='alert alert-warning'
                message.textContent=error instanceof TypeError?'Koneksi terputus. Periksa status di jadwal.':error.message
                submit.disabled=false
            }
        })
        submit.disabled=false
    } catch(error) {
        message.className='alert alert-warning'
        message.textContent=error instanceof TypeError?'Tidak dapat menghubungi server. Periksa kembali koneksi SEB.':error.message
    }
}
