// Builds every icon in public/ from logo-mark.svg. Run: node resources/brand/make-icons.mjs
// The share image and the README banner are drawn whole: the mark and the name in the site's Inter.
// Links to these files carry a hash of their contents (App\Support\PublicAsset), so new icons get new URLs.
import { chromium } from 'playwright'
import fs from 'fs'
import path from 'path'

const root = path.resolve(import.meta.dirname, '../..')
const pub = f => path.join(root, 'public', f)
const svg = fs.readFileSync(path.join(import.meta.dirname, 'logo-mark.svg'), 'utf8')
const url = s => 'data:image/svg+xml;base64,' + Buffer.from(s).toString('base64')
// Square for icons the OS rounds itself; maskable also keeps the drawing inside the safe zone.
const square = svg.replace(' rx="28"', '')
const maskable = square.replace('<g id="mark">', '<g id="mark" transform="translate(64 64) scale(0.8) translate(-64 -64)">')

const browser = await chromium.launch({ executablePath: process.env.CHROME || undefined })
const page = await browser.newPage({ viewport: { width: 1200, height: 630 }, deviceScaleFactor: 1 })

async function png(source, size, file, { opaque = false } = {}) {
    await page.setContent(`<body style="margin:0;background:${opaque ? '#fff' : 'transparent'}"><img src="${url(source)}" width="${size}" height="${size}" style="display:block">`)
    const shot = await page.locator('img').screenshot({ omitBackground: !opaque })
    if (file) fs.writeFileSync(pub(file), shot)
    return shot
}

await png(svg, 176, 'logo-mark.png')
await png(svg, 512, 'icon-512.png')
await png(svg, 192, 'favicon-192.png')

// Small sizes are rendered from the mark's 24-unit grid at whole-pixel scales (×0.5, ×1, ×2), so the straight runs
// of the wire sit on pixel boundaries instead of blurring across two. At 16px the hook keeps only its top run.
const path24 = /<path d="([^"]+)"/.exec(svg)[1]
const small = size => {
    const k = size / 32, hook = size === 16 ? path24.replace(/L9\.5 10A3\.5.*$/, 'L10 10') : path24
    const nudge = size === 16 ? 0.5 : 0
    return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${size} ${size}">${svg.match(/<defs>[\s\S]*?<\/defs>/)[0].replace(/(x1|x2|y1|y2)="[\d.]+"/g, m => m.replace(/[\d.]+/, v => String(Number(v) * size / 128)))}`
        + `<rect width="${size}" height="${size}" rx="${size * 28 / 128}" fill="url(#tile)"/>`
        + `<path d="${hook}" transform="translate(${4 * k + nudge} ${4 * k + nudge}) scale(${k})" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>`
}
await png(small(32), 32, 'favicon-32.png')
await png(square, 180, 'apple-touch-icon.png', { opaque: true })
await png(maskable, 512, 'icon-512-maskable.png', { opaque: true })

// favicon.ico: the 16, 32 and 48 px renders wrapped in an ICO directory.
const frames = []
for (const s of [16, 32, 48]) frames.push(await png(small(s), s))
const head = Buffer.alloc(6 + 16 * frames.length)
head.writeUInt16LE(1, 2); head.writeUInt16LE(frames.length, 4)
let offset = head.length
frames.forEach((f, i) => {
    const e = 6 + 16 * i, s = [16, 32, 48][i]
    head[e] = s; head[e + 1] = s; head.writeUInt16LE(1, e + 4); head.writeUInt16LE(32, e + 6)
    head.writeUInt32LE(f.length, e + 8); head.writeUInt32LE(offset, e + 12); offset += f.length
})
fs.writeFileSync(pub('favicon.ico'), Buffer.concat([head, ...frames]))

// The share image and the README banner: the mark beside the name in Inter Bold, as the site's header sets it.
const inter = fs.readFileSync(path.join(root, 'resources/fonts/Inter-Latin.woff2')).toString('base64')
for (const [file, background] of [['og.png', '#f3f5fa'], ['logo-banner.png', 'transparent']]) {
    await page.setContent(`<style>
        @font-face { font-family: Inter; src: url(data:font/woff2;base64,${inter}) format('woff2'); font-weight: 100 900; }
        body { margin: 0; width: 1200px; height: 630px; background: ${background}; display: flex; align-items: center; justify-content: center; gap: 32px; }
        span { font: 700 104px/1 Inter, sans-serif; letter-spacing: -0.02em; color: #2e58f5; padding-bottom: 6px; }
    </style><img src="${url(svg)}" width="146" height="146"><span>SlipNote</span>`)
    await page.evaluate(() => document.fonts.ready)
    fs.writeFileSync(pub(file), await page.screenshot({ omitBackground: background === 'transparent' }))
}
await browser.close()
