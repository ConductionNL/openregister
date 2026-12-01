// tasks.js: navigation timing, long tasks and script eval for one page, warm.
// node tasks.js <path> [loads]
const { chromium } = require('playwright')
const BASE = process.env.BASE || 'http://localhost:8081'
const path = process.argv[2]
const loads = Number(process.argv[3] || 3)

async function main() {
	const browser = await chromium.launch()
	const context = await browser.newContext({ baseURL: BASE, viewport: { width: 1920, height: 1080 } })
	await context.addInitScript(() => {
		window.__lt = []
		try {
			new PerformanceObserver((list) => {
				for (const e of list.getEntries()) {
					window.__lt.push({ start: Math.round(e.startTime), dur: Math.round(e.duration), attr: (e.attribution || []).map((a) => a.containerSrc || a.containerName || a.name).join(',') })
				}
			}).observe({ type: 'longtask', buffered: true })
		} catch (e) {}
	})
	const page = await context.newPage()
	await page.goto('/index.php/login')
	await page.fill('#user', 'admin')
	await page.fill('#password', 'admin')
	await page.click('button[type=submit]')
	await page.waitForURL(/apps/)
	await page.goto(path); await page.waitForTimeout(2500)
	for (let i = 0; i < loads; i++) {
		await page.goto(path, { waitUntil: 'load' })
		await page.waitForTimeout(2000)
		const r = await page.evaluate(() => {
			const n = performance.getEntriesByType('navigation')[0]
			const res = performance.getEntriesByType('resource')
			const scripts = res.filter((x) => x.initiatorType === 'script' || /\.m?js(\?|$)/.test(x.name))
			const lastScript = scripts.reduce((m, x) => Math.max(m, x.responseEnd), 0)
			const lcp = performance.getEntriesByType('largest-contentful-paint').pop()
			return {
				ttfb: Math.round(n.responseStart), html: Math.round(n.responseEnd), dcl: Math.round(n.domContentLoadedEventEnd), load: Math.round(n.loadEventEnd),
				scripts: scripts.length, lastScriptEnd: Math.round(lastScript),
				lateScripts: scripts.filter((x) => x.startTime > n.domContentLoadedEventEnd).map((x) => Math.round(x.startTime) + '-' + Math.round(x.responseEnd) + ' ' + x.name.replace(/.*\//, '').slice(0, 70)),
				lt: window.__lt,
			}
		})
		console.log(JSON.stringify({ ...r, lt: undefined, lateScripts: undefined }))
		console.log('  late scripts:', r.lateScripts.join(' | '))
		console.log('  long tasks:', r.lt.map((t) => t.start + '+' + t.dur).join(' '))
	}
	await browser.close()
}
main().catch((e) => { console.error(e); process.exit(1) })
