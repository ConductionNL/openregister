import SourcesIndex from './SourcesIndex.vue'
import { sourceStore } from '../../store/store.js'

/**
 * The source list's mount-time soft refresh: fired with the soft flag, never
 * awaited, so the page renders the cached list while the refresh is in flight.
 *
 * @spec exclude Client-side list page lifecycle behaviour.
 */

jest.mock('@conduction/nextcloud-vue', () => ({ __esModule: true, CnIndexPage: {} }))
jest.mock('@nextcloud/vue', () => ({ __esModule: true, NcAppContent: {} }))
jest.mock('@nextcloud/l10n', () => ({
	__esModule: true,
	translate: (app, text) => `t:${text}`,
}))
jest.mock('vue-material-design-icons/DatabaseArrowRightOutline.vue', () => ({
	__esModule: true,
	default: {},
}))
jest.mock('../../components/shared/ActionMenu.vue', () => ({
	__esModule: true,
	default: {},
}))
jest.mock('../IndexRowDescription.vue', () => ({ __esModule: true, default: {} }))
jest.mock('../../services/listDateTime.js', () => ({
	__esModule: true,
	listDateTime: () => '',
}))
jest.mock('../../services/menuActions.js', () => ({
	__esModule: true,
	deleteAction: () => ({}),
	editAction: () => ({}),
	viewAction: () => ({}),
}))
jest.mock('../../store/store.js', () => ({
	__esModule: true,
	navigationStore: { setModal: jest.fn(), setDialog: jest.fn() },
	sourceStore: {
		sourceList: [{ id: 1, title: 'cached' }],
		refreshSourceList: jest.fn(),
	},
}))

describe('SourcesIndex mount refresh', () => {
	beforeEach(() => {
		sourceStore.refreshSourceList.mockReset()
	})

	it('asks the store for a soft refresh exactly once', () => {
		sourceStore.refreshSourceList.mockReturnValue(new Promise(() => {}))
		SourcesIndex.mounted.call({})
		expect(sourceStore.refreshSourceList).toHaveBeenCalledTimes(1)
		expect(sourceStore.refreshSourceList).toHaveBeenCalledWith(null, true)
	})

	it('does not wait for a refresh that has not resolved and keeps the cached list', () => {
		sourceStore.refreshSourceList.mockReturnValue(new Promise(() => {}))
		const result = SourcesIndex.mounted.call({})
		expect(result).toBeUndefined()
		expect(sourceStore.sourceList).toEqual([{ id: 1, title: 'cached' }])
	})
})
