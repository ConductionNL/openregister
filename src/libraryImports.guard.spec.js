/*!
 * Every named import the app takes from '@conduction/nextcloud-vue' is a name
 * the library's entry actually exports.
 *
 * A name the entry does not export is `undefined` at runtime, and webpack
 * only WARNS about it ("export 'X' was not found"). A component imported that
 * way renders as an unknown, empty element: the record page's Tasks tab
 * shipped exactly so, because CnTasksTab is not exported by the entry. The
 * unit tests could not see it either: they mock the whole library with a
 * proxy that answers every name.
 *
 * So this reads the source, not a mock: the names imported in src/ against
 * the names the installed library's ESM entry exports (its own, plus the
 * `export * from '@nextcloud/vue'` it re-exports).
 *
 * @spec openspec/changes/archive/2026-12-05-record-tasks-tab/tasks.md#task-2.2
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

const fs = require('fs')
const path = require('path')

const ROOT = path.resolve(__dirname, '..')
const LIBRARY_ENTRY = path.join(
	ROOT,
	'node_modules/@conduction/nextcloud-vue/dist/esm/index.js',
)
const NEXTCLOUD_VUE_ENTRY = path.join(
	ROOT,
	'node_modules/@nextcloud/vue/dist/index.mjs',
)

/**
 * The names an ES module's `export { ... }` lists declare, `a as b` counted as `b`.
 *
 * @param {string} source The module source
 * @return {Set<string>} The exported names
 */
function exportedNames(source) {
	const names = new Set()
	for (const match of source.matchAll(/export\s*\{([^}]*)\}/g)) {
		for (const part of match[1].split(',')) {
			const name = part
				.trim()
				.split(/\s+as\s+/)
				.pop()
				.trim()
			if (name !== '') {
				names.add(name)
			}
		}
	}

	return names
}

/**
 * The app's source files: .js and .vue under src/, without specs and test helpers.
 *
 * @param {string} dir The directory to walk
 * @return {string[]} The file paths
 */
function sourceFiles(dir) {
	const files = []
	for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
		const full = path.join(dir, entry.name)
		if (entry.isDirectory()) {
			if (entry.name !== '__mocks__' && entry.name !== '__tests__') {
				files.push(...sourceFiles(full))
			}
		} else if (
			/\.(js|vue)$/.test(entry.name)
			&& !/\.(spec|test)\.js$/.test(entry.name)
		) {
			files.push(full)
		}
	}

	return files
}

/**
 * The names a file imports by name from '@conduction/nextcloud-vue' itself (not a subpath).
 *
 * @param {string} source The file source
 * @return {string[]} The imported names, `a as b` counted as `a`
 */
function importedNames(source) {
	const names = []
	const pattern =
		/import\s*\{([^}]*)\}\s*from\s*['"]@conduction\/nextcloud-vue['"]/g
	for (const match of source.matchAll(pattern)) {
		for (const part of match[1].split(',')) {
			const name = part
				.replace(/\/\/.*$/gm, '')
				.trim()
				.split(/\s+as\s+/)[0]
				.trim()
			if (name !== '') {
				names.push(name)
			}
		}
	}

	return names
}

describe('imports from @conduction/nextcloud-vue', () => {
	const exported = new Set([
		...exportedNames(fs.readFileSync(LIBRARY_ENTRY, 'utf8')),
		...exportedNames(fs.readFileSync(NEXTCLOUD_VUE_ENTRY, 'utf8')),
	])

	it('reads a library entry that exports components', () => {
		// A broken parse would make every import look missing, or none.
		expect(exported.has('CnObjectSidebar')).toBe(true)
		expect(exported.has('NcButton')).toBe(true)
		expect(exported.size).toBeGreaterThan(500)
	})

	it('finds the named imports in src/', () => {
		const objectDetails = fs.readFileSync(
			path.join(ROOT, 'src/views/object/ObjectDetails.vue'),
			'utf8',
		)
		expect(importedNames(objectDetails)).toContain('CnPagination')
	})

	it('imports by name only what the library entry exports', () => {
		const missing = []
		for (const file of sourceFiles(path.join(ROOT, 'src'))) {
			for (const name of importedNames(fs.readFileSync(file, 'utf8'))) {
				if (!exported.has(name)) {
					missing.push(`${path.relative(ROOT, file)}: ${name}`)
				}
			}
		}

		expect(missing).toEqual([])
	})
})
