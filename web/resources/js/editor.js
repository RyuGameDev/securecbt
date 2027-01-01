import { Editor } from '@tiptap/core'
import StarterKit from '@tiptap/starter-kit'
import Image from '@tiptap/extension-image'
import { TableKit } from '@tiptap/extension-table'
import Superscript from '@tiptap/extension-superscript'
import Subscript from '@tiptap/extension-subscript'

const form = document.querySelector('#question-editor')
const editors = new Map()
let uploading = 0
const fieldsets = Array.from(form.querySelectorAll('[data-option-row]'))
const add = form.querySelector('[data-add-option]')
const remove = form.querySelector('[data-remove-option]')
const kind = form.elements.kind
const csrf = document.querySelector('meta[name=csrf-token]').content

function button(label,icon,action) {
    const b = document.createElement('button')
    b.type = 'button'
    b.className = 'tool-button'
    b.title = label
    b.setAttribute('aria-label',label)
    const graphic = document.createElement('i')
    graphic.className = 'bi bi-' + icon
    graphic.setAttribute('aria-hidden','true')
    b.append(graphic)
    b.addEventListener('click',action)
    return b
}

function start(field) {
    const wrapper = document.createElement('div')
    wrapper.className = 'rich-editor'
    const bar = document.createElement('div')
    bar.className = 'editor-tools'
    bar.setAttribute('role','group')
    bar.setAttribute('aria-label','Format teks')
    const area = document.createElement('div')
    const status = document.createElement('div')
    status.className = 'editor-status'
    status.setAttribute('role','status')
    wrapper.append(bar,area,status)
    field.after(wrapper)
    const label = field.labels[0]
    const editor = new Editor({
        element:area,
        extensions:[
            StarterKit.configure({link:false,heading:false,codeBlock:false,horizontalRule:false}),
            Image.configure({allowBase64:false}),TableKit,Superscript,Subscript,
        ],
        injectCSS:false,
        content:field.value,
        editorProps:{
            attributes:{role:'textbox','aria-multiline':'true','aria-label':label?.textContent.trim() || 'Editor',class:'rich-content'},
            transformPastedHTML(html) {
                // Gambar dan URL tempelan tidak boleh memicu permintaan ke luar origin sekolah.
                const template = document.createElement('template')
                template.innerHTML = html
                template.content.querySelectorAll('img,iframe,object,style,script,link,video,audio,svg').forEach(n=>n.remove())
                template.content.querySelectorAll('*').forEach(n=>[...n.attributes].forEach(a=>n.removeAttribute(a.name)))
                return template.innerHTML
            },
            handleDrop(view,event) {
                if (event.dataTransfer?.files.length || event.dataTransfer?.types.includes('text/html')) {
                    event.preventDefault()
                    return true
                }
                return false
            },
        },
        onUpdate({editor}) { field.value = editor.getHTML() },
    })
    editors.set(field,editor)
    field.hidden = true
    label?.addEventListener('click',() => editor.commands.focus())
    const commands = [
        ['Tebal','type-bold','toggleBold'],['Miring','type-italic','toggleItalic'],['Garis bawah','type-underline','toggleUnderline'],
        ['Superskrip','superscript','toggleSuperscript'],['Subskrip','subscript','toggleSubscript'],
        ['Daftar berpoin','list-ul','toggleBulletList'],['Daftar bernomor','list-ol','toggleOrderedList'],
        ['Paragraf','paragraph','setParagraph'],['Urungkan','arrow-counterclockwise','undo'],['Ulangi','arrow-clockwise','redo'],
    ]
    for (const [name,icon,method] of commands) {
        bar.append(button(name, icon, () => editor.chain().focus()[method]().run()))
    }
    const file = document.createElement('input')
    file.type = 'file'
    file.accept = 'image/png,image/webp,image/jpeg'
    file.hidden = true
    wrapper.append(file)
    file.addEventListener('change', async () => {
        const image = file.files?.[0]
        if (!image) return
        file.value = ''
        const alt = window.prompt('Deskripsi gambar untuk pembaca layar')
        if (!alt?.trim()) {status.textContent = 'Gambar belum ditambahkan. Deskripsi harus diisi.'; return}
        const data = new FormData()
        data.set('file',image)
        status.textContent = 'Mengunggah gambar…'
        uploading++
        form.querySelector('[type="submit"]').disabled = true
        try {
            const response = await fetch(form.dataset.upload, {method:'POST',headers:{Accept:'application/json','X-CSRF-TOKEN':csrf},body:data})
            const result = await response.json()
            if (!response.ok || !result.url) throw new Error(result.errors?.file?.[0] || 'Gambar tidak dapat diunggah.')
            editor.chain().focus().setImage({src:result.url,alt:alt.trim(),width:result.width,height:result.height}).run()
            status.textContent = ''
        } catch (error) {
            status.textContent = error.message?.startsWith('Gunakan') ? error.message : 'Gambar gagal diunggah. Periksa berkas dan koneksi.'
        } finally {
            uploading--
            form.querySelector('[type="submit"]').disabled = uploading > 0
        }
    })
    bar.append(
        button('Unggah gambar','image',()=>file.click()),
        button('Rumus matematika','calculator',()=>{
            const math=window.prompt('Rumus LaTeX tanpa pembatas, misalnya x^2 + y^2')
            if (math?.trim()) editor.chain().focus().insertContent({type:'text',text:'\\('+math.trim()+'\\)'}).run()
        }),
        button('Sisipkan simbol','omega',()=>{
            const symbol=window.prompt('Ketik atau salin simbol berikut','± × ÷ ≠ ≤ ≥ ∞ √ ∠ π Δ α β')
            if (symbol) editor.chain().focus().insertContent({type:'text',text:symbol}).run()
        }),
        button('Sisipkan tabel','table',()=>editor.chain().focus().insertTable({rows:3,cols:3,withHeaderRow:true}).run()),
        button('Tambah baris tabel','plus-square',()=>editor.chain().focus().addRowAfter().run()),
        button('Tambah kolom tabel','layout-three-columns',()=>editor.chain().focus().addColumnAfter().run()),
        button('Hapus tabel','trash3',()=>editor.chain().focus().deleteTable().run()),
    )
}

function sync() {
    for (const field of form.querySelectorAll('[data-rich]')) {
        const enabled = !field.closest('[hidden]:not(textarea)')
        field.disabled = !enabled
        if (enabled && !editors.has(field)) start(field)
    }
    for (const row of fieldsets) {
        row.querySelectorAll('input,textarea').forEach(field=>{
            field.disabled = !!field.parentElement.closest('[hidden]')
        })
    }
    const count = fieldsets.filter(x=>!x.hidden).length
    add.disabled = count >= fieldsets.length
    remove.disabled = count <= 2
}
kind.addEventListener('change',sync)
add.addEventListener('click',()=>{
    const next = fieldsets.find(x=>x.hidden)
    if (next) { next.hidden=false; sync(); next.querySelector('.ProseMirror')?.focus() }
})
remove.addEventListener('click',()=>{
    const last = fieldsets.filter(x=>!x.hidden).at(-1)
    if (last) { last.hidden=true; sync() }
})
form.addEventListener('submit',event=>{
    if (uploading) {
        event.preventDefault()
        return
    }
    for (const [field,editor] of editors) field.value=editor.getHTML()
})
sync()
