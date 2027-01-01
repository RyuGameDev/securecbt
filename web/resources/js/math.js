import renderMathInElement from 'katex/contrib/auto-render'
import 'katex/dist/katex.min.css'

export function typeset(root = document) {
    for (const node of root.querySelectorAll('[data-math]')) {
        renderMathInElement(node,{
            delimiters:[{left:'\\[',right:'\\]',display:true},{left:'\\(',right:'\\)',display:false},{left:'$$',right:'$$',display:true}],
            throwOnError:false, trust:false, strict:'warn', maxSize:10, maxExpand:500,
        })
    }
}
