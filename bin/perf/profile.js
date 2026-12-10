// profile.js: CPU profile of warm loads, self time per function in a time window.
// node profile.js <path> <fromMs> <toMs> [loads]
const { chromium } = require('playwright')
const BASE = process.env.BASE || 'http://localhost:8081'
const [path, from, to] = [process.argv[2], Number(process.argv[3] || 0), Number(process.argv[4] || 5000)]
const loads = Number(process.argv[5] || 3)

async function main() {
	const browser = await chromium.launch()
	const context = await browser.newContext({ baseURL: BASE, viewport: { width: 1920, height: 1080 } })
	const page = await context.newPage()
	await page.goto('/index.php/login')
	await page.fill('#user', 'admin')
	await page.fill('#password', 'admin')
	await page.click('button[type=submit]')
	await page.waitForURL(/apps/)
	await page.goto(path); await page.waitForTimeout(2000)
	const cdp = await context.newCDPSession(page)
	await cdp.send('Profiler.enable')
	await cdp.send('Profiler.setSamplingInterval', { interval: 200 })
	const self = new Map()
	const byUrl = new Map()
	for (let i = 0; i < loads; i++) {
		await cdp.send('Profiler.start')
		const t0 = Date.now()
		await page.goto(path, { waitUntil: 'load' })
		await page.waitForTimeout(1500)
		const { profile } = await cdp.send('Profiler.stop')
		const navStart = await page.evaluate(() => performance.timeOrigin)
		const nodes = new Map(profile.nodes.map((n) => [n.id, n]))
		let t = profile.startTime
		for (let k = 0; k < profile.samples.length; k++) {
			t += profile.timeDeltas[k]
			const ms = (t - profile.startTime) / 1000
			if (ms < from || ms > to) continue
			const n = nodes.get(profile.samples[k])
			const cf = n.callFrame
			if (['(idle)', '(program)', '(root)'].includes(cf.functionName)) continue
			const dt = (profile.timeDeltas[k + 1] || 200) / 1000
			const url = (cf.url || '').replace(/.*\//, '').replace(/\?.*/, '')
			const key = (cf.functionName || '(anon)') + ' @ ' + url + ':' + cf.lineNumber
			self.set(key, (self.get(key) || 0) + dt)
			byUrl.set(url || cf.functionName, (byUrl.get(url || cf.functionName) || 0) + dt)
		}
	}
	const top = (m, n) => [...m].sort((a, b) => b[1] - a[1]).slice(0, n).map(([k, v]) => (v / loads).toFixed(1).padStart(6) + ' ms  ' + k).join('\n')
	console.log('by script (avg per load, window ' + from + '-' + to + ' ms):\n' + top(byUrl, 15))
	console.log('\nby function:\n' + top(self, 25))
	await browser.close()
}
main().catch((e) => { console.error(e); process.exit(1) })
