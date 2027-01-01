import QRCode from 'qrcode'
const ua=navigator.userAgent
const apple=/iPhone|iPad|iPod/i.test(ua)||(/Macintosh/.test(ua) && navigator.maxTouchPoints>1)
const android=ua.match(/Android (\d+)/)
const os=apple?'iPhone atau iPad':android?'Android':/Windows NT/.test(ua)?'Windows':/Mac OS X/.test(ua)?'Mac':null
const label=document.getElementById('platform')
if(os) label.textContent='Perangkat terdeteksi sebagai '+os+'. '+(android?
    (Number(android[1])<8?'Gunakan perangkat Android 8.0 atau lebih baru.':'Gunakan aplikasi Android resmi sekolah.'):'Gunakan Safe Exam Browser.')
else label.textContent='Perangkat belum dikenali. Periksa versi sistem dan pilih aplikasi yang sesuai di bawah.'
const canvas=document.querySelector('[data-qr]')
if(canvas) QRCode.toCanvas(canvas,canvas.dataset.qr,{width:230,margin:4,errorCorrectionLevel:'M'}).catch(()=>{canvas.hidden=true})
