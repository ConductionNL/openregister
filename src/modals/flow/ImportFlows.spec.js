/*!
 * The import-flows dialog: it previews a chosen file, shows per flow what the
 * import does and which version it leaves, and imports only after the preview.
 *
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-administrator-imports-flows-after-a-preview
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { mount } from '@vue/test-utils'
import ImportFlows from './ImportFlows.vue'

jest.mock('@conduction/nextcloud-vue', () => ({
	CnDialog: {
		name: 'CnDialog',
		props: ['name', 'size'],
		emits: ['closing'],
		render() {
			const { h } = require('vue')
			return h('x-dialog', [this.$slots.default?.(), this.$slots.actions?.()])
		},
	},
}))
jest.mock('@nextcloud/vue', () => {
	const { h } = require('vue')
	const stub = (name, tag) => ({
		name,
		props: ['disabled', 'variant', 'type', 'size'],
		emits: ['click'],
		render() {
			return h(
				tag,
				{ disabled: this.disabled, onClick: () => this.$emit('click') },
				[this.$slots.icon?.(), this.$slots.default?.()],
			)
		},
	})
	return {
		NcButton: stub('NcButton', 'button'),
		NcLoadingIcon: stub('NcLoadingIcon', 'x-loading'),
		NcNoteCard: stub('NcNoteCard', 'x-note'),
	}
})
jest.mock('vue-material-design-icons/Upload.vue', () => ({
	name: 'Upload',
	render: () => null,
}))
jest.mock('../../components/shared/CloseCancelButton.vue', () => ({
	name: 'CloseCancelButton',
	props: ['label'],
	emits: ['click'],
	render() {
		const { h } = require('vue')
		return h(
			'button',
			{ class: 'cancel', onClick: () => this.$emit('click') },
			this.label,
		)
	},
}))
jest.mock('../../store/store.js', () => ({
	navigationStore: { modal: 'importFlows', setModal: jest.fn() },
}))
jest.mock('../../services/flowTransfer.js', () => {
	const actual = jest.requireActual('../../services/flowTransfer.js')
	return {
		...actual,
		previewFlowImport: jest.fn(),
		importFlows: jest.fn(),
	}
})
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, s, vars = {}) =>
		s.replace(/\{(\w+)\}/g, (m, k) => (k in vars ? vars[k] : m)),
}))

const { navigationStore } = jest.requireMock('../../store/store.js')
const service = jest.requireMock('../../services/flowTransfer.js')

const DOCUMENT = {
	type: 'openregister.flows',
	flows: [{ name: 'Sync issues' }, { name: 'Helper' }, { name: 'Same' }],
}

const PREVIEW = {
	flows: [
		{
			index: 0,
			name: 'Sync issues',
			app: 'integriq',
			slug: 'sync-issues',
			action: 'update',
			changes: ['graph'],
			draft: 'new',
			draftVersion: 5,
			needsPublish: true,
		},
		{
			index: 1,
			name: 'Helper',
			app: 'integriq',
			slug: 'helper',
			action: 'create',
			changes: [],
			draft: 'new',
			draftVersion: 1,
			needsPublish: true,
		},
		{
			index: 2,
			name: 'Same',
			app: 'integriq',
			slug: 'same',
			action: 'unchanged',
			changes: [],
			draft: null,
			draftVersion: null,
			needsPublish: false,
		},
	],
	summary: { create: 1, update: 1, unchanged: 1, failed: 0, needsPublish: 2 },
}

/**
 * Let pending promise callbacks run.
 *
 * @return {Promise<void>}
 */
function settle() {
	return new Promise((resolve) => setTimeout(resolve, 0))
}

/**
 * Mount the dialog and choose a file with the given text.
 *
 * @param {string} text The file content.
 * @return {Promise<object>} The wrapper.
 */
async function withFile(text) {
	const wrapper = mount(ImportFlows)
	const file = { text: () => Promise.resolve(text) }
	await wrapper.vm.onFile({ target: { files: [file] } })
	await settle()
	return wrapper
}

beforeEach(() => {
	jest.clearAllMocks()
	service.previewFlowImport.mockResolvedValue(PREVIEW)
	service.importFlows.mockResolvedValue({
		...PREVIEW,
		summary: { ...PREVIEW.summary },
	})
})

describe('ImportFlows', () => {
	it('cannot import before a file is previewed', () => {
		const wrapper = mount(ImportFlows)

		expect(
			wrapper.find('[data-test="import"]').attributes('disabled'),
		).toBeDefined()
		expect(wrapper.find('[data-test="preview"]').exists()).toBe(false)
	})

	it('previews the chosen file without importing it', async () => {
		const wrapper = await withFile(JSON.stringify(DOCUMENT))

		expect(service.previewFlowImport).toHaveBeenCalledWith(DOCUMENT)
		expect(service.importFlows).not.toHaveBeenCalled()
		expect(wrapper.findAll('[data-test="preview"] tbody tr')).toHaveLength(3)
	})

	it('shows new, changed and unchanged flows with their version outcome', async () => {
		const wrapper = await withFile(JSON.stringify(DOCUMENT))
		const rows = wrapper
			.findAll('[data-test="preview"] tbody tr')
			.map((row) => row.text())

		expect(rows[0]).toContain('Changed')
		expect(rows[0]).toContain('New draft version 5')
		expect(rows[1]).toContain('New')
		expect(rows[1]).toContain('Created as a disabled draft')
		expect(rows[2]).toContain('Unchanged')
	})

	it('imports the previewed document and reports what waits for a publish', async () => {
		const wrapper = await withFile(JSON.stringify(DOCUMENT))

		await wrapper.find('[data-test="import"]').trigger('click')
		await settle()

		expect(service.importFlows).toHaveBeenCalledWith(DOCUMENT)
		expect(wrapper.text()).toContain('Publish the new draft versions')
		expect(wrapper.find('[data-test="import"]').exists()).toBe(false)
	})

	it('keeps import off when nothing would change', async () => {
		service.previewFlowImport.mockResolvedValue({
			flows: [PREVIEW.flows[2]],
			summary: {
				create: 0,
				update: 0,
				unchanged: 1,
				failed: 0,
				needsPublish: 0,
			},
		})
		const wrapper = await withFile(JSON.stringify(DOCUMENT))

		expect(
			wrapper.find('[data-test="import"]').attributes('disabled'),
		).toBeDefined()
	})

	it('says so when the file is not JSON, and asks the server nothing', async () => {
		const wrapper = await withFile('not json')

		expect(wrapper.text()).toContain('This file is not valid JSON.')
		expect(service.previewFlowImport).not.toHaveBeenCalled()
	})

	it('shows the server reason when the preview is refused', async () => {
		service.previewFlowImport.mockRejectedValue({
			response: { data: { error: 'The import is not a flow document.' } },
		})
		const wrapper = await withFile(JSON.stringify({ type: 'x' }))

		expect(wrapper.text()).toContain('The import is not a flow document.')
		expect(
			wrapper.find('[data-test="import"]').attributes('disabled'),
		).toBeDefined()
	})

	it('closes through the navigation store', async () => {
		const wrapper = mount(ImportFlows)

		await wrapper.find('button.cancel').trigger('click')

		expect(navigationStore.setModal).toHaveBeenCalledWith(false)
	})
})
