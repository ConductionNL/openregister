import {
	copiedResults,
	forgetReadsInFlight,
	getListPage,
	listPageQuery,
	listPagination,
	readInFlight,
	shareInFlight,
	storeRequest,
} from './listPage.js'

describe('listPage', () => {
	describe('listPageQuery', () => {
		it('puts paging, search, filters and sort in that order', () => {
			expect(
				listPageQuery(
					{
						limit: 5,
						offset: 10,
						page: 3,
						search: 's',
						filters: { b: 2 },
						sort: { x: 'ASC', y: 'DESC' },
					},
					{ search: 'stored', filters: { a: 1 }, sort: { z: 'ASC' } },
				),
			).toBe(
				'limit=5&offset=10&page=3&search=s&a=1&b=2&sort=x&order=ASC&sort=y&order=DESC',
			)
		})

		it('falls back to the store search and sort and drops empty filters', () => {
			expect(
				listPageQuery(
					{ limit: 0, filters: { a: '', b: null, c: undefined, d: 0 } },
					{ search: 'stored', filters: { e: 'x' }, sort: { z: 'ASC' } },
				),
			).toBe('search=stored&e=x&d=0&sort=z&order=ASC')
		})

		it('is empty when nothing is set', () => {
			expect(listPageQuery({}, {})).toBe('')
		})
	})

	describe('listPagination', () => {
		it('takes the answer values', () => {
			expect(
				listPagination(
					{ total: 9, page: 2, pages: 3, limit: 4, offset: 4 },
					50,
				),
			).toEqual({ total: 9, page: 2, pages: 3, limit: 4, offset: 4 })
		})

		it('defaults every missing value', () => {
			expect(listPagination({}, 20)).toEqual({
				total: 0,
				page: 1,
				pages: 1,
				limit: 20,
				offset: 0,
			})
		})
	})

	describe('getListPage', () => {
		afterEach(() => fetch.mockReset())

		it('GETs the url with the request token and returns the body', async () => {
			fetch.mockResolvedValueOnce({
				ok: true,
				json: async () => ({ results: [] }),
			})
			await expect(getListPage('/x?a=1', 'nope')).resolves.toEqual({
				results: [],
			})
			expect(fetch).toHaveBeenCalledWith('/x?a=1', {
				method: 'GET',
				headers: {
					'Content-Type': 'application/json',
					requesttoken: OC.requestToken,
				},
			})
		})

		it('throws the error the body names, else the fallback', async () => {
			fetch.mockResolvedValueOnce({
				ok: false,
				json: async () => ({ error: 'named' }),
			})
			await expect(getListPage('/x', 'fallback')).rejects.toThrow('named')
			fetch.mockResolvedValueOnce({ ok: false, json: async () => ({}) })
			await expect(getListPage('/x', 'fallback')).rejects.toThrow('fallback')
		})
	})
})

describe('copiedResults', () => {
	it('copies the results deeply, so the store does not share them with the answer', () => {
		const data = { results: [{ id: 1, tags: ['a'] }] }
		const copied = copiedResults(data)
		expect(copied).toEqual(data.results)
		expect(copied).not.toBe(data.results)
		expect(copied[0].tags).not.toBe(data.results[0].tags)
	})

	it('gives an empty list when the answer has no results', () => {
		expect(copiedResults({})).toEqual([])
		expect(copiedResults({ results: null })).toEqual([])
	})
})

describe('storeRequest shares a GET in flight', () => {
	let answers
	beforeEach(() => {
		answers = []
		fetch.mockReset()
		fetch.mockImplementation(
			() =>
				new Promise((resolve) => {
					answers.push(() =>
						resolve({ ok: true, json: async () => ({ results: [1] }) }),
					)
				}),
		)
		forgetReadsInFlight()
	})
	afterEach(() => fetch.mockReset())

	const job = (keep) => ({
		url: '/list?page=1',
		request: { method: 'GET', failure: 'f' },
		log: jest.fn(),
		flag: 'loading',
		keep,
	})

	it('sends one GET for two reads of the same URL and hands the answer to both', async () => {
		const store = {}
		const keepA = jest.fn()
		const keepB = jest.fn()
		const a = storeRequest(store, job(keepA))
		const b = storeRequest(store, job(keepB))
		expect(fetch).toHaveBeenCalledTimes(1)
		expect(store.loading).toBe(true)
		answers[0]()
		await expect(a).resolves.toEqual({ results: [1] })
		await expect(b).resolves.toEqual({ results: [1] })
		expect(keepA).toHaveBeenCalledWith({ results: [1] })
		expect(keepB).toHaveBeenCalledWith({ results: [1] })
		expect(store.loading).toBe(false)
	})

	it('reads again once the first read has answered', async () => {
		const first = storeRequest({}, job())
		answers[0]()
		await first
		const second = storeRequest({}, job())
		expect(fetch).toHaveBeenCalledTimes(2)
		answers[1]()
		await second
	})

	it('sends a GET of another URL on its own', async () => {
		storeRequest({}, job())
		storeRequest({}, { ...job(), url: '/list?page=2' })
		expect(fetch).toHaveBeenCalledTimes(2)
		answers.forEach((answer) => answer())
	})

	it('does not share a read sent before a write with a read asked for after it', async () => {
		const before = storeRequest({}, job())
		const write = storeRequest(
			{},
			{
				url: '/list/1',
				request: { method: 'DELETE', failure: 'f' },
				log: jest.fn(),
			},
		)
		const after = storeRequest({}, job())
		expect(fetch).toHaveBeenCalledTimes(3)
		answers.forEach((answer) => answer())
		await Promise.all([before, write, after])
	})

	it('reads again after forgetReadsInFlight', async () => {
		const reads = [storeRequest({}, job())]
		forgetReadsInFlight()
		reads.push(storeRequest({}, job()))
		expect(fetch).toHaveBeenCalledTimes(2)
		answers.forEach((answer) => answer())
		await Promise.all(reads)
	})

	it('reads again after a failed read', async () => {
		fetch.mockReset()
		fetch.mockRejectedValueOnce(new Error('down'))
		await expect(storeRequest({}, job())).rejects.toThrow('down')
		fetch.mockResolvedValueOnce({ ok: true, json: async () => ({}) })
		await storeRequest({}, job())
		expect(fetch).toHaveBeenCalledTimes(2)
	})
})

describe('shareInFlight', () => {
	beforeEach(() => forgetReadsInFlight())

	it('runs a keyed read once while it is in flight and offers it to readInFlight', async () => {
		let finish
		const read = jest.fn(
			() =>
				new Promise((resolve) => {
					finish = resolve
				}),
		)
		const a = shareInFlight('register:3', read)
		const b = shareInFlight('register:3', read)
		await Promise.resolve()

		expect(read).toHaveBeenCalledTimes(1)
		expect(readInFlight('schema:7:true', 'register:3')).toBe(a)
		finish({ id: 3 })
		await expect(a).resolves.toEqual({ id: 3 })
		await expect(b).resolves.toEqual({ id: 3 })
		expect(readInFlight('register:3')).toBe(null)
	})

	it('forgets a read on a write, so the next asker reads again', async () => {
		const read = jest.fn(() => new Promise(() => {}))
		shareInFlight('register:3', read)
		forgetReadsInFlight()

		expect(readInFlight('register:3')).toBe(null)
		shareInFlight('register:3', read)
		await Promise.resolve()
		expect(read).toHaveBeenCalledTimes(2)
	})

	it('forgets a read that failed', async () => {
		const failing = shareInFlight('schema:7:false', () =>
			Promise.reject(new Error('down')),
		)
		await expect(failing).rejects.toThrow('down')

		expect(readInFlight('schema:7:false')).toBe(null)
	})
})
