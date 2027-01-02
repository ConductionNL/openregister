/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The shared request and cache steps of the object-relation stores: the
 * endpoint, a read that caches the list, a 501 that marks the backing app as
 * missing, a failure stored per object, and the unlink prune.
 *
 * @spec exclude Unit test of shared client-side relation cache steps.
 */

import axios from '@nextcloud/axios'
import {
	loadRelations,
	objectKey,
	postAction,
	postAndRefetch,
	pruneRelations,
	relationActions,
	relationState,
	relationUrl,
} from './relationCache.js'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), post: jest.fn(), delete: jest.fn() },
}))
jest.mock('@nextcloud/router', () => ({
	generateUrl: (path, params = {}) =>
		'/index.php' + path.replace(/{(\w+)}/g, (m, key) => params[key]),
}))

const OBJECT = { register: 'r', schema: 's', id: 7 }

/**
 * @return {object} A bare relation store
 */
function store() {
	return { ...relationState('unavailable') }
}

beforeEach(() => {
	jest.clearAllMocks()
})

describe('keys, urls and state', () => {
	it('keys an object by register, schema and id', () => {
		expect(objectKey(OBJECT)).toBe('r:s:7')
	})

	it('builds the relation endpoint with its suffix', () => {
		expect(relationUrl('deck', { ...OBJECT, suffix: '' })).toBe(
			'/index.php/apps/openregister/api/v1/objects/r/s/7/deck',
		)
		expect(relationUrl('emails', { ...OBJECT, suffix: '/9' })).toBe(
			'/index.php/apps/openregister/api/v1/objects/r/s/7/emails/9',
		)
	})

	it('starts with empty caches and the unavailable flag cleared', () => {
		expect(relationState('deckUnavailable')).toEqual({
			byObject: {},
			loading: {},
			errors: {},
			deckUnavailable: false,
		})
	})
})

describe('loadRelations', () => {
	const request = (extra = {}) => ({
		url: '/u',
		key: 'r:s:7',
		flag: 'unavailable',
		...extra,
	})

	it('caches the results of the answer and clears loading', async () => {
		axios.get.mockResolvedValue({ data: { results: [{ id: 1 }] } })
		const s = store()

		const list = await loadRelations(s, request())

		expect(list).toEqual([{ id: 1 }])
		expect(s.byObject['r:s:7']).toEqual([{ id: 1 }])
		expect(s.loading['r:s:7']).toBe(false)
		expect(s.errors['r:s:7']).toBeNull()
		expect(s.unavailable).toBe(false)
	})

	it('takes the answer itself when it has no results, and an empty list for no answer', async () => {
		axios.get.mockResolvedValueOnce({ data: [{ id: 2 }] })
		axios.get.mockResolvedValueOnce({ data: null })
		const s = store()

		expect(await loadRelations(s, request())).toEqual([{ id: 2 }])
		expect(await loadRelations(s, request())).toEqual([])
	})

	it('turns anything but a list into an empty list when only arrays are wanted', async () => {
		axios.get.mockResolvedValue({ data: { not: 'a list' } })
		const s = store()

		expect(await loadRelations(s, request({ arraysOnly: true }))).toEqual([])
		expect(await loadRelations(s, request())).toEqual({ not: 'a list' })
	})

	/**
	 * The Deck or Mail store flags its app as unavailable and serves an empty list.
	 *
	 * @spec openspec/specs/frontend-store-client-state/spec.md#scenario-optional-app-absent-yields-an-empty-state
	 */
	it('marks the backing app as missing on a 501 and caches an empty list without throwing', async () => {
		axios.get.mockRejectedValue({ response: { status: 501 } })
		const s = store()
		s.byObject = { 'r:s:7': [{ id: 1 }] }

		const list = await loadRelations(s, request())

		expect(list).toEqual([])
		expect(s.unavailable).toBe(true)
		expect(s.byObject['r:s:7']).toEqual([])
		expect(s.loading['r:s:7']).toBe(false)
	})

	it('stores the server message of another failure under the object and rethrows', async () => {
		const failure = {
			message: 'Network Error',
			response: { status: 500, data: { error: 'Boom' } },
		}
		axios.get.mockRejectedValue(failure)
		const s = store()

		await expect(loadRelations(s, request())).rejects.toBe(failure)

		expect(s.errors['r:s:7']).toBe('Boom')
		expect(s.loading['r:s:7']).toBe(false)
		expect(s.unavailable).toBe(false)
	})

	it('stores the failure message when the server gave none, and empty text for neither', async () => {
		const s = store()

		axios.get.mockRejectedValueOnce(new Error('offline'))
		await expect(loadRelations(s, request())).rejects.toThrow('offline')
		expect(s.errors['r:s:7']).toBe('offline')

		axios.get.mockRejectedValueOnce({})
		await expect(loadRelations(s, request())).rejects.toEqual({})
		expect(s.errors['r:s:7']).toBe('')
	})

	it('clears an earlier error and the unavailable flag when it starts again', async () => {
		axios.get.mockResolvedValue({ data: [] })
		const s = store()
		s.errors = { 'r:s:7': 'old' }
		s.unavailable = true

		await loadRelations(s, request())

		expect(s.errors['r:s:7']).toBeNull()
		expect(s.unavailable).toBe(false)
	})
})

describe('pruneRelations', () => {
	it('keeps the relations that pass the test and caches the rest', () => {
		const s = store()
		s.byObject = { 'r:s:7': [{ uid: 'a' }, { uid: 'b' }], other: [{ uid: 'a' }] }

		const next = pruneRelations(s, {
			key: 'r:s:7',
			keep: (item) => item.uid !== 'a',
		})

		expect(next).toEqual([{ uid: 'b' }])
		expect(s.byObject['r:s:7']).toEqual([{ uid: 'b' }])
		expect(s.byObject.other).toEqual([{ uid: 'a' }])
	})

	it('prunes an object that has no cached list to an empty one', () => {
		const s = store()

		expect(pruneRelations(s, { key: 'none', keep: () => true })).toEqual([])
	})
})

describe('post actions', () => {
	it('posts the payload, then refetches the object and returns the answer body', async () => {
		axios.post.mockResolvedValue({ data: { linked: true } })
		const s = { fetch: jest.fn().mockResolvedValue([]) }

		const answer = await postAndRefetch(s, {
			url: '/u',
			payload: { a: 1 },
			object: OBJECT,
		})

		expect(axios.post).toHaveBeenCalledWith('/u', { a: 1 })
		expect(s.fetch).toHaveBeenCalledWith(OBJECT)
		expect(answer).toEqual({ linked: true })
	})

	it('does not refetch when the post fails', async () => {
		axios.post.mockRejectedValue(new Error('no'))
		const s = { fetch: jest.fn() }

		await expect(
			postAndRefetch(s, { url: '/u', payload: {}, object: OBJECT }),
		).rejects.toThrow('no')

		expect(s.fetch).not.toHaveBeenCalled()
	})

	it('posts to the suffix of the relation endpoint with the store as this', async () => {
		axios.post.mockResolvedValue({ data: {} })
		const s = { _url: jest.fn(() => '/linked'), fetch: jest.fn() }

		await postAction('/link').call(s, OBJECT, { uid: 'x' })

		expect(s._url).toHaveBeenCalledWith(OBJECT, '/link')
		expect(axios.post).toHaveBeenCalledWith('/linked', { uid: 'x' })
	})
})

describe('relationActions', () => {
	const actions = relationActions({
		kind: 'contacts',
		flag: 'unavailable',
		arraysOnly: true,
		refOf: (c) => c.uid,
	})

	it('reads the cached list of an object, empty when there is none', () => {
		const s = { ...store(), get: actions.get }
		s.byObject = { 'r:s:7': [{ uid: 'a' }] }

		expect(actions.get.call(s, OBJECT)).toEqual([{ uid: 'a' }])
		expect(actions.get.call(s, { ...OBJECT, id: 8 })).toEqual([])
	})

	it('unlinks by the encoded reference and prunes by the relation reference', async () => {
		axios.delete.mockResolvedValue({ data: {} })
		const s = { ...store(), _url: actions._url }
		s.byObject = { 'r:s:7': [{ uid: 'a/b' }, { uid: 'c' }] }

		const left = await actions.unlink.call(s, OBJECT, 'a/b')

		expect(axios.delete.mock.calls[0][0]).toMatch(/\/contacts\/a%2Fb$/)
		expect(left).toEqual([{ uid: 'c' }])
	})
})
