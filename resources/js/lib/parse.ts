/** Rows of a CSV file, with quoted cells. The separator is guessed from the first line. */
export function parseCsv(text: string, limit = 500): string[][] {
    const first = text.slice(0, text.indexOf('\n') < 0 ? undefined : text.indexOf('\n'))
    const separator = [',', ';', '\t'].reduce((a, b) => first.split(b).length > first.split(a).length ? b : a)
    const rows: string[][] = [[]]
    let cell = '', quoted = false
    const endCell = () => { rows[rows.length - 1].push(cell); cell = '' }
    for (let i = text.charCodeAt(0) === 0xfeff ? 1 : 0; i < text.length; i++) {
        const c = text[i]
        if (quoted) {
            if (c !== '"') cell += c
            else if (text[i + 1] === '"') { cell += '"'; i++ }
            else quoted = false
        } else if (c === '"' && cell === '') quoted = true
        else if (c === separator) endCell()
        else if (c === '\n' || c === '\r') {
            if (c === '\r' && text[i + 1] === '\n') i++
            endCell()
            if (rows.length >= limit) return rows
            rows.push([])
        } else cell += c
    }
    if (cell !== '' || rows[rows.length - 1].length) endCell()
    else rows.pop()
    return rows
}

export type Inline = { kind: 'text' | 'bold' | 'italic' | 'code'; text: string } | { kind: 'link'; text: string; href: string }
export type Block =
    | { kind: 'heading'; level: number; content: Inline[] }
    | { kind: 'paragraph' | 'quote'; content: Inline[] }
    | { kind: 'list'; ordered: boolean; items: Inline[][] }
    | { kind: 'code'; text: string }
    | { kind: 'rule' }

/** The common parts of Markdown, as data: nothing from the file is ever put into the page as HTML. */
export function parseMarkdown(text: string): Block[] {
    const blocks: Block[] = []
    const lines = text.replace(/\r\n?/g, '\n').split('\n')
    for (let i = 0; i < lines.length; i++) {
        const line = lines[i]
        const heading = /^(#{1,6})\s+(.*?)\s*#*$/.exec(line)
        if (/^\s*$/.test(line)) continue
        if (/^```/.test(line)) {
            const code = []
            while (++i < lines.length && !/^```/.test(lines[i])) code.push(lines[i])
            blocks.push({ kind: 'code', text: code.join('\n') })
        } else if (heading) blocks.push({ kind: 'heading', level: heading[1].length, content: inline(heading[2]) })
        else if (/^\s*([-*_])(\s*\1){2,}\s*$/.test(line)) blocks.push({ kind: 'rule' })
        else if (/^\s*([-*+]|\d+[.)])\s+/.test(line)) {
            const items = []
            const ordered = /^\s*\d/.test(line)
            for (; i < lines.length && /^\s*([-*+]|\d+[.)])\s+/.test(lines[i]); i++) items.push(inline(lines[i].replace(/^\s*([-*+]|\d+[.)])\s+/, '')))
            i--
            blocks.push({ kind: 'list', ordered, items })
        } else {
            const quote = /^>\s?/.test(line)
            const paragraph = [line]
            while (i + 1 < lines.length && !/^\s*$|^#{1,6}\s|^```|^\s*([-*+]|\d+[.)])\s/.test(lines[i + 1])) paragraph.push(lines[++i])
            blocks.push({ kind: quote ? 'quote' : 'paragraph', content: inline(paragraph.map(l => quote ? l.replace(/^>\s?/, '') : l).join(' ')) })
        }
    }
    return blocks
}

function inline(text: string): Inline[] {
    const parts: Inline[] = []
    let last = 0
    for (const m of text.matchAll(/`([^`]+)`|\*\*([^*]+)\*\*|__([^_]+)__|\*([^*\s][^*]*)\*|\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g)) {
        if (m.index > last) parts.push({ kind: 'text', text: text.slice(last, m.index) })
        if (m[1]) parts.push({ kind: 'code', text: m[1] })
        else if (m[2] ?? m[3]) parts.push({ kind: 'bold', text: m[2] ?? m[3] })
        else if (m[4]) parts.push({ kind: 'italic', text: m[4] })
        else parts.push({ kind: 'link', text: m[5], href: m[6] })
        last = m.index + m[0].length
    }
    if (last < text.length) parts.push({ kind: 'text', text: text.slice(last) })
    return parts
}
