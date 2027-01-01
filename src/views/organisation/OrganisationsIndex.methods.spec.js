import { getCurrentUser } from '@nextcloud/auth'
import OrganisationsIndex from './OrganisationsIndex.vue'
import { loadActiveOrganisation } from '../../services/AppInitializationService.js'
import { navigationStore, organisationStore } from '../../store/store.js'

/**
 * The organisations index's paging, row state, ownership rules, menu and the
 * modals and links it opens.
 *
 * @spec exclude Client-side behaviour of the organisations list page.
 */

jest.mock('@conduction/nextcloud-vue', () => ({ __esModule: true, CnIndexPage: {} }))
jest.mock('@nextcloud/auth', () => ({
	__esModule: true,
	getCurrentUser: jest.fn(() => null),
}))
jest.mock('@nextcloud/dialogs', () => ({
	__esModule: true,
	showError: jest.fn(),
	showSuccess: jest.fn(),
}))
jest.mock('@nextcloud/l10n', () => ({
	__esModule: true,
	translate: (app, text) => `t:${text}`,
	getCanonicalLocale: () => 'en-US',
}))
jest.mock('@nextcloud/vue', () => ({ __esModule: true }))
jest.mock('vue-material-design-icons/AccountMultiplePlus.vue', () => ({
	__esModule: true,
	default: { name: 'AccountMultiplePlus' },
}))
jest.mock('vue-material-design-icons/AccountPlus.vue', () => ({
	__esModule: true,
	default: {},
}))
jest.mock('vue-material-design-icons/Check.vue', () => ({
	__esModule: true,
	default: { name: 'Check' },
}))
jest.mock('vue-material-design-icons/OfficeBuilding.vue', () => ({
	__esModule: true,
	default: {},
}))
jest.mock('vue-material-design-icons/OpenInNew.vue', () => ({
	__esModule: true,
	default: { name: 'OpenInNew' },
}))
jest.mock('vue-material-design-icons/SwapHorizontal.vue', () => ({
	__esModule: true,
	default: {},
}))
jest.mock('../../components/shared/ActionMenu.vue', () => ({
	__esModule: true,
	default: {},
}))
jest.mock('../../modals/organisation/SwitchOrganisationModal.vue', () => ({
	__esModule: true,
	default: {},
}))
jest.mock('../IndexRowDescription.vue', () => ({ __esModule: true, default: {} }))
jest.mock('../../services/AppInitializationService.js', () => ({
	__esModule: true,
	reloadAppData: jest.fn(),
	loadActiveOrganisation: jest.fn(() => Promise.resolve()),
}))
jest.mock('../../services/menuActions.js', () => ({
	__esModule: true,
	deleteAction: (run, options) => ({ label: 'Delete', run, ...options }),
	editAction: (run, options) => ({ label: 'Edit', run, ...options }),
	viewAction: (run) => ({ label: 'View', run }),
}))
jest.mock('../../store/store.js', () => ({
	__esModule: true,
	navigationStore: { setModal: jest.fn(), setTransferData: jest.fn() },
	organisationStore: {
		pagination: {},
		userStats: { total: 0, list: [], active: null },
		setOrganisationItem: jest.fn(),
		setPagination: jest.fn(),
		refreshOrganisationList: jest.fn(() => Promise.resolve()),
		loadNextcloudGroups: jest.fn(() => Promise.resolve()),
	},
}))

/**
 * A bare page state carrying the page's methods and computed getters.
 *
 * @param {object} data The page data
 * @return {object} The page
 */
function page(data = {}) {
	const state = { ...data }
	for (const [name, fn] of Object.entries(OrganisationsIndex.methods)) {
		state[name] = fn.bind(state)
	}
	for (const [name, getter] of Object.entries(OrganisationsIndex.computed)) {
		Object.defineProperty(state, name, {
			get: getter.bind(state),
			configurable: true,
		})
	}
	return state
}

const ORGS = Array.from({ length: 5 }, (_, i) => ({
	uuid: `u${i}`,
	name: `Org ${i}`,
}))

beforeEach(() => {
	jest.clearAllMocks()
	organisationStore.pagination = {}
	organisationStore.userStats = { total: 0, list: [], active: null }
	window.OC = { getCurrentUser: () => ({ uid: 'alice' }) }
})

afterEach(() => {
	delete window.OC
})

describe('OrganisationsIndex paging', () => {
	it('derives the page count from the total and the page size', () => {
		organisationStore.pagination = { page: 2, limit: 2 }
		organisationStore.userStats = { total: 5, list: ORGS }
		expect(page().paginationData).toEqual({
			page: 2,
			pages: 3,
			total: 5,
			limit: 2,
		})
	})

	it('defaults to page 1 of 20 with no organisations', () => {
		expect(page().paginationData).toEqual({
			page: 1,
			pages: 0,
			total: 0,
			limit: 20,
		})
	})

	it("slices the current page out of the user's organisations", () => {
		organisationStore.pagination = { page: 3, limit: 2 }
		organisationStore.userStats = { total: 5, list: ORGS }
		expect(page().paginatedOrganisations).toEqual([ORGS[4]])
	})

	it('says none were found without organisations, and loading otherwise', () => {
		expect(page().emptyContentName).toBe('t:No organisations found')
		organisationStore.userStats.total = 2
		expect(page().emptyContentName).toBe('t:Loading organisations...')
	})

	it('shows the board columns: name (members below it), status and quota', () => {
		expect(page().tableColumns.map((column) => column.key)).toEqual([
			'name',
			'status',
			'quota',
		])
		expect(page().tableColumns[0].sortable).toBe(true)
	})

	it('keeps the page size when changing page, and returns to page 1 with a new size', () => {
		organisationStore.pagination = { limit: 50 }
		page().onPageChanged(4)
		expect(organisationStore.setPagination).toHaveBeenCalledWith(4, 50)
		page().onPageSizeChanged(10)
		expect(organisationStore.setPagination).toHaveBeenLastCalledWith(1, 10)
	})

	it('keeps the selected ids', () => {
		const state = page({ selectedOrganisations: [] })
		state.onSelect(['u1', 'u2'])
		expect(state.selectedOrganisations).toEqual(['u1', 'u2'])
	})
})

describe('OrganisationsIndex rows and rights', () => {
	it("marks the active organisation's row", () => {
		organisationStore.userStats.active = { uuid: 'u1' }
		const state = page()
		expect(state.getRowClass({ uuid: 'u1' })).toBe('viewTableRow--active')
		expect(state.getRowClass({ uuid: 'u2' })).toBe('')
	})

	it('has no active row without an active organisation', () => {
		expect(page().isActiveOrganisation({ uuid: 'u1' })).toBeFalsy()
	})

	it('names the current Nextcloud user, or unknown without one', () => {
		expect(page().getCurrentUser()).toBe('alice')
		delete window.OC
		expect(page().getCurrentUser()).toBe('unknown')
	})

	it.each([
		[{ owner: 'alice' }, true],
		[{ owner: 'system' }, false],
		[{ owner: 'bob' }, false],
	])('lets the user edit %j: %s', (organisation, allowed) => {
		expect(page().canEditOrganisation(organisation)).toBe(allowed)
	})

	it('lets a Nextcloud administrator edit an organisation someone else owns', () => {
		getCurrentUser.mockReturnValueOnce({ uid: 'admin', isAdmin: true })
		expect(page().canEditOrganisation({ owner: 'bob' })).toBe(true)
	})

	it.each([
		[{ owner: 'alice' }, true],
		[{ owner: 'alice', isDefault: true }, false],
		[{ owner: 'bob' }, false],
	])('lets the user delete %j: %s', (organisation, allowed) => {
		expect(page().canDeleteOrganisation(organisation)).toBe(allowed)
	})

	it.each([
		[2, { owner: 'bob' }, true],
		[1, { owner: 'bob' }, false],
		[2, { owner: 'bob', isDefault: true }, false],
		[2, { owner: 'alice' }, false],
	])(
		'with %i organisations lets the user leave %j: %s',
		(total, organisation, allowed) => {
			organisationStore.userStats.total = total
			expect(page().canLeaveOrganisation(organisation)).toBe(allowed)
		},
	)
})

describe('OrganisationsIndex menu and modals', () => {
	it('builds activate, edit, go-to, add-user and delete in order, hiding what does not apply', () => {
		organisationStore.userStats.active = { uuid: 'u1' }
		const actions = page().organisationActions({ uuid: 'u1', owner: 'bob' })
		expect(
			actions.map((action) => [action.label, Boolean(action.hidden)]),
		).toEqual([
			['t:Set as active', true],
			['Edit', true],
			['t:Go to organisation', true],
			['t:Add user', false],
			['Delete', true],
		])
	})

	it('shows activate, edit, go-to and delete for an owned, inactive organisation with a website', () => {
		const actions = page().organisationActions({
			uuid: 'u2',
			owner: 'alice',
			website: 'x.nl',
		})
		expect(actions.every((action) => !action.hidden)).toBe(true)
		expect(actions[0].icon).toEqual({ name: 'Check' })
		expect(actions[2].icon).toEqual({ name: 'OpenInNew' })
		expect(actions[3].icon).toEqual({ name: 'AccountMultiplePlus' })
	})

	it('opens the edit modal for a new and for an existing organisation', () => {
		page().createOrganisation()
		expect(organisationStore.setOrganisationItem).toHaveBeenCalledWith(null)
		expect(navigationStore.setModal).toHaveBeenCalledWith('editOrganisation')
		const actions = page().organisationActions({ uuid: 'u2', owner: 'alice' })
		actions[1].run()
		expect(organisationStore.setOrganisationItem).toHaveBeenLastCalledWith({
			uuid: 'u2',
			owner: 'alice',
		})
		expect(navigationStore.setModal).toHaveBeenLastCalledWith('editOrganisation')
	})

	it('opens the delete modal with the organisation', () => {
		page().organisationActions({ uuid: 'u2', owner: 'alice' })[4].run()
		expect(organisationStore.setOrganisationItem).toHaveBeenCalledWith({
			uuid: 'u2',
			owner: 'alice',
		})
		expect(navigationStore.setModal).toHaveBeenCalledWith('deleteOrganisation')
	})

	it('opens the join modal with the organisation uuid', () => {
		page().organisationActions({ uuid: 'u3' })[3].run()
		expect(navigationStore.setTransferData).toHaveBeenCalledWith({
			organisationUuid: 'u3',
		})
		expect(navigationStore.setModal).toHaveBeenCalledWith('joinOrganisation')
	})

	it('opens the manage roles modal with the organisation', () => {
		page().openManageRolesModal({ uuid: 'u3' })
		expect(organisationStore.setOrganisationItem).toHaveBeenCalledWith({
			uuid: 'u3',
		})
		expect(navigationStore.setModal).toHaveBeenCalledWith(
			'manageOrganisationRoles',
		)
	})

	it.each([
		['x.nl', 'https://x.nl'],
		['http://x.nl', 'http://x.nl'],
		['https://x.nl/a', 'https://x.nl/a'],
	])('opens the website %s as %s in a new tab', (website, url) => {
		const open = jest.spyOn(window, 'open').mockImplementation(() => null)
		page().goToOrganisation({ website })
		expect(open).toHaveBeenCalledWith(url, '_blank')
		open.mockRestore()
	})

	it('opens nothing for an organisation without a website', () => {
		const open = jest.spyOn(window, 'open').mockImplementation(() => null)
		page().goToOrganisation({})
		expect(open).not.toHaveBeenCalled()
		open.mockRestore()
	})

	it('offers no view action that opens an external publication page', () => {
		const actions = page().organisationActions({
			id: 9,
			uuid: 'u9',
			owner: 'alice',
		})
		expect(actions.map((action) => action.label)).not.toContain('View')
		const open = jest.spyOn(window, 'open').mockImplementation(() => null)
		actions
			.filter((action) => action.label !== 'Delete')
			.forEach((action) => action.run?.())
		expect(open).not.toHaveBeenCalled()
		open.mockRestore()
	})
})

describe('OrganisationsIndex refresh', () => {
	it('flags refreshing while the list reloads', async () => {
		const state = page({ isRefreshing: false })
		let during
		organisationStore.refreshOrganisationList.mockImplementation(() => {
			during = state.isRefreshing
			return Promise.resolve()
		})
		await state.handleRefresh()
		expect(during).toBe(true)
		expect(state.isRefreshing).toBe(false)
	})

	it('clears the flag when the reload fails', async () => {
		const state = page({ isRefreshing: false })
		organisationStore.refreshOrganisationList.mockImplementation(() =>
			Promise.reject(new Error('down')),
		)
		await expect(state.handleRefresh()).rejects.toThrow('down')
		expect(state.isRefreshing).toBe(false)
	})
})

describe('OrganisationsIndex mount', () => {
	it('reads the groups and the organisations together, sharing a list read in flight, and takes the active organisation from the list', async () => {
		let groupsAnswer
		organisationStore.loadNextcloudGroups.mockImplementationOnce(
			() =>
				new Promise((resolve) => {
					groupsAnswer = resolve
				}),
		)
		const listed = { data: { results: [], active: { uuid: 'a' } } }
		organisationStore.refreshOrganisationList.mockImplementationOnce(() =>
			Promise.resolve(listed),
		)
		const mounting = OrganisationsIndex.mounted.call(page())
		expect(organisationStore.refreshOrganisationList).toHaveBeenCalledWith({
			shareInFlight: true,
		})
		groupsAnswer()
		await mounting
		expect(loadActiveOrganisation).toHaveBeenCalledWith(listed.data)
	})

	it('logs a failed load', async () => {
		const logged = jest.spyOn(console, 'error').mockImplementation(() => {})
		organisationStore.refreshOrganisationList.mockImplementationOnce(() =>
			Promise.reject(new Error('down')),
		)
		await OrganisationsIndex.mounted.call(page())
		expect(logged).toHaveBeenCalledWith(
			'Error loading organisation data:',
			expect.any(Error),
		)
		expect(loadActiveOrganisation).not.toHaveBeenCalled()
		logged.mockRestore()
	})
})

describe('OrganisationsIndex quota column and usage panel', () => {
	const GB = 1024 * 1024 * 1024
	const oostwold = {
		uuid: 'o-1',
		name: 'Oostwold',
		owner: 'admin',
		quota: { objects: 20000, storage: 10 * GB, users: 0 },
		usage: { objects: null, storage: null, users: 41 },
	}
	const plain = {
		uuid: 'p-1',
		name: 'Proeftuin',
		quota: { users: 10 },
		usage: { users: 3 },
	}

	beforeEach(() => {
		organisationStore.userStats.list = [oostwold, plain]
	})

	afterEach(() => {
		organisationStore.userStats.list = []
		delete global.fetch
	})

	it('shows a dash until a record or storage quota is measured, then the highest share', () => {
		const state = page({ measuredUsage: {}, selectedOrganisations: [] })
		expect(state.quotaLabel(oostwold)).toBe('-')
		expect(state.quotaLabel(plain)).toBe('30%')
		state.measuredUsage = { 'o-1': { objects: 18440, storage: 9.1 * GB } }
		expect(state.quotaLabel(oostwold)).toBe('92%')
		expect(state.isQuotaHigh(oostwold)).toBe(true)
		expect(state.isQuotaHigh(plain)).toBe(false)
	})

	it('measures only rows with a record or storage quota, once', async () => {
		global.fetch = jest.fn().mockResolvedValue({
			ok: true,
			json: async () => ({
				organisation: { usage: { objects: 5, storage: 1 } },
			}),
		})
		const state = page({ measuredUsage: {}, selectedOrganisations: [] })
		await state.loadMeasuredUsage([oostwold, plain])
		await state.loadMeasuredUsage([oostwold])
		expect(global.fetch).toHaveBeenCalledTimes(1)
		expect(state.measuredUsage['o-1']).toEqual({ objects: 5, storage: 1 })
	})

	it('shows the usage panel for exactly one selected organisation', () => {
		const state = page({
			measuredUsage: { 'o-1': { objects: 18440 } },
			selectedOrganisations: ['o-1'],
		})
		expect(state.usageOrganisation.name).toBe('Oostwold')
		expect(state.usageRows).toEqual([
			{ kind: 'objects', label: 't:Records', text: 't:{used} of {limit}' },
			{ kind: 'storage', label: 't:Storage', text: 't:Not measured' },
		])
		state.selectedOrganisations = ['o-1', 'p-1']
		expect(state.usageOrganisation).toBeNull()
	})
})

describe('OrganisationsIndex lifecycle status column', () => {
	it('names the lifecycle status, active when unset, and keeps an unknown one as is', () => {
		const state = page({ measuredUsage: {}, selectedOrganisations: [] })
		expect(state.lifecycleLabel({})).toBe('t:Active')
		expect(state.lifecycleLabel({ status: 'suspended' })).toBe('t:Suspended')
		expect(state.lifecycleLabel({ status: 'deprovisioning' })).toBe(
			't:Being removed',
		)
		expect(state.lifecycleLabel({ status: 'retained' })).toBe('t:Retained')
		expect(state.lifecycleLabel({ status: 'odd' })).toBe('odd')
		expect(state.lifecycleOf({ status: 'archived' })).toBe('archived')
	})
})
