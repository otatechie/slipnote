// Builds every icon in public/ from logo-mark.svg. Run: node resources/brand/make-icons.mjs
// The two banners keep their wordmark: only the mark is redrawn in place.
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
await png(svg, 32, 'favicon-32.png')
await png(square, 180, 'apple-touch-icon.png', { opaque: true })
await png(maskable, 512, 'icon-512-maskable.png', { opaque: true })

// favicon.ico: the 16, 32 and 48 px renders wrapped in an ICO directory.
const frames = []
for (const s of [16, 32, 48]) frames.push(await png(svg, s))
const head = Buffer.alloc(6 + 16 * frames.length)
head.writeUInt16LE(1, 2); head.writeUInt16LE(frames.length, 4)
let offset = head.length
frames.forEach((f, i) => {
    const e = 6 + 16 * i, s = [16, 32, 48][i]
    head[e] = s; head[e + 1] = s; head.writeUInt16LE(1, e + 4); head.writeUInt16LE(32, e + 6)
    head.writeUInt32LE(f.length, e + 8); head.writeUInt32LE(offset, e + 12); offset += f.length
})
fs.writeFileSync(pub('favicon.ico'), Buffer.concat([head, ...frames]))

// Banners: find the old mark (the non-background pixels left of the wordmark) and draw the new one over it.
for (const file of ['og.png', 'logo-banner.png']) {
    const data = 'data:image/png;base64,' + fs.readFileSync(pub(file)).toString('base64')
    await page.setContent('<canvas></canvas>')
    const out = await page.evaluate(async ([src, mark]) => {
        const load = s => new Promise(r => { const i = new Image(); i.onload = () => r(i); i.src = s })
        const img = await load(src), c = document.querySelector('canvas'), x = c.getContext('2d')
        c.width = img.width; c.height = img.height; x.drawImage(img, 0, 0)
        const d = x.getImageData(0, 0, 430, c.height), bg = d.data.slice(0, 4)
        let l = 1e9, t = 1e9, r = 0, b = 0
        for (let i = 0; i < d.data.length; i += 4) {
            const p = d.data.subarray(i, i + 4)
            if (bg[3] === 0 ? p[3] < 8 : Math.abs(p[0] - bg[0]) + Math.abs(p[1] - bg[1]) + Math.abs(p[2] - bg[2]) < 24) continue
            const px = (i / 4) % 430, py = Math.floor(i / 4 / 430)
            l = Math.min(l, px); t = Math.min(t, py); r = Math.max(r, px); b = Math.max(b, py)
        }
        const size = Math.max(r - l, b - t) + 1
        x.clearRect(l - 2, t - 2, size + 4, size + 4)
        if (bg[3] !== 0) { x.fillStyle = `rgb(${bg[0]},${bg[1]},${bg[2]})`; x.fillRect(l - 2, t - 2, size + 4, size + 4) }
        x.drawImage(await load(mark), l, t, size, size)
        return [c.toDataURL('image/png').split(',')[1], l, t, size]
    }, [data, url(svg)])
    fs.writeFileSync(pub(file), Buffer.from(out[0], 'base64'))
    console.log(file, 'mark at', out.slice(1).join(','))
}
await browser.close()
