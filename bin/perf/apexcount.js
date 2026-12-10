const { chromium } = require('playwright')
;(async () => {
	const browser = await chromium.launch()
	const context = await browser.newContext({ baseURL: 'http://localhost:8081', viewport: { width: 1920, height: 1080 } })
	await context.addInitScript(() => {
		window.__apex = []
		let A
		Object.defineProperty(window, 'ApexCharts', {
			configurable: true,
			get() { return A },
			set(v) {
				A = v
				for (const m of ['render', 'updateOptions', 'updateSeries', 'destroy', 'update', '_windowResizeHandler', 'windowResizeHandler', 'parentResizeHandler', '_parentResizeCallback']) {
					const f = v.prototype[m]
					if (typeof f !== 'function') continue
					v.prototype[m] = function (...args) {
						const t = performance.now()
						const r = f.apply(this, args)
						if (!this['__l'+m+t]) { this['__l'+m+t] = 1; window.__apex.push([m, Math.round(t), Math.round(performance.now() - t), (this.w && this.w.config.chart.type)]) }
						return r
					}
				}
			},
		})
	})
	const page = await context.newPage()
	await page.goto('/index.php/login'); await page.fill('#user', 'admin'); await page.fill('#password', 'admin'); await page.click('button[type=submit]'); await page.waitForURL(/apps/)
	await page.goto(process.argv[2]); await page.waitForTimeout(2000)
	await page.goto(process.argv[2], { waitUntil: 'load' }); await page.waitForTimeout(2500)
	console.log(JSON.stringify(await page.evaluate(() => window.__apex)))
	await browser.close()
})()
