/**
 * Test-only stub of @conduction/nextcloud-vue.
 *
 * The real package transitively pulls in @nextcloud/vue + @nextcloud/auth +
 * @nextcloud/browser-storage which is a chain of CJS+ESM that jest cannot
 * parse. The unit tests only exercise the *factory wiring* of our store
 * modules (setObjectItem, refreshObjectList, etc.), so we hand back a
 * minimal pinia-style store factory that merges plugin actions + state.
 */

const { defineStore } = require('pinia')

function createObjectStore(id, options = {}) {
	const plugins = options.plugins || []

	// Merge state / actions / getters from each plugin into one pinia store
	// definition. Plugins are objects produced by filesPlugin(), etc.
	const merged = {
		state: () => {
			const state = {
				objectTypes: [],
				pagination: {},
			}
			for (const p of plugins) {
				if (typeof p?.state === 'function') {
					Object.assign(state, p.state())
				}
			}
			return state
		},
		getters: {},
		actions: {
			registerObjectType(type) {
				if (!this.objectTypes.includes(type)) this.objectTypes.push(type)
			},
			fetchCollection() {
				return []
			},
			getPagination() {
				return { total: 0, page: 1, pages: 0, limit: 25 }
			},
		},
	}
	for (const p of plugins) {
		Object.assign(merged.getters, p?.getters || {})
		Object.assign(merged.actions, p?.actions || {})
	}

	return defineStore(id, merged)
}

function noopPlugin(name) {
	return () => ({
		name,
		state: () => ({}),
		getters: {},
		actions: {},
	})
}

/**
 * Mirrors the REAL liveUpdatesPlugin contract (plugin name, contributed state
 * keys, subscribe/unsubscribe action names and handle shape) so factory-wiring
 * tests catch drift between this stub and the published API. Transport
 * behaviour (notify_push, polling, refetch-on-event) is deliberately NOT
 * simulated here — that lives in @conduction/nextcloud-vue's own test suite.
 *
 * @return {object} Plugin definition matching the real plugin's shape
 */
function liveUpdatesPlugin() {
	return {
		name: 'liveUpdates',
		state: () => ({
			liveStatus: 'offline',
			liveSubscriptions: 0,
			liveLastEventAt: null,
		}),
		getters: {},
		actions: {
			async subscribe(type, id) {
				this.liveSubscriptions += 1
				return {
					_livePlugin: true,
					type,
					id,
					eventKey: id ? `or-object-${id}` : `or-collection-${type}`,
				}
			},
			unsubscribe(handle) {
				if (!handle || !handle._livePlugin) return
				this.liveSubscriptions = Math.max(0, this.liveSubscriptions - 1)
			},
		},
	}
}

// The library's session pick helpers: same storage key and shape, so a store that shares the pick is tested for real.
const SESSION_PICK_KEY = 'cn:source-pick'
function readSessionSourcePick() {
	try {
		const parsed = JSON.parse(window.sessionStorage.getItem(SESSION_PICK_KEY) || 'null')
		const register = parsed && typeof parsed.register === 'string' ? parsed.register : ''
		return { register, schema: register && typeof parsed.schema === 'string' ? parsed.schema : '' }
	} catch {
		return { register: '', schema: '' }
	}
}
function writeSessionSourcePick(pick) {
	const register = typeof pick?.register === 'string' ? pick.register : ''
	if (register === '') {
		window.sessionStorage.removeItem(SESSION_PICK_KEY)
		return
	}
	window.sessionStorage.setItem(SESSION_PICK_KEY, JSON.stringify({ register, schema: pick.schema || '' }))
}

module.exports = {
	createObjectStore,
	readSessionSourcePick,
	writeSessionSourcePick,
	filesPlugin: noopPlugin('files'),
	auditTrailsPlugin: noopPlugin('auditTrails'),
	relationsPlugin: noopPlugin('relations'),
	registerMappingPlugin: noopPlugin('registerMapping'),
	lifecyclePlugin: noopPlugin('lifecycle'),
	searchPlugin: noopPlugin('search'),
	selectionPlugin: noopPlugin('selection'),
	liveUpdatesPlugin,
	// The dashboard widget registry is empty here: no library widget type resolves.
	getWidgetTypeEntry: () => null,
	loadLazyComponent: (component) => Promise.resolve(component || null),
	// The field access editor renders nothing here; its own tests live in the library.
	CnPropertyAccessEditor: {
		name: 'CnPropertyAccessEditor',
		props: [
			'modelValue',
			'groups',
			'required',
			'schemaAuthorization',
			'disabled',
		],
		render: () => require('vue').h('div'),
	},
	// The dialog shell hands everything to NcDialog, whatever stand-in the spec gives @nextcloud/vue,
	// so a dialog's own markup reads as it did; the shell itself is tested in the library.
	CnDialog: {
		name: 'CnDialog',
		inheritAttrs: false,
		render() {
			const { h } = require('vue')
			const NcDialog = require('@nextcloud/vue').NcDialog
			if (NcDialog) {
				return h(NcDialog, this.$attrs, this.$slots)
			}
			// A spec whose @nextcloud/vue stand-in has no NcDialog: the title, the body and the footer.
			return h('div', { class: 'cn-dialog-stub' }, [
				h('h2', this.$attrs.name),
				this.$slots.default?.(),
				this.$slots.actions?.(),
			])
		},
	},
}
