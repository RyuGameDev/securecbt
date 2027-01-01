import { readFileSync } from 'node:fs'

export const baseURL = process.env.CBT_URL
if (!/^http:\/\/127\.0\.0\.1:\d{4,5}$/.test(baseURL || '') || !process.env.CBT_ACCOUNTS)
  throw Error('Gunakan CBT_URL loopback dan CBT_ACCOUNTS dari cbt:demo --json pada instalasi khusus uji.')
export const demo = JSON.parse(readFileSync(process.env.CBT_ACCOUNTS, 'utf8').replace(/^\uFEFF/, ''))
if (!demo.closed || !demo.strict || demo.students?.length < 3 || demo.siswa?.username !== '000001')
  throw Error('Gunakan hanya data sintetis E2E.')

export async function login(page, role, account = demo[role]) {
  await page.goto('/masuk')
  await page.locator('#username').fill(account.username)
  await page.locator('#password').fill(account.password)
  await page.getByRole('button',{name:'Masuk',exact:true}).click()
  await page.waitForURL('**/beranda')
}

export function watch(page, issues) {
  page.on('pageerror', e => issues.push(e.message.slice(0,180)))
  page.on('response', r => {
    if (r.status() >= 500) issues.push(new URL(r.url()).pathname + ' HTTP ' + r.status())
  })
  page.on('console', m => {
    if (m.type()==='error' && /content security policy|refused to (?:execute|load)|uncaught/i.test(m.text())) issues.push(m.text().slice(0,150))
  })
}
