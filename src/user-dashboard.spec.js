/*!
 * The user-dashboard entry: it polls for the Nextcloud dashboard tile and,
 * only once the tile exists, loads the umbrella app, which registers
 * translations and integrations and mounts the integration grid once.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => `t:${text}`,
	translatePlural: (app, one) => one,
}))
jest.mock('./integrations/bootstrap.js', () => ({
	ensureIntegrationRegistry: jest.fn(),
}))
jest.mock('./services/libraryTranslations.js', () => ({
	registerLibraryTranslations: jest.fn(),
}))
jest.mock('@conduction/nextcloud-vue/dist/esm/library-style.js', () => ({}), {
	virtual: true,
})
jest.mock(
	'@conduction/nextcloud-vue/dist/esm/components/CnIntegrationWidgetGrid/CnIntegrationWidgetGrid.vue.js',
	() => {
		const { h } = require('vue')
		return {
			__esModule: true,
			default: {
				name: 'CnIntegrationWidgetGrid',
				props: { surface: String },
				render() {
					return h(
						'div',
						{ class: 'grid', 'data-surface': this.surface },
						this.t('openregister', 'Integrations'),
					)
				},
			},
		}
	},
	{ virtual: true },
)

/**
 * Let the dynamic import of the umbrella module settle.
 *
 * @return {Promise<void>}
 */
async function flush() {
	for (let i = 0; i < 10; i++) {
		await Promise.resolve()
	}
}

/**
 * Load the entry afresh.
 *
 * @return {object} The mocked bootstrap modules.
 */
function load() {
	jest.resetModules()
	require('./user-dashboard.js')
	return {
		boot: require('./integrations/bootstrap.js'),
		l10n: require('./services/libraryTranslations.js'),
	}
}

describe('user-dashboard entry', () => {
	beforeEach(() => {
		document.body.innerHTML = ''
		jest.useFakeTimers()
	})
	afterEach(() => {
		jest.useRealTimers()
		delete window.OCA
	})

	it('registers a callback with the Nextcloud dashboard and mounts into the panel it hands over', async () => {
		const register = jest.fn()
		window.OCA = { Dashboard: { register } }
		const { boot, l10n } = load()
		expect(register).toHaveBeenCalledTimes(1)
		expect(register.mock.calls[0][0]).toBe('openregister-integrations')
		jest.advanceTimersByTime(5000)
		await flush()
		// Not in the user's layout: the dashboard never calls back, nothing loads.
		expect(l10n.registerLibraryTranslations).not.toHaveBeenCalled()
		expect(boot.ensureIntegrationRegistry).not.toHaveBeenCalled()

		const panel = document.createElement('div')
		document.body.appendChild(panel)
		register.mock.calls[0][1](panel, { widget: {} })
		await flush()
		expect(panel.dataset.openregisterMounted).toBe('1')
		expect(panel.querySelector('.grid').dataset.surface).toBe('user-dashboard')
		expect(l10n.registerLibraryTranslations).toHaveBeenCalledTimes(1)
	})

	it('registers with a dashboard API that appears after the script ran', async () => {
		const register = jest.fn()
		load()
		jest.advanceTimersByTime(200)
		window.OCA = { Dashboard: { register } }
		jest.advanceTimersByTime(100)
		expect(register).toHaveBeenCalledTimes(1)
		jest.advanceTimersByTime(3000)
		expect(register).toHaveBeenCalledTimes(1)
	})

	it('registers translations and integrations and mounts the grid into the tile', async () => {
		document.body.innerHTML = '<div id="openregister-integrations"></div>'
		const { boot, l10n } = load()
		await flush()
		expect(l10n.registerLibraryTranslations).toHaveBeenCalledTimes(1)
		expect(boot.ensureIntegrationRegistry).toHaveBeenCalledTimes(1)
		const tile = document.getElementById('openregister-integrations')
		expect(tile.matches('[data-openregister-mounted="1"]')).toBe(true)
		const grid = tile.querySelector('.grid')
		expect(grid.dataset.surface).toBe('user-dashboard')
		expect(grid.textContent).toBe('t:Integrations')
		jest.advanceTimersByTime(5000)
		await flush()
		expect(tile.querySelectorAll('.grid')).toHaveLength(1)
	})

	it('loads nothing of the umbrella app while there is no tile', async () => {
		const { boot, l10n } = load()
		jest.advanceTimersByTime(5000)
		await flush()
		expect(l10n.registerLibraryTranslations).not.toHaveBeenCalled()
		expect(boot.ensureIntegrationRegistry).not.toHaveBeenCalled()
		expect(document.querySelectorAll('.grid')).toHaveLength(0)
	})

	it('does not mount twice into an already mounted tile', async () => {
		document.body.innerHTML =
			'<div id="openregister-integrations" data-openregister-mounted="1"></div>'
		load()
		await flush()
		expect(document.querySelectorAll('.grid')).toHaveLength(0)
	})

	it('polls for a tile that appears late and mounts it once', async () => {
		load()
		jest.advanceTimersByTime(300)
		await flush()
		expect(document.querySelectorAll('.grid')).toHaveLength(0)
		document.body.innerHTML = '<div id="openregister-integrations"></div>'
		jest.advanceTimersByTime(100)
		await flush()
		expect(document.querySelectorAll('.grid')).toHaveLength(1)
		jest.advanceTimersByTime(3000)
		await flush()
		expect(document.querySelectorAll('.grid')).toHaveLength(1)
	})

	it('stops polling after thirty attempts', async () => {
		const clearSpy = jest.spyOn(window, 'clearInterval')
		load()
		jest.advanceTimersByTime(2900)
		expect(clearSpy).not.toHaveBeenCalled()
		jest.advanceTimersByTime(100)
		expect(clearSpy).toHaveBeenCalledTimes(1)
		document.body.innerHTML = '<div id="openregister-integrations"></div>'
		jest.advanceTimersByTime(1000)
		await flush()
		expect(document.querySelectorAll('.grid')).toHaveLength(0)
		clearSpy.mockRestore()
	})

	it('also tries once the document has loaded', async () => {
		const state = jest
			.spyOn(document, 'readyState', 'get')
			.mockReturnValue('loading')
		load()
		document.body.innerHTML = '<div id="openregister-integrations"></div>'
		document.dispatchEvent(new Event('DOMContentLoaded'))
		await flush()
		expect(document.querySelectorAll('.grid')).toHaveLength(1)
		state.mockRestore()
	})

	it('clears the mount mark when the umbrella chunk fails, so a later try can mount', async () => {
		jest.doMock('./user-dashboard/umbrella.js', () => {
			throw new Error('chunk load failed')
		})
		const error = jest.spyOn(console, 'error').mockImplementation(() => {})
		document.body.innerHTML = '<div id="openregister-integrations"></div>'
		load()
		await flush()
		expect(
			document
				.getElementById('openregister-integrations')
				.matches('[data-openregister-mounted=""]'),
		).toBe(true)
		expect(error).toHaveBeenCalledTimes(1)
		error.mockRestore()
		jest.dontMock('./user-dashboard/umbrella.js')
	})

	it('shows a loading state in the panel at once and removes it when the grid has mounted', async () => {
		const register = jest.fn()
		window.OCA = { Dashboard: { register } }
		load()
		const panel = document.createElement('div')
		document.body.appendChild(panel)
		register.mock.calls[0][1](panel, { widget: {} })

		// Synchronously, before the umbrella chunk has arrived.
		expect(
			panel.querySelectorAll('.icon-loading[data-openregister-loading]'),
		).toHaveLength(1)
		expect(panel.getAttribute('aria-busy')).toBe('true')
		expect(panel.querySelector('.grid')).toBeNull()

		await flush()
		expect(panel.querySelector('.grid')).not.toBeNull()
		expect(panel.querySelector('[data-openregister-loading]')).toBeNull()
		expect(panel.hasAttribute('aria-busy')).toBe(false)
	})

	it('takes the loading state away when the umbrella chunk fails', async () => {
		jest.doMock('./user-dashboard/umbrella.js', () => {
			throw new Error('chunk load failed')
		})
		const error = jest.spyOn(console, 'error').mockImplementation(() => {})
		document.body.innerHTML = '<div id="openregister-integrations"></div>'
		load()
		const tile = document.getElementById('openregister-integrations')
		expect(tile.querySelector('[data-openregister-loading]')).not.toBeNull()
		await flush()
		expect(tile.querySelector('[data-openregister-loading]')).toBeNull()
		expect(tile.hasAttribute('aria-busy')).toBe(false)
		error.mockRestore()
		jest.dontMock('./user-dashboard/umbrella.js')
	})

	/**
	 * Put the widget's leaf-script initial state on the page, as Nextcloud renders it.
	 *
	 * @param {*} value The state value
	 * @return {void}
	 */
	function leafState(value) {
		const input = document.createElement('input')
		input.type = 'hidden'
		input.id = 'initial-state-openregister-dashboard-leaf-scripts'
		input.value = btoa(JSON.stringify(value))
		document.body.appendChild(input)
	}

	/**
	 * The script URLs the entry added to the document head.
	 *
	 * @return {string[]}
	 */
	function headScripts() {
		return [...document.head.querySelectorAll('script')].map((script) =>
			script.getAttribute('src'),
		)
	}

	it('loads no leaf bundle while there is no tile', () => {
		document.head.innerHTML = ''
		leafState(['/apps/planninq/js/planninq-leaves.js?v=1'])
		load()
		expect(headScripts()).toEqual([])
	})

	it('loads the leaf bundles in order, without async, once the tile is drawn', () => {
		document.head.innerHTML = ''
		const register = jest.fn()
		window.OCA = { Dashboard: { register } }
		leafState([
			'/apps/planninq/l10n/nl.js?v=1',
			'/apps/planninq/js/planninq-leaves.js?v=1',
			42,
		])
		load()
		expect(headScripts()).toEqual([])

		const panel = document.createElement('div')
		document.body.appendChild(panel)
		register.mock.calls[0][1](panel, { widget: {} })

		expect(headScripts()).toEqual([
			'/apps/planninq/l10n/nl.js?v=1',
			'/apps/planninq/js/planninq-leaves.js?v=1',
		])
		document.head.querySelectorAll('script').forEach((script) => {
			expect(script.async).toBe(false)
		})
	})

	it('does not add a leaf bundle that is already on the page', () => {
		document.head.innerHTML =
			'<script src="/apps/planninq/js/planninq-leaves.js?v=1"></script>'
		document.body.innerHTML = '<div id="openregister-integrations"></div>'
		leafState(['/apps/planninq/js/planninq-leaves.js?v=1'])
		load()
		expect(headScripts()).toEqual(['/apps/planninq/js/planninq-leaves.js?v=1'])
	})

	it('mounts without leaf bundles when the state is absent or unreadable', async () => {
		document.head.innerHTML = ''
		document.body.innerHTML = '<div id="openregister-integrations"></div>'
		const input = document.createElement('input')
		input.id = 'initial-state-openregister-dashboard-leaf-scripts'
		input.value = 'not base64 json'
		document.body.appendChild(input)
		load()
		await flush()
		expect(headScripts()).toEqual([])
		expect(document.querySelector('.grid')).not.toBeNull()

		document.head.innerHTML = ''
		document.body.innerHTML = '<div id="openregister-integrations"></div>'
		leafState({ not: 'a list' })
		load()
		expect(headScripts()).toEqual([])
	})

	it('has no static imports, so the entry never joins the shared vendor chunk', () => {
		const fs = require('fs')
		const path = require('path')
		const source = fs.readFileSync(
			path.join(__dirname, 'user-dashboard.js'),
			'utf8',
		)
		expect(source).not.toMatch(/^\s*import\s[^(]/m)
		expect(source).not.toMatch(/\brequire\(/)
		expect(source).toMatch(
			/import\(\s*\/\* webpackChunkName: "user-dashboard-umbrella" \*\/ '\.\/user-dashboard\/umbrella\.js'\s*\)/,
		)
	})
})
