import { globSync, readFileSync } from 'node:fs'
import { afterEach, describe, expect, it } from 'vitest'
import { bn } from '@/lib/bn'
import { count, n, setLocale, size, t } from '@/lib/i18n'
import { kindOf, previewOf } from '@/lib/kinds'
import { parseCsv, parseMarkdown } from '@/lib/parse'
import type { Item } from '@/lib/types'

afterEach(() => setLocale('en'))

describe('language', () => {
    // Everything in quotes that begins like a sentence is one, but for these.
    const words = new Set(['Almirah', 'English', 'B', 'KB', 'MB', 'GB', 'TB', '"', 'N', 'S', 'D', 'F', 'F2', 'Del', 'Esc', 'Enter', 'Escape', 'Tab', 'Delete', 'Backspace', 'Arrow', 'ArrowDown', 'ArrowUp', 'ArrowLeft', 'ArrowRight', 'Arrow',
        'Shift F', 'Ctrl A', 'Ctrl X, Ctrl V', 'Ctrl C, Ctrl V', 'GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'X-Requested-With', 'XMLHttpRequest', 'X-XSRF-TOKEN', 'Content-Type', 'Upload-Offset', 'AbortError', 'Thumbs.db'])
    const code = globSync('resources/js/**/*.{ts,tsx}').filter(f => !f.endsWith('bn.ts')).map(f => readFileSync(f, 'utf8')).join('\n')

    it('has every sentence in Bangla', () => {
        const found = [...code.matchAll(/'((?:[^'\\\n]|\\.)*)'/g)].map(m => m[1]).filter(s => /^["A-Z{]/.test(s) && !words.has(s))
        expect(found.length).toBeGreaterThan(300)
        expect(found.filter(s => !(s in bn))).toEqual([])
    })
    it('keeps the same places for values', () => {
        const places = (s: string) => (s.match(/\{\w+\}/g) ?? []).sort()
        for (const [en, bangla] of Object.entries(bn)) expect(places(bangla), en).toEqual(places(en))
    })
    it('has nothing left over', () => expect(Object.keys(bn).filter(k => !k.startsWith('color ') && !code.includes(`'${k}'`))).toEqual([]))
    it('writes Bangla digits', () => {
        setLocale('bn')
        expect(n(1234567)).toBe('১২,৩৪,৫৬৭')
        expect(count('{n} file', '{n} files', 3)).toBe('৩টি ফাইল')
        expect(t('"{name}" is back', { name: 'Q-118.pdf' })).toContain('Q-118.pdf')
    })
    it('shortens sizes', () => expect([0, 1023, 1024, 1536, 5 * 1024 ** 3, 150 * 1024 ** 2].map(size)).toEqual(['0 B', '1,023 B', '1 KB', '1.5 KB', '5 GB', '150 MB']))
})

describe('files', () => {
    const file = (mime: string, name = 'x', size = 10) => ({ folder: false, mime, name, size }) as Item
    it('knows kinds', () => {
        expect(kindOf(file('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'))).toBe('spreadsheet')
        expect(kindOf(file('application/vnd.openxmlformats-officedocument.wordprocessingml.document'))).toBe('document')
        expect(kindOf(file('application/json'))).toBe('code')
        expect(kindOf({ ...file(''), folder: true })).toBe('folder')
    })
    it('shows only what a browser can show', () => {
        expect(previewOf(file('image/png'))).toBe('image')
        expect(previewOf(file('image/tiff'))).toBeNull()
        expect(previewOf(file('text/markdown'))).toBe('markdown')
        expect(previewOf(file('text/plain', 'x', 3_000_000))).toBeNull()
        expect(previewOf(file('application/vnd.openxmlformats-officedocument.wordprocessingml.document'))).toBeNull()
    })
    it('reads CSV', () => {
        expect(parseCsv('a,b\r\n"x, y","say ""hi"""\n')).toEqual([['a', 'b'], ['x, y', 'say "hi"']])
        expect(parseCsv('a;b\n1,5;2')).toEqual([['a', 'b'], ['1,5', '2']])
        expect(parseCsv('"two\nlines",z')).toEqual([['two\nlines', 'z']])
        expect(parseCsv('')).toEqual([])
    })
    it('reads Markdown without letting a script in', () => {
        const blocks = parseMarkdown('# Title\n\nA **bold** [link](https://example.com) and [bad](javascript:alert(1))\n\n- one\n- two')
        expect(blocks.map(b => b.kind)).toEqual(['heading', 'paragraph', 'list'])
        expect(JSON.stringify(blocks)).not.toMatch(/"href":"javascript/)
    })
})
