import { getCurrentUser } from '@nextcloud/auth'
/**
 * ObjectDetails — the lock notice reads the lock where the object API answers
 * it (`@self.locked`), and Unlock releases it through the object's own route.
 *
 * @spec openspec/changes/archive/2026-11-30-capability-rows-closing-round/tasks.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import axios from '@nextcloud/axios'
import ObjectDetails from './ObjectDetails.vue'
import { objectStore } from '../../store/store.js'
import { breaksLock } from './lockBreak.js'

jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
jest.mock('@nextcloud/router', () => ({
	generateUrl: (path) => `/index.php${path}`,
}))
jest.mock('@nextcloud/vue', () => mockLibrary())
jest.mock(
	'@conduction/nextcloud-vue/dist/esm/components/CnObjectSidebar/CnTasksTab.vue.js',
	() => mockModule('CnTasksTab'),
)
jest.mock('@conduction/nextcloud-vue', () =>
	mockLibrary({ useIntegrationRegistry: () => ({ integrations: { value: [] } }) }),
)
jest.mock('@nextcloud/auth', () => ({ getCurrentUser: jest.fn(() => null) }))
jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), post: jest.fn() },
}))
jest.mock('@nextcloud/dialogs', () => ({ __esModule: true, showError: jest.fn() }))
jest.mock('../../components/tabs/AppTab.vue', () => mockModule('AppTab'))
jest.mock('../../components/tabs/AppTabs.vue', () => mockModule('AppTabs'))
jest.mock('../../components/access-links/ObjectAccessLinks.vue', () =>
	mockModule('ObjectAccessLinks'),
)
jest.mock('../../components/object-relations/ContactsTab.vue', () =>
	mockModule('ContactsTab'),
)
jest.mock('../../components/object-relations/DeckTab.vue', () =>
	mockModule('DeckTab'),
)
jest.mock('../../components/object-relations/EmailsTab.vue', () =>
	mockModule('EmailsTab'),
)
jest.mock('../../components/object-relations/EventsTab.vue', () =>
	mockModule('EventsTab'),
)
jest.mock('../../components/object-relations/ReferencedByTab.vue', () =>
	mockModule('ReferencedByTab'),
)
jest.mock('../../components/object-relations/RelationsTab.vue', () =>
	mockModule('RelationsTab'),
)
jest.mock('../../store/store.js', () => ({
	navigationStore: {},
	objectStore: { setObjectItem: jest.fn() },
}))

/**
 * Library stand-ins: every named export is a component that draws nothing.
 *
 * @param {object} extra Named exports that are not components
 * @return {object} The module
 */
function mockLibrary(extra = {}) {
	return new Proxy(
		{ __esModule: true, ...extra },
		{
			get: (target, key) =>
				key in target || typeof key !== 'string'
					? target[key]
					: { name: key, render: () => null },
			has: () => true,
		},
	)
}

/**
 * A stand-in component module.
 *
 * @param {string} name The component
 * @return {object} The module
 */
function mockModule(name) {
	return { __esModule: true, default: { name, render: () => null } }
}

const lockOf = () => ObjectDetails.computed.lockInfo.call({})
const LOCK = {
	user: 'e2e-other',
	process: 'review',
	expiration: '2026-11-25T20:00:00+00:00',
}

describe('ObjectDetails lock', () => {
	beforeEach(() => {
		jest.clearAllMocks()
	})

	it("reads the lock from the record's @self block, where the object API answers it", () => {
		objectStore.objectItem = {
			title: 'x',
			'@self': { id: 'u1', register: 4, schema: 7, locked: LOCK },
		}
		expect(lockOf()).toEqual(LOCK)
	})

	it('still reads a lock handed in on a flattened item', () => {
		objectStore.objectItem = { id: 'u1', locked: LOCK }
		expect(lockOf()).toEqual(LOCK)
	})

	it('is null for an unlocked record, and for no record', () => {
		objectStore.objectItem = { '@self': { id: 'u1', locked: null } }
		expect(lockOf()).toBeNull()
		objectStore.objectItem = { '@self': { id: 'u1', locked: [] } }
		expect(lockOf()).toBeNull()
		objectStore.objectItem = null
		expect(lockOf()).toBeNull()
	})

	it("leaves out the until part for a lock taken without a duration, never 'Invalid Date'", () => {
		const notice = (lock) =>
			ObjectDetails.computed.lockNotice.call({ lockInfo: lock })
		expect(notice({ user: 'e2e-other' })).toBe('This object is locked by {user}')
		expect(
			notice({ user: 'e2e-other', process: 'review', expiration: null }),
		).toBe('This object is locked by {user} for process {process}')
		expect(notice({ user: 'e2e-other', expiration: 'not a date' })).toBe(
			'This object is locked by {user}',
		)
		expect(notice(LOCK)).toBe(
			'This object is locked by {user} for process {process} until {date}',
		)
		expect(notice({ user: 'e2e-other', expiration: LOCK.expiration })).toBe(
			'This object is locked by {user} until {date}',
		)
		expect(notice(null)).toBe('')
	})

	it("unlocks through the record's own route and shows it released", async () => {
		objectStore.objectItem = {
			title: 'x',
			'@self': { id: 'u1', register: 4, schema: 7, locked: LOCK },
		}
		axios.post.mockResolvedValue({ data: {} })

		await ObjectDetails.methods.unlockRecord.call({
			relationContext: { register: 4, schema: 7, id: 'u1' },
		})

		expect(axios.post).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/v1/objects/4/7/u1/unlock',
		)
		expect(objectStore.setObjectItem).toHaveBeenCalledWith({
			title: 'x',
			locked: null,
			'@self': { id: 'u1', register: 4, schema: 7, locked: null },
		})
	})

	it("breaks another holder's lock when an administrator unlocks it, so the break is audited", async () => {
		objectStore.objectItem = {
			title: 'x',
			'@self': { id: 'u1', register: 4, schema: 7, locked: LOCK },
		}
		getCurrentUser.mockReturnValue({ uid: 'admin', isAdmin: true })
		axios.post.mockResolvedValue({ data: {} })

		await ObjectDetails.methods.unlockRecord.call({
			relationContext: { register: 4, schema: 7, id: 'u1' },
			lockInfo: LOCK,
		})

		expect(axios.post).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/v1/objects/4/7/u1/lock/break',
		)
		getCurrentUser.mockReturnValue(null)
	})

	it("keeps the plain unlock for an administrator's own lock", async () => {
		getCurrentUser.mockReturnValue({ uid: 'e2e-other', isAdmin: true })
		axios.post.mockResolvedValue({ data: {} })
		objectStore.objectItem = { title: 'x', '@self': { id: 'u1', locked: LOCK } }

		await ObjectDetails.methods.unlockRecord.call({
			relationContext: { register: 4, schema: 7, id: 'u1' },
			lockInfo: LOCK,
		})

		expect(axios.post).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/v1/objects/4/7/u1/unlock',
		)
		getCurrentUser.mockReturnValue(null)
	})

	it('does nothing without a record to unlock', async () => {
		await ObjectDetails.methods.unlockRecord.call({ relationContext: null })
		expect(axios.post).not.toHaveBeenCalled()
	})
})

describe('breaksLock', () => {
	const admin = { uid: 'admin', isAdmin: true }

	it("breaks a flow run's lock and another user's lock for an administrator", () => {
		expect(
			breaksLock({ kind: 'run', runUuid: 'r1', user: 'admin' }, admin),
		).toBe(true)
		expect(breaksLock({ user: 'alice' }, admin)).toBe(true)
	})

	it("never breaks for a non-administrator, for one's own lock, or without a lock", () => {
		expect(breaksLock({ user: 'alice' }, { uid: 'bob', isAdmin: false })).toBe(
			false,
		)
		expect(breaksLock({ kind: 'run', runUuid: 'r1' }, { uid: 'bob' })).toBe(
			false,
		)
		expect(breaksLock({ user: 'admin' }, admin)).toBe(false)
		expect(breaksLock(null, admin)).toBe(false)
		expect(breaksLock({ user: 'alice' }, null)).toBe(false)
	})
})
