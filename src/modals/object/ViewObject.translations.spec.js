/*!
 * The record modal's translation load and save plumbing: which records get
 * every language of their translatable fields, which fields the loaded maps
 * may replace, and how a save registers, stores and refreshes. Methods run
 * against a plain `this` and stub stores.
 *
 * @spec exclude Client-side record modal state handling.
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import ViewObject from './ViewObject.vue'

jest.mock('../../store/store.js', () => ({
	objectStore: {
		objectItem: null,
		objectTypes: [],
		errors: {},
		registerObjectType: jest.fn(),
		fetchFiles: jest.fn(),
		setObjectItem: jest.fn(),
		saveObject: jest.fn(),
		refreshObjectList: jest.fn(),
		refetchSearchCollection: jest.fn(),
	},
	navigationStore: { setModal: jest.fn(), setDialog: jest.fn() },
	registerStore: {
		registerItem: null,
		setRegisterItem: jest.fn(),
		getRegister: jest.fn(),
	},
	schemaStore: {
		schemaItem: null,
		schemaList: [],
		setSchemaItem: jest.fn(),
		getSchema: jest.fn(),
	},
	dashboardStore: {},
	organisationStore: {},
}))
jest.mock('@codemirror/lang-json', () => ({
	json: jest.fn(),
	jsonParseLinter: jest.fn(),
}))
jest.mock('@nextcloud/dialogs', () => ({ showWarning: jest.fn() }))
jest.mock('@nextcloud/vue', () => ({}))
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, s) => s,
	translatePlural: (app, s) => s,
}))
jest.mock('vue-codemirror6', () => ({}))
jest.mock('vue-material-design-icons/Alert.vue', () => ({}))
jest.mock('vue-material-design-icons/AlertCircle.vue', () => ({}))
jest.mock('vue-material-design-icons/ArrowRight.vue', () => ({}))
jest.mock('vue-material-design-icons/Cancel.vue', () => ({}))
jest.mock('vue-material-design-icons/Check.vue', () => ({}))
jest.mock('vue-material-design-icons/ContentCopy.vue', () => ({}))
jest.mock('vue-material-design-icons/ContentSave.vue', () => ({}))
jest.mock('vue-material-design-icons/Delete.vue', () => ({}))
jest.mock('vue-material-design-icons/ExclamationThick.vue', () => ({}))
jest.mock('vue-material-design-icons/Eye.vue', () => ({}))
jest.mock('vue-material-design-icons/FileOutline.vue', () => ({}))
jest.mock('vue-material-design-icons/FormatListChecks.vue', () => ({}))
jest.mock('vue-material-design-icons/LockOutline.vue', () => ({}))
jest.mock('vue-material-design-icons/OpenInNew.vue', () => ({}))
jest.mock('vue-material-design-icons/Plus.vue', () => ({}))
jest.mock('vue-material-design-icons/Tag.vue', () => ({}))
jest.mock('vue-material-design-icons/TextBoxOutline.vue', () => ({}))
jest.mock('vue-material-design-icons/Upload.vue', () => ({}))
jest.mock('../../components/i18n/TranslationFieldEditor.vue', () => ({}))
jest.mock('../../components/object-relations/ContactsTab.vue', () => ({}))
jest.mock('../../components/object-relations/DeckTab.vue', () => ({}))
jest.mock('../../components/object-relations/EmailsTab.vue', () => ({}))
jest.mock('../../components/object-relations/EventsTab.vue', () => ({}))
jest.mock('../../components/object-relations/RelationsTab.vue', () => ({}))

const { objectStore } = jest.requireMock('../../store/store.js')
const { computed, methods } = ViewObject

/**
 * A plain component context: computed values as getters, methods bound.
 *
 * @param {object} state Data, and computed values or methods to replace
 * @return {object} The context
 */
function modal(state = {}) {
	const vm = { formData: {}, jsonData: '' }
	for (const [name, fn] of Object.entries(computed)) {
		if (!(name in state)) {
			Object.defineProperty(vm, name, {
				get: () => fn.call(vm),
				configurable: true,
				enumerable: true,
			})
		}
	}
	for (const [name, fn] of Object.entries(methods)) {
		if (typeof fn === 'function' && !(name in state)) vm[name] = fn.bind(vm)
	}
	for (const [key, value] of Object.entries(state)) {
		Object.defineProperty(vm, key, {
			value,
			writable: true,
			configurable: true,
			enumerable: true,
		})
	}
	return vm
}

const SCHEMA = {
	id: 7,
	properties: {
		title: { type: 'string', translatable: true },
		summary: { type: 'string', translatable: true },
		count: { type: 'integer' },
	},
}
const RECORD = {
	'@self': { id: 'o-1', register: { id: 3 }, schema: 7 },
	title: 'Hello',
	summary: 'Short',
	count: 2,
}

/**
 * A fetch answer.
 *
 * @param {unknown} body The JSON body
 * @param {boolean} ok Whether the request succeeded
 * @return {object} The response
 */
function answer(body, ok = true) {
	return { ok, json: async () => body }
}

beforeEach(() => {
	jest.clearAllMocks()
	objectStore.errors = {}
	global.fetch = jest.fn()
})

describe('ViewObject loadAllTranslations', () => {
	it('puts every language of the translatable fields in the form and the JSON', async () => {
		global.fetch.mockResolvedValue(
			answer({
				title: { en: 'Hello', nl: 'Hallo' },
				summary: ['x'],
				count: { en: 1 },
			}),
		)
		const vm = modal({
			currentSchema: SCHEMA,
			registerLanguages: ['en', 'nl'],
			formData: { ...RECORD },
		})
		await vm.loadAllTranslations(RECORD)
		expect(global.fetch).toHaveBeenCalledTimes(1)
		const [url, init] = global.fetch.mock.calls[0]
		expect(url).toContain(
			'/apps/openregister/api/objects/3/7/o-1?_translations=all',
		)
		expect(init.headers.Accept).toBe('application/json')
		expect(typeof init.headers.requesttoken).toBe('string')
		expect(vm.formData).toEqual({
			...RECORD,
			title: { en: 'Hello', nl: 'Hallo' },
		})
		expect(JSON.parse(vm.jsonData)).toEqual(vm.formData)
	})

	it('keeps a field the user changed while the languages loaded', async () => {
		const vm = modal({
			currentSchema: SCHEMA,
			registerLanguages: ['en', 'nl'],
			formData: { ...RECORD },
		})
		global.fetch.mockImplementation(async () => {
			vm.formData.summary = 'Edited'
			return answer({ title: { nl: 'Hallo' }, summary: { nl: 'Kort' } })
		})
		await vm.loadAllTranslations(RECORD)
		expect(vm.formData.title).toEqual({ nl: 'Hallo' })
		expect(vm.formData.summary).toBe('Edited')
	})

	it('leaves the form alone when the form was replaced while loading', async () => {
		const vm = modal({
			currentSchema: SCHEMA,
			registerLanguages: ['en', 'nl'],
			formData: { ...RECORD },
		})
		const replaced = { title: 'Other' }
		global.fetch.mockImplementation(async () => {
			vm.formData = replaced
			return answer({ title: { nl: 'Hallo' } })
		})
		await vm.loadAllTranslations(RECORD)
		expect(vm.formData).toBe(replaced)
		expect(vm.jsonData).toBe('')
	})

	it('still rewrites the form and the JSON when the answer is null', async () => {
		global.fetch.mockResolvedValue(answer(null))
		const form = { ...RECORD }
		const vm = modal({
			currentSchema: SCHEMA,
			registerLanguages: ['en', 'nl'],
			formData: form,
		})
		await vm.loadAllTranslations(RECORD)
		expect(vm.formData).not.toBe(form)
		expect(vm.formData).toEqual(RECORD)
		expect(JSON.parse(vm.jsonData)).toEqual(RECORD)
	})

	it.each([
		[
			'a refused request',
			() => global.fetch.mockResolvedValue(answer({}, false)),
		],
		['a network error', () => global.fetch.mockRejectedValue(new Error('down'))],
	])('keeps the record as the page holds it on %s', async (_, arrange) => {
		arrange()
		const form = { ...RECORD }
		const vm = modal({
			currentSchema: SCHEMA,
			registerLanguages: ['en', 'nl'],
			formData: form,
		})
		await vm.loadAllTranslations(RECORD)
		expect(vm.formData).toBe(form)
		expect(vm.jsonData).toBe('')
	})

	it.each([
		['one register language', { registerLanguages: ['en'] }, RECORD],
		[
			'no translatable field',
			{ currentSchema: { properties: { count: {} } } },
			RECORD,
		],
		['no schema', { currentSchema: null }, RECORD],
		['no register', {}, { '@self': { id: 'o', schema: 7 } }],
		['no schema id', {}, { '@self': { id: 'o', register: 3 } }],
		['no object id', {}, { '@self': { register: 3, schema: 7 } }],
	])('fetches nothing with %s', async (_, state, item) => {
		const vm = modal({
			currentSchema: SCHEMA,
			registerLanguages: ['en', 'nl'],
			formData: {},
			...state,
		})
		await vm.loadAllTranslations(item)
		expect(global.fetch).not.toHaveBeenCalled()
	})

	it('reads the top-level id when the metadata holds none', async () => {
		global.fetch.mockResolvedValue(answer({}))
		const vm = modal({
			currentSchema: SCHEMA,
			registerLanguages: ['en', 'nl'],
			formData: {},
		})
		await vm.loadAllTranslations({
			'@self': { register: 3, schema: { id: 7 } },
			id: 'top',
		})
		expect(global.fetch.mock.calls[0][0]).toContain('/objects/3/7/top?')
	})
})

describe('ViewObject storeObject', () => {
	const context = () =>
		modal({ currentRegister: { id: 3 }, currentSchema: { id: 7 } })

	it('registers the type, stores, selects and refreshes the lists', async () => {
		objectStore.saveObject.mockResolvedValue({ id: 'saved' })
		const data = await context().storeObject({ title: 'A' })
		expect(data).toEqual({ id: 'saved' })
		expect(objectStore.registerObjectType).toHaveBeenCalledWith('3-7', 7, 3)
		expect(objectStore.saveObject).toHaveBeenCalledWith('3-7', { title: 'A' })
		expect(objectStore.setObjectItem).toHaveBeenCalledWith({ id: 'saved' })
		expect(objectStore.refreshObjectList).toHaveBeenCalledWith({
			register: 3,
			schema: 7,
		})
		expect(objectStore.refetchSearchCollection).toHaveBeenCalled()
	})

	it("throws the store's reason for a refused save, or a generic one", async () => {
		objectStore.saveObject.mockResolvedValue(null)
		objectStore.errors = { '3-7': { message: 'title is required' } }
		await expect(context().storeObject({})).rejects.toThrow('title is required')
		objectStore.errors = {}
		await expect(context().storeObject({})).rejects.toThrow(
			'Failed to save object',
		)
		expect(objectStore.setObjectItem).not.toHaveBeenCalled()
		expect(objectStore.refreshObjectList).not.toHaveBeenCalled()
	})
})
