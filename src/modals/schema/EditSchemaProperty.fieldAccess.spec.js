/**
 * The property editor's "Who may see and change this field" section: the
 * groups it offers, and the authorization block it saves.
 *
 * @spec openspec/changes/modelling-field-access-editor/specs/row-field-level-security/spec.md#requirement-field-access-is-edited-in-the-property-editor
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import EditSchemaProperty from './EditSchemaProperty.vue'
import { schemaStore } from '../../store/store.js'

jest.mock('../../store/store.js', () => ({
	__esModule: true,
	navigationStore: {},
	registerStore: {},
	schemaStore: {},
}))
jest.mock('@conduction/nextcloud-vue', () => ({ __esModule: true, CnPropertyAccessEditor: {} }))
jest.mock('@nextcloud/vue', () => ({ __esModule: true }))
jest.mock('@nextcloud/axios', () => ({ __esModule: true, default: {} }))
jest.mock('@nextcloud/router', () => ({ __esModule: true, generateUrl: (p) => p }))
jest.mock('vue-material-design-icons/Cancel.vue', () => ({}))
jest.mock('../../components/shared/CloseCancelButton.vue', () => ({}))
jest.mock('vue-material-design-icons/ContentSaveOutline.vue', () => ({}))
jest.mock('vue-material-design-icons/Plus.vue', () => ({}))

/**
 * A form: the component's initial data with its methods bound to it.
 *
 * @return {object}
 */
function form() {
	const ctx = EditSchemaProperty.data.call({})
	Object.entries(EditSchemaProperty.methods).forEach(([name, fn]) => {
		ctx[name] = fn.bind(ctx)
	})
	ctx.closeModal = () => {}
	ctx.isDateProperty = false
	return ctx
}

/**
 * Load a property, save it, and hand back the saved property.
 *
 * @param {object} property The stored property.
 * @param {Function} [edit] A change to the form before saving.
 * @return {object} The property handed to saveSchema().
 */
function saveRoundTrip(property, edit = () => {}) {
	let saved = null
	Object.assign(schemaStore, {
		schemaPropertyKey: 'salaris',
		schemaItem: { id: 1, title: 'medewerker', required: [], properties: { salaris: JSON.parse(JSON.stringify(property)) } },
		saveSchema: jest.fn((schema) => {
			saved = schema
			return Promise.resolve({ response: { ok: true } })
		}),
	})
	const ctx = form()
	ctx.initializeSchemaItem()
	edit(ctx)
	ctx.addSchemaProperty()
	return saved.properties.salaris
}

describe('EditSchemaProperty field access', () => {
	it('saves a property without rules exactly as before: no authorization block', () => {
		const saved = saveRoundTrip({ type: 'number' })
		expect(saved).not.toHaveProperty('authorization')
	})

	it('saves the block the editor wrote for the salary field', () => {
		const block = { read: [{ group: 'hr' }, { group: 'payroll' }], update: [{ group: 'payroll' }] }
		const saved = saveRoundTrip({ type: 'number' }, (ctx) => {
			ctx.properties.authorization = block
		})
		expect(saved.authorization).toEqual(block)
	})

	it('keeps a stored rule with a condition untouched', () => {
		const block = { read: [{ group: 'public', match: { _organisation: '$organisation' } }] }
		const saved = saveRoundTrip({ type: 'string', authorization: block })
		expect(saved.authorization).toEqual(block)
	})

	it('drops the block when the editor emptied it', () => {
		const saved = saveRoundTrip({ type: 'number', authorization: { read: [{ group: 'hr' }] } }, (ctx) => {
			ctx.properties.authorization = null
		})
		expect(saved).not.toHaveProperty('authorization')
	})

	it('offers the Nextcloud groups, and none when they cannot be read', async () => {
		const ctx = form()
		global.fetch = jest.fn().mockResolvedValue({ ok: true, json: async () => ({ ocs: { data: { groups: ['hr', 'payroll'] } } }) })
		await ctx.loadFieldAccessGroups()
		expect(ctx.fieldAccessGroups).toEqual([{ id: 'hr', name: 'hr' }, { id: 'payroll', name: 'payroll' }])

		global.fetch = jest.fn().mockRejectedValue(new Error('offline'))
		await ctx.loadFieldAccessGroups()
		expect(ctx.fieldAccessGroups).toEqual([])
	})
})
