/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The page chunks manifest maps each manifest route to the lazy chunks of the
 * registry view it renders, minus what the entry already loads.
 *
 * @spec exclude Unit test of a build tooling script.
 */

const fs = require('fs')
const os = require('os')
const path = require('path')
const PageChunksManifest = require('./page-chunks-manifest.js')
const { registryImports, manifestRoutes, filesByRequest, pageChunks } =
	PageChunksManifest

const REGISTRY = '/app/src/registry.js'

/**
 * A chunk group as webpack hands it over.
 *
 * @param {string} request The import request of its origin
 * @param {Array<string>} files The JS files of its chunks
 * @param {object} [module] The origin module
 * @return {object} The chunk group
 */
function group(request, files, module = { resource: REGISTRY }) {
	return {
		origins: [{ module, request }],
		chunks: files.map((file) => ({
			files: new Set([file, file.replace(/\.js$/, '.css')]),
		})),
	}
}

describe('page chunks manifest', () => {
	it('reads every lazy view of the registry, also when the import wraps', () => {
		const source = [
			'export default {',
			"\tDashboard: page(() => import('./views/dashboard/DashboardIndex.vue')),",
			'\tMigrationPacksIndex: page(',
			"\t\t() => import('./views/migrationPack/MigrationPacksIndex.vue'),",
			'\t),',
			'\tEager: page(EagerView),',
			'}',
		].join('\n')

		expect(registryImports(source)).toEqual({
			Dashboard: './views/dashboard/DashboardIndex.vue',
			MigrationPacksIndex: './views/migrationPack/MigrationPacksIndex.vue',
		})
	})

	it("reads OpenRegister's own registry completely", () => {
		const source = fs.readFileSync(
			path.join(__dirname, '..', 'src', 'registry.js'),
			'utf8',
		)
		const lazy = (source.match(/\w+:\s*page\(\s*\(\)\s*=>\s*import\(/g) || [])
			.length

		expect(lazy).toBeGreaterThan(0)
		expect(Object.keys(registryImports(source))).toHaveLength(lazy)
	})

	it('takes the routed pages that name a component, across fragments', () => {
		const routes = manifestRoutes([
			{
				pages: [
					{ id: 'a', route: '/a', component: 'A' },
					{ id: 'flows', route: '/flows', type: 'index' },
				],
			},
			{ pages: [{ id: 'b', route: '/b/:id', component: 'B' }] },
			{ menu: [] },
		])

		expect(routes).toEqual([
			{ route: '/a', component: 'A' },
			{ route: '/b/:id', component: 'B' },
		])
	})

	it('collects the JS files of the groups the registry opens', () => {
		const files = filesByRequest(
			[
				group('./views/A.vue', ['a.js', 'shared.js']),
				group('./views/B.vue', ['b.js'], {
					rootModule: { resource: REGISTRY },
				}),
				group('./elsewhere.vue', ['x.js'], { resource: '/app/src/main.js' }),
				{ origins: [{ module: null, request: './y.vue' }], chunks: [] },
			],
			REGISTRY,
		)

		expect(Array.from(files.entries())).toEqual([
			['./views/A.vue', ['a.js', 'shared.js']],
			['./views/B.vue', ['b.js']],
		])
	})

	it('maps routes to their view chunks without what the entry loads', () => {
		const manifest = pageChunks({
			routes: [
				{ route: '/a', component: 'A' },
				{ route: '/a', component: 'B' },
				{ route: '/c', component: 'Unknown' },
				{ route: '/d', component: 'D' },
			],
			imports: { A: './A.vue', B: './B.vue', D: './D.vue' },
			files: new Map([
				['./A.vue', ['a.js', 'vendor.js']],
				['./B.vue', ['b.js']],
				['./D.vue', ['vendor.js']],
			]),
			entryFiles: ['vendor.js', 'main.js'],
		})

		expect(manifest).toEqual({ '/a': ['a.js'] })
	})

	it('leaves out a route whose view is heavier than the cap', () => {
		const manifest = pageChunks({
			routes: [
				{ route: '/light', component: 'L' },
				{ route: '/heavy', component: 'H' },
			],
			imports: { L: './L.vue', H: './H.vue' },
			files: new Map([
				['./L.vue', ['l.js']],
				['./H.vue', ['h1.js', 'h2.js']],
			]),
			entryFiles: [],
			sizeOf: (file) => ({ 'l.js': 500, 'h1.js': 600, 'h2.js': 600 })[file],
			maxBytes: 1000,
		})

		expect(manifest).toEqual({ '/light': ['l.js'] })
	})

	it('writes the manifest after emit', () => {
		const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'page-chunks-'))
		try {
			const registry = path.join(dir, 'registry.js')
			const manifestFile = path.join(dir, 'manifest.json')
			fs.writeFileSync(
				registry,
				"export default { A: page(() => import('./A.vue')), B: page(() => import('./B.vue')) }",
			)
			fs.writeFileSync(
				manifestFile,
				JSON.stringify({
					pages: [
						{ route: '/a', component: 'A' },
						{ route: '/b', component: 'B' },
					],
				}),
			)
			let afterEmit
			const compiler = {
				options: { output: { path: dir } },
				hooks: {
					afterEmit: {
						tap: (name, fn) => {
							afterEmit = fn
						},
					},
				},
			}
			new PageChunksManifest({
				registry,
				manifests: [manifestFile],
				entry: 'main',
				filename: 'chunks.json',
				maxBytes: 100,
			}).apply(compiler)

			fs.writeFileSync(path.join(dir, 'a.js'), 'x'.repeat(10))
			fs.writeFileSync(path.join(dir, 'b.js'), 'x'.repeat(1000))
			afterEmit({
				entrypoints: new Map([
					['main', { getFiles: () => ['main.js?v=1'] }],
				]),
				chunkGroups: [
					group('./A.vue', ['a.js', 'main.js'], { resource: registry }),
					group('./B.vue', ['b.js'], { resource: registry }),
				],
			})

			expect(
				JSON.parse(fs.readFileSync(path.join(dir, 'chunks.json'), 'utf8')),
			).toEqual({ '/a': ['a.js'] })
		} finally {
			fs.rmSync(dir, { recursive: true, force: true })
		}
	})

	it('writes nothing when the entry is not in this compilation', () => {
		const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'page-chunks-'))
		try {
			let afterEmit
			const compiler = {
				options: { output: { path: dir } },
				hooks: {
					afterEmit: {
						tap: (name, fn) => {
							afterEmit = fn
						},
					},
				},
			}
			new PageChunksManifest({
				registry: REGISTRY,
				manifests: [],
				entry: 'main',
				filename: 'chunks.json',
			}).apply(compiler)

			afterEmit({ entrypoints: new Map(), chunkGroups: [] })

			expect(fs.existsSync(path.join(dir, 'chunks.json'))).toBe(false)
		} finally {
			fs.rmSync(dir, { recursive: true, force: true })
		}
	})
})
