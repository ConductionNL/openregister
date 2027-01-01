/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Webpack plugin: writes js/openregister-page-chunks.json, mapping each
 * manifest route to the lazy chunks of the view it renders, so the page HTML
 * can carry that view's scripts (templates/index.php ->
 * ScriptManifestLoader::addPageScripts).
 *
 * Every OpenRegister view is a lazy chunk (src/registry.js). Without this the
 * browser only learns which chunks the page needs once openregister-main.js
 * has run and the router has resolved the route. By then Nextcloud core has
 * queued its own DOMContentLoaded handlers and its browserslist chunk (together
 * ~130-170 ms of main thread on the reference stack), and the view's chunks run
 * after them, so the main region painted ~550-700 ms in. Carried as script tags
 * ahead of the entry, the chunks are installed before the app mounts and the
 * view renders in the entry's own task.
 *
 * @spec exclude Build tooling: which chunks a page's HTML carries; no OpenSpec requirement covers it.
 */

const fs = require('fs')
const path = require('path')

/**
 * The views src/registry.js loads lazily, by registry name.
 *
 * @param {string} source The text of src/registry.js
 * @return {Object<string, string>} Registry name -> the request it imports
 */
function registryImports(source) {
	const imports = {}
	const pattern = /(\w+):\s*page\(\s*\(\)\s*=>\s*import\(\s*['"]([^'"]+)['"]\s*\)/g
	let match
	while ((match = pattern.exec(source)) !== null) {
		imports[match[1]] = match[2]
	}
	return imports
}

/**
 * The routes of the manifest pages that render a registry view.
 *
 * @param {Array<object>} manifests The bundled manifest and its fragments
 * @return {Array<{route: string, component: string}>} One entry per page with a route and a component
 */
function manifestRoutes(manifests) {
	return manifests
		.flatMap((manifest) =>
			Array.isArray(manifest?.pages) ? manifest.pages : [],
		)
		.filter(
			(page) =>
				typeof page.route === 'string' && typeof page.component === 'string',
		)
		.map((page) => ({ route: page.route, component: page.component }))
}

/**
 * The resource path of a module, also when webpack concatenated it.
 *
 * @param {object|null} module A webpack module
 * @return {string|null} Its resource path
 */
function moduleResource(module) {
	if (!module) {
		return null
	}
	return module.resource || module.rootModule?.resource || null
}

/**
 * The JS files of every lazy chunk group the registry opens, by import request.
 *
 * @param {Iterable<object>} chunkGroups The compilation's chunk groups
 * @param {string} registryPath Absolute path of src/registry.js
 * @return {Map<string, Array<string>>} Import request -> JS files
 */
function filesByRequest(chunkGroups, registryPath) {
	const byRequest = new Map()
	for (const group of chunkGroups) {
		for (const origin of group.origins || []) {
			if (
				moduleResource(origin.module) !== registryPath
				|| typeof origin.request !== 'string'
			) {
				continue
			}
			const files = group.chunks
				.flatMap((chunk) => Array.from(chunk.files))
				.map((file) => file.split('?')[0])
				.filter((file) => file.endsWith('.js'))
			byRequest.set(origin.request, [...new Set(files)])
		}
	}
	return byRequest
}

/**
 * Route -> the files its view needs beyond the entry's own.
 *
 * @param {object} input The inputs
 * @param {Array<{route: string, component: string}>} input.routes The manifest routes
 * @param {Object<string, string>} input.imports Registry name -> import request
 * @param {Map<string, Array<string>>} input.files Import request -> JS files
 * @param {Array<string>} input.entryFiles Files the entry already loads
 * @param {function(string): number} [input.sizeOf] Bytes of an emitted file
 * @param {number} [input.maxBytes] Leave out a route whose view is heavier than this
 * @return {Object<string, Array<string>>} Route -> JS files, routes without lazy chunks left out
 */
function pageChunks({
	routes,
	imports,
	files,
	entryFiles,
	sizeOf = () => 0,
	maxBytes = Infinity,
}) {
	const loaded = new Set(entryFiles)
	const manifest = {}
	for (const { route, component } of routes) {
		const request = imports[component]
		const chunks = (request && files.get(request)) || []
		const own = chunks.filter((file) => !loaded.has(file))
		const bytes = own.reduce((sum, file) => sum + sizeOf(file), 0)
		if (own.length > 0 && bytes <= maxBytes && !(route in manifest)) {
			manifest[route] = own
		}
	}
	return manifest
}

/**
 * Writes `<output>/<filename>` after every emit.
 */
class PageChunksManifest {
	/**
	 * @param {object} options The options
	 * @param {string} options.registry Absolute path of src/registry.js
	 * @param {Array<string>} options.manifests Absolute paths of the manifest and its fragments
	 * @param {string} options.entry The entry that mounts the app
	 * @param {string} options.filename The file to write in the output directory
	 * @param {number} [options.maxBytes] Leave out a route whose view chunks are heavier than this
	 */
	constructor(options) {
		this.options = options
	}

	/**
	 * @param {object} compiler The webpack compiler
	 * @return {void}
	 */
	apply(compiler) {
		compiler.hooks.afterEmit.tap('PageChunksManifest', (compilation) => {
			const { registry, manifests, entry, filename, maxBytes } = this.options
			const entrypoint = compilation.entrypoints.get(entry)
			if (!entrypoint) {
				return
			}
			const manifest = pageChunks({
				routes: manifestRoutes(
					manifests.map((file) =>
						JSON.parse(fs.readFileSync(file, 'utf8')),
					),
				),
				imports: registryImports(fs.readFileSync(registry, 'utf8')),
				files: filesByRequest(compilation.chunkGroups, registry),
				entryFiles: entrypoint.getFiles().map((file) => file.split('?')[0]),
				sizeOf: (file) => {
					const emitted = path.join(compiler.options.output.path, file)
					return fs.existsSync(emitted) ? fs.statSync(emitted).size : 0
				},
				maxBytes,
			})
			fs.writeFileSync(
				path.join(compiler.options.output.path, filename),
				JSON.stringify(manifest, null, '\t') + '\n',
			)
		})
	}
}

module.exports = PageChunksManifest
module.exports.registryImports = registryImports
module.exports.manifestRoutes = manifestRoutes
module.exports.filesByRequest = filesByRequest
module.exports.pageChunks = pageChunks
