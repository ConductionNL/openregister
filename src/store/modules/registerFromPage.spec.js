/**
 * The register list the Registers page was rendered with: the first list read
 * of a page load takes it instead of GET /api/registers, every later read asks.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import { loadState } from '@nextcloud/initial-state'
import { createPinia, setActivePinia } from 'pinia'
import {
	resetRegisterListFromPage,
	takeRegisterListFromPage,
	useRegisterStore,
} from './register.js'

jest.mock('@nextcloud/initial-state', () => ({ loadState: jest.fn() }))

const FROM_PAGE = { results: [{ id: 1, uuid: 'page-reg', title: 'From the page', schemas: [] }] }
const FROM_API = { results: [{ id: 2, uuid: 'api-reg', title: 'From the API', schemas: [] }, { id: 3, uuid: 'b', title: 'B', schemas: [] }] }

/**
 * Install a fetch mock answering the register list.
 *
 * @return {jest.Mock} The fetch mock.
 */
function mockListFetch() {
	const fn = jest.fn(async () => ({ ok: true, status: 200, json: async () => FROM_API }))
	global.fetch = fn
	return fn
}

/**
 * Let loadState answer `registers_list` with the given value.
 *
 * @param {*} value What the page carries, or null for nothing.
 * @return {void}
 */
function pageCarries(value) {
	loadState.mockImplementation((app, key, fallback) => (app === 'openregister' && key === 'registers_list' && value !== null ? value : fallback))
}

describe('register list from the page', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		resetRegisterListFromPage()
		loadState.mockReset()
	})
	afterEach(() => {
		delete global.fetch
	})

	it('the first list read takes the page copy without a request, in the same call', async () => {
		pageCarries(FROM_PAGE)
		const fetchMock = mockListFetch()
		const store = useRegisterStore()

		const answer = store.refreshRegisterList()

		// Set before the first await, so a page mounting now renders the cards.
		expect(store.registerList.map((register) => register.title)).toEqual(['From the page'])
		expect(fetchMock).not.toHaveBeenCalled()
		await expect(answer).resolves.toEqual({ response: null, data: FROM_PAGE.results })
		await new Promise((resolve) => setTimeout(resolve, 0))
	})

	it('reads while the page loads share the copy; a read after it asks the endpoint again', async () => {
		pageCarries(FROM_PAGE)
		const fetchMock = mockListFetch()
		const store = useRegisterStore()

		await store.refreshRegisterList()
		// Still loading (a page mount, the shell's boot read): the same answer.
		await expect(store.refreshRegisterList()).resolves.toEqual({ response: null, data: FROM_PAGE.results })
		expect(fetchMock).not.toHaveBeenCalled()

		// The page has loaded: a refresh after a change is live.
		await new Promise((resolve) => setTimeout(resolve, 0))
		await store.refreshRegisterList()

		expect(fetchMock).toHaveBeenCalledTimes(1)
		expect(fetchMock.mock.calls[0][0]).toBe('/index.php/apps/openregister/api/v1/registers?_extend[]=schemas&_extend[]=@self.stats')
		expect(store.registerList.map((register) => register.title)).toEqual(['From the API', 'B'])
	})

	it('a search read never takes the page copy and leaves it for the list read', async () => {
		pageCarries(FROM_PAGE)
		const fetchMock = mockListFetch()
		const store = useRegisterStore()

		await store.refreshRegisterList('fin')
		expect(fetchMock.mock.calls[0][0]).toContain('&_search=fin')

		await store.refreshRegisterList()
		expect(fetchMock).toHaveBeenCalledTimes(1)
		expect(store.registerList.map((register) => register.title)).toEqual(['From the page'])
		await new Promise((resolve) => setTimeout(resolve, 0))
	})

	it('while the document is still loading, the copy is shared until its load event', async () => {
		pageCarries(FROM_PAGE)
		const fetchMock = mockListFetch()
		const store = useRegisterStore()
		const readyState = jest.spyOn(document, 'readyState', 'get').mockReturnValue('interactive')

		await store.refreshRegisterList()
		await new Promise((resolve) => setTimeout(resolve, 0))
		await store.refreshRegisterList()
		expect(fetchMock).not.toHaveBeenCalled()

		readyState.mockReturnValue('complete')
		window.dispatchEvent(new Event('load'))
		await new Promise((resolve) => setTimeout(resolve, 0))
		await store.refreshRegisterList()
		expect(fetchMock).toHaveBeenCalledTimes(1)
		readyState.mockRestore()
	})

	it('a page without the list reads the endpoint', async () => {
		pageCarries(null)
		const fetchMock = mockListFetch()
		const store = useRegisterStore()

		await store.refreshRegisterList()

		expect(fetchMock).toHaveBeenCalledTimes(1)
		expect(store.registerList).toHaveLength(2)
	})

	it('takes the copy once and refuses a malformed one', () => {
		pageCarries({ results: 'nope' })
		expect(takeRegisterListFromPage()).toBeNull()
		expect(takeRegisterListFromPage()).toBeNull()

		resetRegisterListFromPage()
		pageCarries(FROM_PAGE)
		expect(takeRegisterListFromPage()).toEqual(FROM_PAGE.results)
		expect(takeRegisterListFromPage()).toBeNull()
	})

	it('a loadState that throws leaves the page copy out', () => {
		loadState.mockImplementation(() => {
			throw new Error('no state')
		})
		expect(takeRegisterListFromPage()).toBeNull()
	})
})
