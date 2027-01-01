/*!
 * The row menu of the files list and its initial paging, filter and sort state.
 *
 * @spec exclude Client-side menu composition and list state.
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
import FilesIndex from './FilesIndex.vue'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), post: jest.fn() },
}))
jest.mock('@nextcloud/dialogs', () => ({
	showError: jest.fn(),
	showSuccess: jest.fn(),
}))
jest.mock('@nextcloud/l10n', () => ({
	__esModule: true,
	t: (app, text) => `t:${text}`,
	n: (app, one, many, count) => `t:${count === 1 ? one : many}`,
}))
jest.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))
jest.mock('@nextcloud/vue', () =>
	jest.requireActual('../../../tests/unit/support/ncGolden.js').ncLibrary(),
)
jest.mock('vue-material-design-icons/AlertCircleOutline.vue', () => ({
	__esModule: true,
	default: { name: 'AlertIcon', render: () => null },
}))
jest.mock('vue-material-design-icons/FileDocumentOutline.vue', () => ({
	__esModule: true,
	default: { render: () => null },
}))
jest.mock('vue-material-design-icons/LinkVariant.vue', () => ({
	__esModule: true,
	default: { name: 'LinkIcon', render: () => null },
}))
jest.mock('vue-material-design-icons/Refresh.vue', () => ({
	__esModule: true,
	default: { name: 'RefreshIcon', render: () => null },
}))
jest.mock('../../components/FilesSidebar.vue', () => ({
	__esModule: true,
	default: { render: () => null },
}))
jest.mock('../../components/shared/ActionMenu.vue', () => ({
	__esModule: true,
	default: { render: () => null },
}))
jest.mock('../../components/shared/FilterToggleHeader.vue', () => ({
	__esModule: true,
	default: { render: () => null },
}))
jest.mock('../../components/shared/ListActionsBar.vue', () => ({
	__esModule: true,
	default: { render: () => null },
}))
jest.mock('../../components/shared/OffsetPager.vue', () => ({
	__esModule: true,
	default: { render: () => null },
}))
jest.mock('../../services/menuActions.js', () => ({
	refreshAction: () => ({ label: 'Refresh' }),
}))
jest.mock('../../modals/file/FileAccessLinksModal.vue', () => ({
	__esModule: true,
	default: { render: () => null },
}))
jest.mock('../../services/displayDateTime.js', () => ({
	displayDateTime: (value) => (value ? `date:${value}` : '-'),
}))

async function mountIndex() {
	const wrapper = mount(FilesIndex, {
		global: { config: { warnHandler: () => {} }, stubs: { teleport: true } },
	})
	await flushPromises()
	return wrapper
}

describe('FilesIndex row menu and list state', () => {
	beforeEach(() => {
		axios.get.mockReset()
		axios.get.mockResolvedValue({ data: { results: [], total: 0 } })
	})

	it('starts on the first page of 50, unfiltered, newest extraction first', async () => {
		const vm = (await mountIndex()).vm
		expect({
			limit: vm.limit,
			offset: vm.offset,
			searchQuery: vm.searchQuery,
			statusFilter: vm.statusFilter,
			riskLevelFilter: vm.riskLevelFilter,
			sortField: vm.sortField,
			sortOrder: vm.sortOrder,
			sidebarOpen: vm.sidebarOpen,
			sharingFile: vm.sharingFile,
		}).toEqual({
			limit: 50,
			offset: 0,
			searchQuery: '',
			statusFilter: null,
			riskLevelFilter: null,
			sortField: 'extractedAt',
			sortOrder: 'DESC',
			sidebarOpen: false,
			sharingFile: null,
		})
	})

	it('offers retry, the error and sharing only where they apply', async () => {
		const vm = (await mountIndex()).vm
		const shape = (file) =>
			vm
				.fileActions(file)
				.map(
					(a) =>
						`${a.label} ${a.icon.name} ${a.hidden ? 'hidden' : 'shown'}`,
				)
		expect(shape({ id: 1, extractionStatus: 'completed' })).toEqual([
			't:Retry RefreshIcon hidden',
			't:View error AlertIcon hidden',
			't:Share by link LinkIcon hidden',
		])
		expect(
			shape({
				id: 2,
				extractionStatus: 'failed',
				extractionError: 'boom',
				objectUuid: 'u-1',
			}),
		).toEqual([
			't:Retry RefreshIcon shown',
			't:View error AlertIcon shown',
			't:Share by link LinkIcon shown',
		])
	})

	it('runs each entry against its file', async () => {
		const vm = (await mountIndex()).vm
		const file = {
			id: 7,
			extractionStatus: 'failed',
			extractionError: 'boom',
			objectUuid: 'u-7',
		}
		const retry = jest.spyOn(vm, 'retryExtraction').mockResolvedValue()
		const showError = jest.spyOn(vm, 'showError').mockImplementation(() => {})
		const [retryEntry, errorEntry, shareEntry] = vm.fileActions(file)
		retryEntry.run()
		errorEntry.run()
		shareEntry.run()
		expect(retry).toHaveBeenCalledWith(7)
		expect(showError).toHaveBeenCalledWith(file)
		expect(vm.sharingFile).toEqual(file)
	})
})
