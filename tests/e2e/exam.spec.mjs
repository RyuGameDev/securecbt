import { test,expect } from '@playwright/test'
import AxeBuilder from '@axe-core/playwright'
import { demo,login,watch,baseURL } from './environment.mjs'
import { readFileSync,mkdirSync } from 'node:fs'
import { join } from 'node:path'

test.beforeEach(()=>{
  if(process.env.CBT_E2E_WRITE!=='synthetic' || /:8100$/.test(baseURL)) throw Error('Gunakan CBT_E2E_WRITE=synthetic pada instalasi pengujian terpisah.')
})

test('Sesi, CSRF dan pemisahan hak empat peran',async ({browser, request})=>{
  const missing = await request.post('/masuk',{headers:{Accept:'application/json','Sec-Fetch-Site':'cross-site'}, data:{}})
  expect([403,419]).toContain(missing.status())
  const anonymous = await request.post('/siswa/ujian/1/soal',{headers:{Accept:'application/json'},data:{}})
  expect([401,419]).toContain(anonymous.status())
  for (const [role,restricted] of Object.entries({
    siswa:['/admin/sesi/'+demo.strict,'/guru/soal','/pengawasan/'+demo.exam,'/admin/pengguna'],
    pengawas:['/admin/sesi/'+demo.strict,'/guru/nilai/'+demo.closed,'/guru/soal/1','/admin/audit'],
    guru:['/admin/sesi/'+demo.strict,'/admin/pengguna','/admin/sistem','/pengawasan/'+demo.exam],
    developer:['/guru/soal/1','/guru/nilai/'+demo.closed]
  })) {
    const page=await browser.newPage()
    await login(page,role)
    for (const path of restricted) expect((await page.request.get(path)).status(),role+' '+path).toBe(403)
    const invalid=await page.request.post('/keluar',{headers:{Accept:'application/json','Sec-Fetch-Site':'cross-site'},form:{_token:'invalid'}})
    expect([403,419]).toContain(invalid.status())
    await page.locator('.side-footer button').click()
    await expect(page).toHaveURL(/\/masuk$/)
    await page.close()
  }
})

const title='Asesmen numerasi · Kelas X'
const formatTime=offset=>new Date(Date.now()+7*3600_000+offset*60_000).toISOString().slice(0,16)
const report=process.env.CBT_REPORT

async function screenshot(page,name){
  if(report){
    mkdirSync(report,{recursive:true})
    await page.screenshot({path:join(report,name+'.png'),animations:'disabled'})
  }
}
async function upload(page,container,image,description){
  page.once('dialog',dialog=>dialog.accept(description))
  const input=page.waitForEvent('filechooser')
  await container.getByRole('button',{name:'Unggah gambar'}).click()
  await (await input).setFiles({name:'grafik.png',mimeType:'image/png',buffer:image})
  const picture=container.locator('img[alt="'+description+'"]')
  await expect(picture).toBeVisible()
  await picture.evaluate(node=>node.decode())
}

async function makeQuestion(teacher) {
  await teacher.goto('/guru/soal/1')
  const src=await teacher.locator('.rich-content img').first().getAttribute('src')
  const sample=await teacher.request.get(src)
  expect(sample.status()).toBe(200)
  const image=await sample.body()
  await teacher.goto('/guru/soal/baru')
  const body=teacher.locator('#body + .rich-editor')
  await body.locator('[contenteditable]').fill('Pilih grafik yang identik dengan gambar untuk fungsi ')
  teacher.once('dialog',dialog=>dialog.accept('f(x)=x+1'))
  await body.getByRole('button',{name:'Rumus matematika'}).click()
  await expect(body.locator('[contenteditable]')).toContainText('f(x)')
  await upload(teacher,body,image,'Garis naik')
  const first=teacher.locator('#opt0 + .rich-editor')
  await first.locator('[contenteditable]').fill('Grafik pertama')
  await upload(teacher,first,image,'Garis pilihan')
  await teacher.locator('#opt1 + .rich-editor [contenteditable]').fill('Tidak ada yang sesuai')
  await teacher.locator('[data-option-row]').first().getByText('Jawaban benar',{exact:true}).click()
  await expect(teacher.locator('input[name="options[0][correct]"]')).toBeChecked()
  await teacher.locator('#assignment_id').selectOption(String(demo.assignment))
  await teacher.locator('#topic').fill('Representasi garis')
  await teacher.locator('#state').selectOption('ready')
  await teacher.locator('#question-editor button[type="submit"]').click()
  await expect(teacher).toHaveURL(/\/guru\/soal\/\d+$/)
  await expect(teacher.locator('.rich-content img')).toHaveCount(2)
  await expect(teacher.locator('.katex').first()).toBeVisible()
  const id=Number(teacher.url().split('/').at(-1))
  await teacher.getByRole('link',{name:'Ubah soal'}).click()
  await teacher.locator('#topic').fill('Grafik fungsi linear')
  await teacher.locator('#question-editor button[type="submit"]').click()
  await expect(teacher.locator('main')).toContainText('Versi 2')
  await expect(teacher.locator('.rich-content img')).toHaveCount(2)
  return id
}

async function schedule(teacher,question) {
  teacher.on('dialog', d=>d.accept())
  await teacher.goto('/guru/ujian/baru?assignment='+demo.assignment)
  await teacher.locator('#title').fill(title)
  await teacher.locator('#starts_at').fill(formatTime(-3))
  await teacher.locator('#ends_at').fill(formatTime(120))
  await teacher.locator('#room_id').selectOption({index:1})
  await teacher.locator('#mode').selectOption('PRACTICE')
  await teacher.locator('input[name="proctors[]"]').first().check()
  await teacher.locator('[name="allow_review"]').check()
  await teacher.locator('[name="show_explanation"]').check()
  for(const id of [2,3,4,5,6,7,question]) await teacher.locator('input[name="question_ids[]"][value="'+id+'"]').check()
  await expect(teacher.locator('#question-total')).toContainText('7 soal')
  await teacher.locator('#exam-builder button').last().click()
  await expect(teacher).toHaveURL(/\/guru\/ujian\/\d+$/)
  await teacher.locator('button[value=schedule]').click()
  await expect(teacher.locator('button[value=close]')).toBeVisible()
  return teacher.url().split('/').at(-1)
}

async function act(proctor,action) {
  await proctor.locator('#action').selectOption(action)
  await proctor.locator('#reason').fill('Pemeriksaan lokal pada sesi simulasi.')
  await proctor.locator('[name=confirm]').check()
  proctor.once('dialog',d=>d.accept())
  await proctor.getByRole('button',{name:'Konfirmasi tindakan'}).click()
}

async function lockAndReturn(student,proctor,exam,attempt) {
  await proctor.goto('/pengawasan/'+exam+'/percobaan/'+attempt)
  await act(proctor,'lock')
  await expect(proctor.locator('#action option[value=code]')).toHaveCount(1)
  await expect(student.locator('#exam-locked')).toBeVisible({timeout:22000})
  await expect(student.locator('#body-question')).toBeEmpty()
  await act(proctor,'code')
  const code=(await proctor.locator('main p.font-monospace').innerText()).trim()
  expect(/^\d{8}$/.test(code)).toBe(true)
  await student.locator('#unlock-code').fill(code)
  await student.locator('#unlock-form button').click()
  await expect(student.locator('#working')).toBeVisible()
  await expect(student.locator('#flag')).toHaveAttribute('aria-pressed','true')
}

async function answer(page) {
  const area=page.locator('#answer-input')
  const kind=await page.locator('#kind').innerText()
  if(kind.includes('Isian angka')) await area.locator('input').fill('-1')
  else if(kind.includes('Isian singkat')) await area.locator('input').fill('Modus')
  else if(kind.includes('Esai')) await area.locator('textarea').fill('2b+p=17000, b+2p=13000. Eliminasi p menghasilkan 3b=21000. Buku Rp7.000 dan pulpen Rp3.000.')
  else if(kind.includes('Pasangkan')) {
    const items=(await area.locator('li').allTextContents()).map(s=>s.trim())
    for(const [i,x] of ['3','5','7'].entries()) await area.locator('select').nth(i).selectOption({index:items.indexOf(x)+1})
  } else if(kind.includes('semua')) {
    for (const text of ['11','17']) await area.locator('label').filter({hasText:text}).locator('input').check()
  } else {
    const text=kind.includes('satu')?'Grafik pertama':'Benar'
    await area.locator('label').filter({hasText:text}).locator('input').check()
  }
  return kind
}

test('Guru membuat soal dan jadwal, siswa mengerjakan, pengawas membuka sesi, guru menilai dan menerbitkan',async({browser})=>{
  test.setTimeout(250000)
  const issues=[]
  const teacher=await browser.newPage()
  const proctor=await browser.newPage()
  const studentContext=await browser.newContext({viewport:{width:390,height:844}})
  const student=await studentContext.newPage()
  for(const p of [teacher,proctor,student]) watch(p,issues)
  const account=demo.students[Number(process.env.CBT_STUDENT||1)]
  await login(teacher,'guru')
  await login(proctor,'pengawas')
  await login(student,'siswa',account)
  const id=await makeQuestion(teacher)
  const exam=await schedule(teacher,id)
  await student.goto('/siswa/jadwal/'+exam)
  await student.locator('[name=rules]').check()
  await student.locator('#start-exam button').click()
  await expect(student).toHaveURL(/\/siswa\/ujian\/\d+$/)
  const attempt=student.url().split('/').at(-1)
  const kinds=new Set()
  for(let position=1;position<=7;position++){
    await expect(student.locator('#question-number')).toHaveText('Soal '+position+' dari 7')
    await expect(student.locator('#timer')).toHaveText(/^\d\d:\d\d:\d\d$/)
    const pictures=student.locator('#question-panel img[data-media]')
    if(await pictures.count()) {
      await expect.poll(()=>pictures.evaluateAll(arr=>arr.every(n=>n.complete&&n.naturalWidth>0))).toBe(true)
      if(await pictures.count()===2){
        await expect(student.locator('#body-question .katex')).toBeVisible()
        await screenshot(student,'ujian-390')
        await student.setViewportSize({width:1366,height:820})
        await screenshot(student,'ujian-1366')
        await student.setViewportSize({width:390,height:844})
      }
    }
    {
      const scan=await new AxeBuilder({page:student}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa']).analyze()
      issues.push(...scan.violations.map(v=>v.id+' '+v.nodes[0].target+' '+v.nodes[0].failureSummary))
      if(position===1) await student.context().setOffline(true)
    }
    // Simulasikan kehilangan respons setelah commit asli. Server dan isi balasan tetap nyata.
    let original
    if(position===2) {
      await student.route('**/siswa/ujian/*/simpan', async route=>{
        original=route.request().postDataJSON()
        const saved=await route.fetch()
        expect(saved.status()).toBe(200)
        expect((await saved.json()).revision).toBe(1)
        await route.abort('failed')
      },{times:1})
    }
    const duplicate=position===2 ? student.waitForResponse(r=>r.url().endsWith('/simpan') && r.status()===200) : null
    const kind=await answer(student)
    kinds.add(kind)
    if(duplicate) {
      const observed=await duplicate
      expect(observed.request().postDataJSON()).toEqual(original)
      expect(await observed.json()).toMatchObject({duplicate:true,revision:1})
    }
    if(position===1) {
      await student.locator('#flag').click()
      await expect(student.locator('#save-state')).toContainText('mencoba lagi')
      await student.context().setOffline(false)
    }
    await expect(student.locator('#save-state')).toHaveText('Tersimpan di server')
    await expect(student.locator('#nav-count')).toHaveText(position+' / 7')
    if(position===1) {
      const old=await student.locator('#body-question').textContent()
      await student.reload()
      await expect(student.locator('#save-state')).toHaveText('Tersimpan di server')
      expect(await student.locator('#body-question').textContent()).toBe(old)
      await lockAndReturn(student,proctor,exam,attempt)
      await expect(student.locator('#nav-count')).toHaveText('1 / 7')
      await student.locator('#flag').click()
      await expect(student.locator('#save-state')).toHaveText('Tersimpan di server')
    }
    expect(await student.evaluate(()=>document.documentElement.scrollWidth-innerWidth)).toBeLessThanOrEqual(1)
    if(position<7) await student.locator('#next').click()
  }
  expect(kinds.size).toBe(7)
  await student.locator('#finish').click()
  await expect(student.locator('#confirm-summary')).toContainText('7 soal terjawab')
  await student.locator('#confirm').click()
  await expect(student.locator('#receipt')).toContainText('Pengumpulan berhasil')
  await student.reload()
  await expect(student.locator('[data-receipt-attempt]')).toHaveAttribute('data-receipt-attempt',attempt)
  await expect(student.locator('[data-receipt-attempt]')).toHaveAttribute('data-status','SUBMITTED')
  await expect(student.locator('#answer-input')).toHaveCount(0)
  const receiptScan=await new AxeBuilder({page:student}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa']).analyze()
  issues.push(...receiptScan.violations.map(v=>v.id+' '+v.nodes[0].target))
  await student.getByRole('link',{name:'Kembali ke jadwal'}).click()
  await expect(student).toHaveURL(/\/siswa\/jadwal$/)
  await student.goto('/siswa/hasil')
  const row=student.locator('tr').filter({hasText:title}).first()
  await expect(row).toContainText('Menunggu koreksi')
  await expect(row).not.toContainText('/ 100')
  await teacher.goto('/guru/ujian/'+exam)
  await teacher.locator('button[value=close]').click()
  await expect(teacher.locator('button[value=archive]')).toBeVisible()
  await teacher.goto('/guru/nilai/'+exam+'/'+attempt)
  const form=teacher.locator('form[action$="/esai"]')
  await form.locator('[name=score]').fill('4')
  await form.locator('[name=reason]').fill('Langkah dan hasil memenuhi seluruh rubrik.')
  await form.locator('[name=feedback]').fill('Eliminasi dan satuan sudah tepat.')
  await form.locator('button').click()
  await expect(form.locator('[name=score]')).toHaveValue(/^4(?:\.0+)?$/)
  await teacher.goto('/guru/nilai/'+exam)
  await expect(teacher.locator('tr').filter({hasText:account.username})).toContainText('100,00')
  await teacher.locator('[name=publish][value="1"]').click()
  await expect(teacher.locator('.alert-success')).toBeVisible()
  const file=teacher.waitForEvent('download')
  await teacher.getByRole('link',{name:'Excel',exact:true}).click()
  const workbook=await file
  expect(workbook.suggestedFilename()).toMatch(/\.xlsx$/)
  expect(readFileSync(await workbook.path()).subarray(0,2).toString('ascii')).toBe('PK')
  await student.reload()
  await expect(row).toContainText('100 / 100')
  await row.getByRole('link',{name:'Lihat jawaban'}).click()
  await expect(student.locator('main')).toContainText('Eliminasi dan satuan sudah tepat.')
  expect(issues).toEqual([])
  for(const p of [teacher,proctor,student]) await p.context().close()
})
