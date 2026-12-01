// stacks.js: for samples in a script, which outer caller (first frame outside it, root side) drives them.
const { chromium } = require('playwright')
const BASE = 'http://localhost:8081'
const [path, match] = [process.argv[2], process.argv[3] || 'apexcharts']
;(async () => {
	const browser = await chromium.launch()
	const context = await browser.newContext({ baseURL: BASE, viewport: { width: 1920, height: 1080 } })
	const page = await context.newPage()
	await page.goto('/index.php/login'); await page.fill('#user', 'admin'); await page.fill('#password', 'admin'); await page.click('button[type=submit]'); await page.waitForURL(/apps/)
	await page.goto(path); await page.waitForTimeout(2000)
	const cdp = await context.newCDPSession(page)
	await cdp.send('Profiler.enable'); await cdp.send('Profiler.setSamplingInterval', { interval: 200 })
	await cdp.send('Profiler.start')
	await page.goto(path, { waitUntil: 'load' }); await page.waitForTimeout(2000)
	const { profile } = await cdp.send('Profiler.stop')
	const nodes = new Map(profile.nodes.map((n) => [n.id, n]))
	const parent = new Map()
	for (const n of profile.nodes) for (const c of (n.children || [])) parent.set(c, n.id)
	const agg = new Map()
	for (let k = 0; k < profile.samples.length; k++) {
		let id = profile.samples[k]
		const chain = []
		while (id !== undefined) { chain.push(nodes.get(id).callFrame); id = parent.get(id) }
		chain.reverse() // root first
		const i = chain.findIndex((cf) => cf.url.includes(match))
		const leaf = chain[chain.length - 1]
		const isNative = !leaf.url
		if (i < 0 && !(isNative && chain.some((cf) => cf.url.includes(match)))) continue
		const outer = chain.slice(Math.max(0, i - 4), i).map((cf) => (cf.functionName || '(anon)') + '@' + cf.url.replace(/.*\//, '').slice(0, 40) + ':' + cf.lineNumber).join(' > ')
		const first = chain[i]
		const key = outer + ' >> ' + (first.functionName || '(anon)') + ':' + first.columnNumber
		agg.set(key, (agg.get(key) || 0) + (profile.timeDeltas[k + 1] || 200) / 1000)
	}
	console.log([...agg].sort((a, b) => b[1] - a[1]).slice(0, 15).map(([k, v]) => v.toFixed(0).padStart(5) + ' ms  ' + k).join('\n'))
	await browser.close()
})()
