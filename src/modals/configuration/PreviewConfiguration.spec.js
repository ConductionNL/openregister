/*!
 * The configuration preview modal: it loads the preview of the selected
 * configuration, shows each row's action and changed fields, picks every
 * create and update row, and imports the picked keys.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-configuration-preview-names-what-an-import-would-change
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import axios from '@nextcloud/axios'
import { mount } from '@vue/test-utils'
import { h } from 'vue'
import PreviewConfiguration from './PreviewConfiguration.vue'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), post: jest.fn() },
}))
jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
jest.mock('@nextcloud/vue', () => ({
	NcCheckboxRadioSwitch: { name: 'NcCheckboxRadioSwitch', render: () => null },
	NcLoadingIcon: { name: 'NcLoadingIcon', render: () => null },
	NcNoteCard: { name: 'NcNoteCard', render: () => null },
}))
jest.mock('@conduction/nextcloud-vue', () => ({
	CnDialog: { name: 'CnDialog', render: () => null },
}))
jest.mock('vue-material-design-icons/Download.vue', () => ({
	__esModule: true,
	default: { name: 'Download', render: () => null },
}))
jest.mock('@nextcloud/router', () => ({
	generateUrl: (path) => `/index.php${path}`,
}))
jest.mock('../../store/store.js', () => ({
	configurationStore: {
		configurationItem: null,
		refreshConfigurationList: jest.fn(() => Promise.resolve()),
	},
	navigationStore: { modal: null, setModal: jest.fn() },
}))

const { configurationStore, navigationStore } = jest.requireMock(
	'../../store/store.js',
)

function passthrough(name, tag) {
	return {
		name,
		props: [
			'name',
			'type',
			'modelValue',
			'busy',
			'disabled',
			'label',
			'size',
			'noClose',
			'variant',
		],
		emits: ['click', 'update:modelValue'],
		render() {
			return h(tag, { onClick: () => this.$emit('click') }, [
				this.$slots.default?.(),
				this.$slots.actions?.(),
			])
		},
	}
}

const PREVIEW = {
	registers: [
		{
			type: 'register',
			action: 'create',
			slug: 'zaken',
			title: 'Zaken',
			changes: [],
		},
	],
	schemas: [
		{
			type: 'schema',
			action: 'skip',
			slug: 'zaaktype',
			title: 'Zaaktype',
			reason: 'Remote version (1.0.0) is not newer than current version (1.0.0)',
			changes: [],
		},
	],
	objects: [
		{
			type: 'object',
			action: 'update',
			register: 'zaken',
			schema: 'zaaktype',
			slug: 'bouw',
			title: 'Bouwen',
			changes: [{ field: 'title', current: 'Bouw', proposed: 'Bouwen' }],
		},
	],
	metadata: { localVersion: '1.0.0', remoteVersion: '1.1.0' },
}

const settle = () => new Promise((resolve) => setTimeout(resolve, 0))

/**
 * @return {object} The mounted modal
 */
function modal() {
	return mount(PreviewConfiguration, {
		global: {
			stubs: {
				CnDialog: passthrough('CnDialog', 'x-dialog'),
				NcNoteCard: passthrough('NcNoteCard', 'x-note'),
				NcLoadingIcon: true,
				NcCheckboxRadioSwitch: passthrough(
					'NcCheckboxRadioSwitch',
					'x-switch',
				),
				BusyButton: passthrough('BusyButton', 'button'),
				CloseCancelButton: passthrough('CloseCancelButton', 'button'),
				Download: true,
			},
		},
	})
}

beforeEach(() => {
	jest.clearAllMocks()
	navigationStore.modal = 'previewConfiguration'
	configurationStore.configurationItem = { id: 7, title: 'Zaken config' }
	axios.get.mockResolvedValue({ data: PREVIEW })
	axios.post.mockResolvedValue({ data: { success: true } })
})

describe('PreviewConfiguration', () => {
	it("loads the preview and shows a newer object's diff", async () => {
		const wrapper = modal()
		await settle()
		expect(axios.get).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/configurations/7/preview',
		)
		const change = wrapper.find('[data-testid="preview-change"]')
		expect(change.text()).toContain('title')
		expect(change.text()).toContain('Bouw')
		expect(change.text()).toContain('Bouwen')
		expect(wrapper.find('[data-testid="preview-row-skip"]').text()).toContain(
			'not newer',
		)
		expect(wrapper.text()).toContain('1.1.0')
	})

	it('imports the create and update rows by their keys, then refreshes and closes', async () => {
		const wrapper = modal()
		await settle()
		await wrapper
			.find('[data-testid="preview-configuration-import"]')
			.trigger('click')
		await settle()
		expect(axios.post).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/configurations/7/import',
			{
				selection: {
					registers: ['zaken'],
					schemas: [],
					objects: ['zaken:zaaktype:bouw'],
				},
			},
		)
		expect(configurationStore.refreshConfigurationList).toHaveBeenCalled()
		expect(navigationStore.setModal).toHaveBeenCalledWith(false)
	})

	it('leaves an unpicked row out of the import', async () => {
		const wrapper = modal()
		await settle()
		wrapper.vm.setPicked({ kind: 'registers', key: 'zaken' }, false)
		await wrapper
			.find('[data-testid="preview-configuration-import"]')
			.trigger('click')
		await settle()
		expect(axios.post.mock.calls[0][1].selection.registers).toEqual([])
	})

	it('shows the server error when the preview cannot load', async () => {
		axios.get.mockRejectedValue({
			response: { data: { error: 'Remote unreachable' } },
		})
		const wrapper = modal()
		await settle()
		expect(
			wrapper.find('[data-testid="preview-configuration-error"]').text(),
		).toBe('Remote unreachable')
	})

	it('shows the import failure, keeps the modal open and lowers the busy flag', async () => {
		axios.post.mockRejectedValue({
			response: { data: { error: 'Import refused' } },
		})
		const wrapper = modal()
		await settle()
		await wrapper
			.find('[data-testid="preview-configuration-import"]')
			.trigger('click')
		await settle()
		expect(
			wrapper.find('[data-testid="preview-configuration-error"]').text(),
		).toBe('Import refused')
		expect(wrapper.vm.importing).toBe(false)
		expect(navigationStore.setModal).not.toHaveBeenCalled()
		expect(configurationStore.refreshConfigurationList).not.toHaveBeenCalled()
	})

	it('asks for nothing without a selected configuration', async () => {
		configurationStore.configurationItem = null
		const wrapper = modal()
		await settle()
		expect(axios.get).not.toHaveBeenCalled()
		expect(wrapper.vm.error).toBe('Error')
		expect(wrapper.vm.loading).toBe(false)
		await wrapper.vm.importSelection()
		expect(axios.post).not.toHaveBeenCalled()
	})

	it('picks a row again after it was unpicked, once', async () => {
		const wrapper = modal()
		await settle()
		wrapper.vm.setPicked({ kind: 'registers', key: 'zaken' }, false)
		wrapper.vm.setPicked({ kind: 'registers', key: 'zaken' }, true)
		wrapper.vm.setPicked({ kind: 'registers', key: 'zaken' }, true)
		expect(wrapper.vm.isPicked('registers', 'zaken')).toBe(true)
		expect(wrapper.vm.picked.registers).toEqual(['zaken'])
	})

	it('renders nothing while another modal is open', () => {
		navigationStore.modal = 'viewConfiguration'
		expect(modal().find('[data-testid="preview-configuration"]').exists()).toBe(
			false,
		)
	})
})
