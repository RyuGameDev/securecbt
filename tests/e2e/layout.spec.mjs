import { test, expect } from '@playwright/test'
import AxeBuilder from '@axe-core/playwright'
import { demo, login, watch } from './environment.mjs'
import { mkdirSync, writeFileSync } from 'node:fs'
import { join } from 'node:path'

const folder = process.env.CBT_REPORT
const routes = {
  public: ['/masuk','/aplikasi'],
  developer: ['/beranda','/admin/pengguna','/admin/impor','/admin/akademik','/admin/sesi/'+demo.strict,'/admin/keamanan','/admin/aplikasi','/admin/sistem','/admin/audit','/profil'],
  guru: ['/beranda','/guru/kelas','/guru/soal','/guru/soal/baru','/guru/soal/pertukaran','/guru/ujian','/guru/ujian/baru?assignment='+demo.assignment,
    '/guru/ujian/'+demo.exam,'/guru/ujian/'+demo.exam+'/pratinjau','/guru/nilai','/guru/nilai/'+demo.closed],
  pengawas: ['/beranda','/pengawasan','/pengawasan/'+demo.exam],
  siswa: ['/beranda','/siswa/jadwal','/siswa/jadwal/'+demo.exam,'/siswa/jadwal/'+demo.strict,'/siswa/hasil']
}

for (const [role, paths] of Object.entries(routes)) {
  test('Tata letak, aksesibilitas dan HTTP · '+role, async ({page}) => {
    test.setTimeout(350_000)
    const issues = [], report=[]
    watch(page,issues)
    if (role!=='public') await login(page,role)
    for (const path of paths) {
      const response = await page.goto(path)
      const name=role+path.replaceAll('/','-').split('?')[0]
      if (response.status()!==200 || new URL(page.url()).pathname!==path.split('?')[0]) {
        issues.push(path+' HTTP '+response.status()+' '+new URL(page.url()).pathname)
        continue
      }
      await page.locator('h1').first().waitFor({state:'attached'})
      if (path.includes('/soal/baru')) await page.locator('[contenteditable="true"]').first().waitFor()
      await page.evaluate(()=>document.fonts.ready)
      for(const [width,height] of [[1366,820],[360,800],[768,1024],[1920,1080]]) {
        await page.setViewportSize({width,height})
        await page.evaluate(()=>new Promise(ok=>requestAnimationFrame(()=>requestAnimationFrame(ok))))
        const extra=await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth)
        if (extra>1) issues.push(name+' '+width+' lebar melebihi layar '+extra)
        let violations=[]
        if ([1366,360].includes(width)) {
          const result=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa']).analyze()
          violations=result.violations.map(v=>({rule:v.id,count:v.nodes.length,example:v.nodes[0].target,detail:v.nodes[0].failureSummary}))
          if (violations.length) issues.push(name+' '+width+' '+violations.map(v=>v.rule).join(','))
        }
        report.push({path,width,extra,violations})
        if(folder){
          mkdirSync(folder,{recursive:true})
          writeFileSync(join(folder,role+'.json'), JSON.stringify(report,null,2))
          if(width!==1920) await page.screenshot({path:join(folder,name+'-'+width+'.png'),animations:'disabled'})
        }
      }
    }
    expect(issues).toEqual([])
  })
}
