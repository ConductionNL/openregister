/*!
 * The organisation list the page was rendered with: the first read of a page
 * load takes it instead of GET /api/organisations, every later read asks.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { loadState } from '@nextcloud/initial-state'
import { createPinia, setActivePinia } from 'pinia'
import {
	resetOrganisationListFromPage,
	takeOrganisationListFromPage,
	useOrganisationStore,
} from './organisation.js'

jest.mock('@nextcloud/initial-state', () => ({ loadState: jest.fn() }))

const BASE = '/index.php/apps/openregister/api/v1/organisations'

const FROM_PAGE = {
	total: 1,
	active: { uuid: 'page-org', name: 'From the page' },
	results: [{ uuid: 'page-org', name: 'From the page' }],
}

const FROM_API = {
	total: 2,
	active: { uuid: 'api-org', name: 'From the API' },
	results: [
		{ uuid: 'api-org', name: 'From the API' },
		{ uuid: 'b', name: 'B' },
	],
}

/**
 * Install a fetch mock answering the organisation list.
 *
 * @return {jest.Mock} The fetch mock.
 */
function mockListFetch() {
	const fn = jest.fn(async () => ({
		ok: true,
		status: 200,
		json: async () => FROM_API,
	}))
	global.fetch = fn
	return fn
}

/**
 * Let loadState answer `organisations` with the given value.
 *
 * @param {*} value What the page carries, or null for nothing.
 * @return {void}
 */
function pageCarries(value) {
	loadState.mockImplementation((app, key, fallback) =>
		app === 'openregister' && key === 'organisations' && value !== null
			? value
			: fallback,
	)
}

describe('organisation list from the page', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		resetOrganisationListFromPage()
		loadState.mockReset()
	})
	afterEach(() => {
		delete global.fetch
	})

	it('the first read takes the page copy without a request', async () => {
		pageCarries(FROM_PAGE)
		const fetchMock = mockListFetch()
		const store = useOrganisationStore()

		const answer = await store.refreshOrganisationList()

		expect(fetchMock).not.toHaveBeenCalled()
		expect(answer).toEqual({ response: null, data: FROM_PAGE })
		expect(store.userStats.total).toBe(1)
		expect(store.userStats.active.uuid).toBe('page-org')
		expect(store.organisationList.map((org) => org.uuid)).toEqual(['page-org'])
	})

	it('a later read asks the endpoint again, so a refresh after a change is live', async () => {
		pageCarries(FROM_PAGE)
		const fetchMock = mockListFetch()
		const store = useOrganisationStore()

		await store.refreshOrganisationList()
		const answer = await store.refreshOrganisationList()

		expect(fetchMock).toHaveBeenCalledTimes(1)
		expect(fetchMock).toHaveBeenCalledWith(BASE, { method: 'GET' })
		expect(answer.data).toEqual(FROM_API)
		expect(store.organisationList.map((org) => org.uuid)).toEqual([
			'api-org',
			'b',
		])
	})

	it('a page without the copy reads the endpoint as before', async () => {
		pageCarries(null)
		const fetchMock = mockListFetch()
		const store = useOrganisationStore()

		const answer = await store.refreshOrganisationList()

		expect(fetchMock).toHaveBeenCalledTimes(1)
		expect(answer.data).toEqual(FROM_API)
	})

	it('takes the copy once and ignores one that is not a list answer', () => {
		pageCarries({ error: 'Failed to retrieve organisations' })
		expect(takeOrganisationListFromPage()).toBeNull()

		resetOrganisationListFromPage()
		pageCarries(FROM_PAGE)
		expect(takeOrganisationListFromPage()).toEqual(FROM_PAGE)
		expect(takeOrganisationListFromPage()).toBeNull()
	})

	it.each([[null], ['a string'], [[{ uuid: 'x' }]], [{ results: 'not a list' }]])(
		'ignores a page copy of %p',
		(state) => {
			resetOrganisationListFromPage()
			pageCarries(state)
			expect(takeOrganisationListFromPage()).toBeNull()
		},
	)

	it('a loadState failure falls back to the request', async () => {
		loadState.mockImplementation(() => {
			throw new Error('no initial state')
		})
		const fetchMock = mockListFetch()

		await useOrganisationStore().refreshOrganisationList()

		expect(fetchMock).toHaveBeenCalledTimes(1)
	})
})
