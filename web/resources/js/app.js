import 'bootstrap/js/dist/collapse'
import 'bootstrap/js/dist/dropdown'

document.addEventListener('click', event => {
    const print = event.target.closest('[data-print]')
    if (print) window.print()
    const toggle = event.target.closest('[data-toggle-password]')
    if (toggle) {
        const input = document.getElementById(toggle.dataset.togglePassword)
        input.type = input.type === 'password' ? 'text' : 'password'
        toggle.setAttribute('aria-pressed', String(input.type === 'text'))
        toggle.querySelector('i').className = input.type === 'text' ? 'bi bi-eye-slash' : 'bi bi-eye'
    }
})
document.addEventListener('submit', event => {
    const question = event.submitter?.dataset.confirm || event.target.dataset.confirm
    if (question && !window.confirm(question)) event.preventDefault()
})

function showFields(group, visible) {
    group.hidden = !visible
    group.querySelectorAll('input,select,textarea').forEach(field => { field.disabled = !visible })
}
for (const master of document.querySelectorAll('[data-check-all]')) {
    master.addEventListener('change', () => {
        for (const item of document.getElementsByName(master.dataset.checkAll)) {
            if (!item.disabled) item.checked = master.checked
        }
    })
}
for (const select of document.querySelectorAll('[data-switch]')) {
    const toggle = () => document.querySelectorAll('[data-switch-group]').forEach(group => {
        if (group.dataset.switchGroup === select.dataset.switch) {
            showFields(group, group.dataset.show.split(',').includes(select.value))
        }
    })
    select.addEventListener('change', toggle)
    toggle()
}
const roles = [...document.querySelectorAll('[data-role-check]')]
function updateRoles(changed) {
    if (changed?.checked) {
        roles.forEach(field => {
            if ((field.value === 'siswa') !== (changed.value === 'siswa')) field.checked = false
        })
    }
    document.querySelectorAll('[data-for-role]').forEach(group => {
        showFields(group, roles.some(field => field.checked && group.dataset.forRole.split(',').includes(field.value)))
    })
}
roles.forEach(field => field.addEventListener('change', () => updateRoles(field)))
if (roles.length) updateRoles()


// Beri fokus papan ketik hanya ketika isi tabel memang perlu digulir.
function setTableFocus(region) {
    const scrollable = region.scrollWidth > region.clientWidth+1 || region.scrollHeight > region.clientHeight+1
    if(scrollable) {
        region.tabIndex=0
        region.setAttribute('role','region')
        const heading=region.closest('section')?.querySelector('h2,h3') || document.querySelector('h1')
        region.setAttribute('aria-label','Tabel '+(heading?.textContent.trim() || 'data')+' yang dapat digulir')
    } else if(region.hasAttribute('tabindex')) {
        region.removeAttribute('tabindex')
        region.removeAttribute('aria-label')
        region.removeAttribute('role')
    }
}
for (const region of document.querySelectorAll('.table-responsive')) {
    setTableFocus(region)
    if ('ResizeObserver' in window) {
        const observer=new ResizeObserver(()=>setTableFocus(region))
        observer.observe(region)
        if(region.querySelector('table')) observer.observe(region.querySelector('table'))
    }
}

const importForm = document.querySelector('[data-import]')
if (importForm) {
    importForm.addEventListener('submit', async event => {
        event.preventDefault()
        const button = importForm.querySelector('button')
        const message = document.querySelector('#import-message')
        const cards = document.querySelector('#import-cards')
        const print = document.querySelector('#print-cards')
        const report = document.querySelector('#reload-import')
        button.disabled = true
        let offset = Number(importForm.dataset.offset)
        const total = Number(importForm.dataset.total)
        const guard = e => { e.preventDefault(); e.returnValue = '' }
        window.addEventListener('beforeunload',guard)
        try {
            while (offset < total) {
                message.textContent = 'Sedang memproses ' + offset + ' dari ' + total + ' baris…'
                const data = new FormData(importForm)
                data.set('offset',offset)
                const response = await fetch(importForm.action,{method:'POST',headers:{Accept:'application/json'},body:data})
                if (!response.ok) throw new Error('impor')
                const result = await response.json()
                if (result.processed <= offset) throw new Error('impor')
                offset = result.processed
                cards.insertAdjacentHTML('beforeend',result.cards)
                message.textContent = 'Diproses ' + offset + ' baris. Berhasil ' + result.succeeded + ', gagal ' + (offset-result.succeeded) + '.'
            }
            importForm.hidden = true
            message.textContent += ' Proses selesai. Cetak kartu baru yang tersedia sebelum membuka laporan.'
        } catch {
            message.textContent = 'Proses terhenti. Cetak kartu yang sudah tampil, lalu buka laporan terbaru untuk melanjutkan. Gunakan reset hanya jika kartu belum diterima.'
        } finally {
            report.hidden = false
            print.hidden = !cards.childElementCount
            if (print.hidden) window.removeEventListener('beforeunload',guard)
            print.addEventListener('click', () => window.removeEventListener('beforeunload',guard))
        }
    })
}


if (document.querySelector('#question-editor')) import('./editor.js')
if (document.querySelector('[data-math]')) import('./math.js').then(module=>module.typeset())


if (document.querySelector('[data-attempt]')) import('./attempt.js')
const receipt=document.querySelector('[data-receipt-attempt]')
if(receipt && window.SchoolExam) {
    import('./android.js').then(({device})=>device('finish',{
        attempt:Number(receipt.dataset.receiptAttempt),status:receipt.dataset.status
    })).catch(()=>{document.querySelector('#receipt-error').hidden=false})
}
const connectivity = document.querySelector('[data-connectivity]')
if (connectivity) {
    const started=performance.now()
    fetch('/up',{cache:'no-store',signal:AbortSignal.timeout(8000)}).then(res=>{
        if (!res.ok) throw new Error()
        connectivity.textContent='Terhubung ke server · '+Math.round(performance.now()-started)+' ms'
        connectivity.classList.add('text-success')
    }).catch(()=>{
        connectivity.textContent='Server tidak merespons. Periksa koneksi dan muat ulang halaman.'
        connectivity.classList.add('text-danger')
    })
}
const builder=document.querySelector('#exam-builder')
if (builder) {
    const summarize=()=>{
        let n=0
        if (builder.elements.selection.value==='manual') {
            for (const input of builder.querySelectorAll('[name="question_ids[]"]')) {
                const weight=input.closest('tr').querySelector('.weight-input')
                weight.disabled=!input.checked
                if (input.checked) n++
            }
        } else {
            for (const input of builder.querySelectorAll('[data-quota]')) n+=Number(input.value)
        }
        document.getElementById('question-total').textContent=n+' soal per peserta'
    }
    builder.addEventListener('input',summarize)
    builder.addEventListener('change',summarize)
    summarize()
}


if(document.querySelector('#monitor')) import('./monitor.js')
if(document.querySelector('[data-download]')) import('./download.js')
const readiness=document.querySelector('#exam-readiness')
if(readiness && readiness.dataset.mode!=='PRACTICE') {
    import('./android.js').then(({hasAndroid,setupAndroid})=>{
        if(hasAndroid) {
            const config=document.querySelector('#seb-instructions')
            if(config) config.hidden=true
            setupAndroid(readiness)
        } else import('./seb.js').then(({setupSeb})=>setupSeb(readiness))
    })
}
