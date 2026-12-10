// survey.js: warm full-load survey of pages on the reference stack, with request waves.
// node survey.js <runs> <path> [<path> ...]
const { chromium } = require('playwright')
const perf = require(process.env.PERF_JS || '/srv/or-main/node_modules/@conduction/nextcloud-vue/testing/performance.js')
const BASE = process.env.BASE || 'http://localhost:8081'
const runs = Number(process.argv[2] || 3)
const paths = process.argv.slice(3)

async function main() {
	const browser = await chromium.launch()
	const context = await browser.newContext({ baseURL: BASE, viewport: { width: 1920, height: 1080 } })
	const page = await context.newPage()
	await page.goto('/index.php/login')
	await page.fill('#user', process.env.NCUSER || 'admin')
	await page.fill('#password', process.env.NCPASS || 'admin')
	await page.click('button[type=submit]')
	await page.waitForURL(/apps/)
	for (const p of paths) {
		const totals = []
		let last
		await perf.measureLoad(page, p, { timeoutMs: 15000 })
		for (let i = 0; i < runs; i++) {
			const starts = new Map()
			const t0 = Date.now()
			const onReq = (r) => starts.set(r, Date.now() - t0)
			page.on('request', onReq)
			const r = await perf.measureLoad(page, p, { timeoutMs: 15000 })
			page.off('request', onReq)
			totals.push(r.usableMs)
			last = { r, starts }
		}
		const sorted = totals.filter((x) => x !== null).sort((a, b) => a - b)
		const med = sorted.length ? sorted[Math.floor(sorted.length / 2)] : null
		console.log(`\n${p}  totals=${totals.join('/')} median=${med} fcp=${last.r.firstContentMs} req=${last.r.requests.length} pending=${last.r.pending.join(',')}`)
		if (process.env.WAVES) {
			const rows = []
			for (const [req, s] of last.starts) {
				const u = req.url()
				if (!/\/(apps|ocs|index\.php)\//.test(u) || /\.(js|mjs|css|svg|png|woff2?)(\?|$)/.test(u)) continue
				const done = last.r.requests.find((x) => x.url === u)
				rows.push(`  ${String(s).padStart(5)} +${done ? String(done.ms).padStart(4) : '   ?'}  ${req.method()} ${u.replace(BASE, '').slice(0, 140)}`)
			}
			console.log(rows.join('\n'))
		}
	}
	await browser.close()
}
main().catch((e) => { console.error(e); process.exit(1) })
