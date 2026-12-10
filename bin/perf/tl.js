// tl.js <path> [loads]: main-thread tasks >= 8 ms of a warm load with their top children (EvaluateScript url, layout, events).
// tl.js <path> [loads]: main-thread task timeline of a warm load (tasks >= 8 ms, ms from navigation start),
// each task's top children by self time (script url for EvaluateScript/FunctionCall/v8.compile).
const { chromium } = require('playwright')
const BASE = 'http://localhost:8081'
const target = process.argv[2]; const loads = Number(process.argv[3] || 2)
;(async () => {
	const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: 1920, height: 1080 } }); const p = await c.newPage()
	await p.goto(BASE + '/index.php/login'); await p.fill('#user', 'admin'); await p.fill('#password', 'admin'); await p.click('button[type=submit]'); await p.waitForURL(/apps/)
	await p.goto(BASE + target); await p.waitForTimeout(2000)
	for (let i = 0; i < loads; i++) {
		const cdp = await c.newCDPSession(p); const ev = []
		cdp.on('Tracing.dataCollected', (e) => ev.push(...e.value))
		const done = new Promise((r) => cdp.once('Tracing.tracingComplete', r))
		await cdp.send('Tracing.start', { categories: 'devtools.timeline,v8,disabled-by-default-devtools.timeline,blink.user_timing,loading', transferMode: 'ReportEvents' })
		await p.goto(BASE + target, { waitUntil: 'load' }); await p.waitForTimeout(1200)
		await cdp.send('Tracing.end'); await done; await cdp.detach()
		const nav = ev.find((e) => e.name === 'navigationStart' && e.args?.data?.isLoadingMainFrame && /openregister|apps/.test(e.args.data.documentLoaderURL || ''))
			|| ev.filter((e) => e.name === 'navigationStart').pop()
		const t0 = nav.ts
		const mainPid = nav.pid; const mainTid = nav.tid
		const main = ev.filter((e) => e.pid === mainPid && e.tid === mainTid && e.ph === 'X' && e.ts >= t0)
		const tasks = main.filter((e) => e.name === 'RunTask' && e.dur >= 8000)
		const marks = ev.filter((e) => e.pid === mainPid && ['domContentLoadedEventEnd', 'loadEventEnd', 'firstContentfulPaint', 'largestContentfulPaint::Candidate'].includes(e.name) && e.ts >= t0)
		console.log(`--- load ${i + 1}: ` + marks.map((m) => `${m.name.replace('::Candidate', '')}@${Math.round((m.ts - t0) / 1000)}`).join(' '))
		for (const t of tasks) {
			const kids = main.filter((e) => e !== t && e.ts >= t.ts && e.ts + (e.dur || 0) <= t.ts + t.dur && ['EvaluateScript', 'FunctionCall', 'v8.compile', 'UpdateLayoutTree', 'Layout', 'Paint', 'ParseHTML', 'TimerFire', 'FireAnimationFrame', 'v8.run', 'RunMicrotasks', 'EventDispatch', 'ParseAuthorStyleSheet', 'PrePaint'].includes(e.name))
			const top = {}
			for (const k of kids) {
				if (['v8.run', 'RunMicrotasks', 'FunctionCall', 'EventDispatch', 'TimerFire', 'FireAnimationFrame'].includes(k.name) && kids.some((o) => o !== k && o.ts >= k.ts && o.ts + o.dur <= k.ts + k.dur && o.name === 'EvaluateScript')) continue
				const url = (k.args?.data?.url || k.args?.data?.functionName || k.args?.fileName || '').split('/').pop().split('?')[0].slice(0, 55)
				const key = k.name + (url ? ' ' + url : '') + (k.args?.data?.type ? ' ' + k.args.data.type : '')
				top[key] = (top[key] || 0) + k.dur
			}
			const desc = Object.entries(top).sort((a, b) => b[1] - a[1]).slice(0, 3).map(([k, v]) => `${k} ${Math.round(v / 1000)}`).join(' | ')
			console.log(`${String(Math.round((t.ts - t0) / 1000)).padStart(5)} +${String(Math.round(t.dur / 1000)).padStart(3)}  ${desc}`)
		}
	}
	await b.close()
})().catch((e) => { console.error(e); process.exit(1) })
