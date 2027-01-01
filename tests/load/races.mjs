import { laboratory, demo, Participant } from './harness.mjs'
import { randomUUID } from 'node:crypto'
import assert from 'node:assert/strict'

await laboratory(async (db,{workers})=>{
  const student=new Participant(demo.students.at(-1)), proctor=new Participant(demo.proctors.at(-1))
  await Promise.all([student.login(),proctor.login()])
  const attempts=await Promise.all([student.start(),student.start()])
  assert.equal(attempts[0],attempts[1])
  await student.question(1)
  const payload=student.answer()
  const edits=[payload,{...payload,flagged:true,request_id:randomUUID()}]
  const saved=await Promise.all(edits.map(p=>student.post('simpan',p,{ok:[200,409]})))
  assert.deepEqual(saved.map(r=>r.status).sort(),[200,409])
  const winner=edits[saved.findIndex(r=>r.status===200)]
  assert.equal((await student.post('simpan',winner)).body.duplicate,true)
  assert.equal((await student.question(1)).flagged,winner.flagged)
  const first=(await student.post('koneksi')).body
  await proctor.action(student,'lock',first.generation)
  const locked=(await student.post('koneksi')).body
  assert.equal(locked.status,'LOCKED')
  await student.post('soal',{position:1},{ok:[423]})
  const {code}=await proctor.action(student,'code',locked.generation)
  const unlock=await Promise.all([0,1].map(()=>student.post('buka',{code},{ok:[200,422]})))
  assert.deepEqual(unlock.map(r=>r.status).sort(),[200,422])
  const results=await Promise.all([0,1].map(()=>student.post('kumpulkan',{confirm:true})))
  assert.ok(results.every(r=>r.body.status==='SUBMITTED'&&r.body.receipt===results[0].body.receipt))
  const [[row]]=await db.execute('SELECT COUNT(*) AS count, MAX(revision) AS revision FROM attempt_answers a JOIN attempt_questions q ON q.id=a.attempt_question_id WHERE q.exam_attempt_id=?',[student.attempt])
  assert.equal(row.count,1)
  assert.equal(row.revision,1)
  const [[finalized]]=await db.execute("SELECT COUNT(*) AS n FROM audit_logs WHERE action='ujian.dikumpulkan' AND target=?",[String(student.attempt)])
  assert.equal(finalized.n,1)
  console.log(JSON.stringify({workers,start:'same attempt',save:[200,409],replay:'idempotent',locked:423,unlock:[200,422],submitted:finalized.n,revision:row.revision}))
})
