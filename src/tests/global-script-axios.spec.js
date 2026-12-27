/**
 * @jest-environment node
 */

/**
 * The script Nextcloud loads on every page does not load axios at boot.
 *
 * WHY THIS EXISTS. On 21 Dec 2026 `openregister-integration-global.js` had
 * grown from 177 KB to 258 KB: the entry imported axiosDefaults.js, which put
 * axios in the every-page script although nothing at boot sends a request.
 * The global compilation now aliases `@nextcloud/axios` to
 * src/shims/nextcloud-axios-global.js (same setting, applied when the first
 * lazy chunk loads axios). This walks the entry's STATIC import graph
 * (dynamic imports are lazy chunks) and fails on an axios import, and checks
 * the alias is still in the global compilation.
 *
 * @spec exclude Build-size guard for the global script; no OpenSpec requirement covers bundle composition.
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

const fs = require('fs')
const path = require('path')

const ROOT = path.resolve(__dirname, '..', '..')
const ENTRY = path.join(ROOT, 'src', 'integration-global.js')

/** Static imports, re-exports and side-effect imports; no dynamic import(). */
const STATIC_IMPORT =
	/(?:import|export)\s[^'"]*?from\s*['"]([^'"]+)['"]|import\s*['"]([^'"]+)['"]/g

/**
 * Remove comments, so a commented-out import neither counts nor hides.
 *
 * @param {string} code Source text.
 * @return {string} The text without comments.
 */
function stripComments(code) {
	return code.replace(/\/\*[\s\S]*?\*\//g, '').replace(/(^|[^:])\/\/.*$/gm, '$1')
}

/**
 * Every specifier the entry's static graph imports, by file.
 *
 * @param {string} entry The entry file.
 * @return {Map<string, string[]>} File to specifiers.
 */
function staticGraph(entry) {
	const files = new Map()
	const stack = [entry]
	while (stack.length > 0) {
		const file = stack.pop()
		if (files.has(file)) {
			continue
		}
		const code = stripComments(fs.readFileSync(file, 'utf8'))
		const specifiers = []
		for (const match of code.matchAll(STATIC_IMPORT)) {
			const specifier = match[1] || match[2]
			specifiers.push(specifier)
			if (specifier.startsWith('.')) {
				const base = path.resolve(path.dirname(file), specifier)
				const local = [base, `${base}.js`, `${base}.vue`].find(
					(c) => fs.existsSync(c) && fs.statSync(c).isFile(),
				)
				if (local) {
					stack.push(local)
				}
			}
		}
		files.set(file, specifiers)
	}
	return files
}

describe('the global script loads no axios at boot', () => {
	it('imports neither @nextcloud/axios nor axiosDefaults statically', () => {
		const offenders = []
		for (const [file, specifiers] of staticGraph(ENTRY)) {
			for (const s of specifiers) {
				if (/^@nextcloud\/axios$|^axios$|axiosDefaults/.test(s)) {
					offenders.push(`${path.relative(ROOT, file)} -> ${s}`)
				}
			}
		}
		expect(offenders).toEqual([])
	})

	it('keeps the global compilation alias to the shim', () => {
		const config = fs.readFileSync(path.join(ROOT, 'webpack.config.js'), 'utf8')
		const global = config.slice(config.indexOf('const globalConfig = {'))
		expect(global).toContain("'@nextcloud/axios$'")
		expect(global).toContain('src/shims/nextcloud-axios-global.js')
	})
})
