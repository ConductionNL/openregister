/**
 * The field access section of EditSchemaProperty: the editor's block lands on
 * the property, an empty answer drops the key, and the groups are loaded.
 *
 * @spec openspec/changes/archive/2026-12-05-modelling-field-access-editor/tasks.md#task-2.1
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import EditSchemaProperty from './EditSchemaProperty.vue'
import { fetchGroupIds } from '../../services/nextcloudGroups.js'

jest.mock('../../store/store.js', () => ({
	__esModule: true,
	navigationStore: {},
	registerStore: {},
	schemaStore: {},
}))
jest.mock('@nextcloud/vue', () => ({ __esModule: true }))
jest.mock('@nextcloud/axios', () => ({ __esModule: true, default: {} }))
jest.mock('@nextcloud/router', () => ({ __esModule: true, generateUrl: (p) => p }))
jest.mock('vue-material-design-icons/Cancel.vue', () => ({}))
jest.mock('../../components/shared/CloseCancelButton.vue', () => ({}))
jest.mock('vue-material-design-icons/ContentSaveOutline.vue', () => ({}))
jest.mock('vue-material-design-icons/Plus.vue', () => ({}))
jest.mock('../../services/nextcloudGroups.js', () => ({
	__esModule: true,
	fetchGroupIds: jest.fn(),
	groupOptions: (ids) => ids.map((id) => ({ id, displayname: id })),
}))

/**
 * A plain context for the component's methods.
 *
 * @param {object} properties The property being edited.
 * @return {object}
 */
function context(properties = {}) {
	return {
		properties,
		accessGroups: [],
	}
}

describe('EditSchemaProperty field access', () => {
	const { setPropertyAuthorization, loadAccessGroups } = EditSchemaProperty.methods

	it('keeps the editor block on the property', () => {
		const ctx = context({ type: 'string' })
		const block = { read: [{ group: 'hr' }], update: [{ group: 'payroll' }] }
		setPropertyAuthorization.call(ctx, block)
		expect(ctx.properties.authorization).toEqual(block)
	})

	it('drops the key when the editor names nothing', () => {
		const ctx = context({
			type: 'string',
			authorization: { read: [{ group: 'hr' }] },
		})
		setPropertyAuthorization.call(ctx, null)
		expect('authorization' in ctx.properties).toBe(false)
	})

	it('offers the Nextcloud groups', async () => {
		fetchGroupIds.mockResolvedValue(['hr', 'payroll'])
		const ctx = context()
		await loadAccessGroups.call(ctx)
		expect(ctx.accessGroups).toEqual([
			{ id: 'hr', displayname: 'hr' },
			{ id: 'payroll', displayname: 'payroll' },
		])
	})

	it('offers no groups when they cannot be read', async () => {
		fetchGroupIds.mockRejectedValue(new Error('offline'))
		const ctx = context()
		await loadAccessGroups.call(ctx)
		expect(ctx.accessGroups).toEqual([])
	})

	it('starts with no groups', () => {
		expect(EditSchemaProperty.data.call({}).accessGroups).toEqual([])
	})
})
