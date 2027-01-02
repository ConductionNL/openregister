/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import axios from '@nextcloud/axios'
import {
	addAttachment,
	connectMail,
	disconnect,
	externalLinks,
	fill,
	itemOf,
	loadConnections,
	resultsOf,
	safeName,
	safeUrl,
	searchItems,
	valueAt,
} from './fileLinks.js'

jest.mock('@nextcloud/auth', () => ({ getCurrentUser: () => ({ uid: 'pieter' }) }))
jest.mock('@nextcloud/axios', () => ({ get: jest.fn(), put: jest.fn(), request: jest.fn(), delete: jest.fn() }))
jest.mock('@nextcloud/router', () => ({
	generateRemoteUrl: (path) => '/remote.php/' + path,
	generateUrl: (path, params = {}) => path.replace(/\{(\w+)\}/g, (match, key) => String(params[key])),
}))

const BLOCK = {
	key: '72:workpackage',
	title: 'Work package',
	show: {
		id: 'id',
		title: 'subject',
		identifier: '{id}',
		context: '_links.project.title',
		status: '_links.status.title',
		handler: '_links.assignee.title',
		url: 'http://op.example/work_packages/{id}',
	},
}

const RESULT = {
	id: 38,
	subject: 'Replace street lights Lindelaan',
	_links: { project: { title: 'Lindelaan street lighting' }, status: { title: 'New' }, assignee: { title: 'Pieter Jansen' } },
}

describe('fileLinks', () => {
	it('reads dotted paths and fills tokens', () => {
		expect(valueAt(RESULT, '_links.status.title')).toBe('New')
		expect(valueAt(RESULT, 'missing.path')).toBeUndefined()
		expect(fill('Projects/{subject}', RESULT)).toBe('Projects/Replace street lights Lindelaan')
	})

	it('shows a result as a card says it', () => {
		expect(itemOf(BLOCK, RESULT)).toEqual({
			id: 38,
			title: 'Replace street lights Lindelaan',
			identifier: '38',
			context: 'Lindelaan street lighting',
			status: 'New',
			handler: 'Pieter Jansen',
			url: 'http://op.example/work_packages/38',
		})
	})

	it('takes the results from an OCS envelope, a list or a results field', () => {
		expect(resultsOf({ ocs: { data: [RESULT] } })).toEqual([RESULT])
		expect(resultsOf([RESULT])).toEqual([RESULT])
		expect(resultsOf({ results: [RESULT] })).toEqual([RESULT])
		expect(resultsOf({})).toEqual([])
	})

	it('makes a name Files accepts', () => {
		expect(safeName('Re: lights / Lindelaan?')).toBe('Re lights Lindelaan')
		expect(safeName('')).toBe('mail')
	})

	it('opens only an http(s) address or a path on this server', () => {
		expect(safeUrl('https://op.example/wp/1')).toBe('https://op.example/wp/1')
		expect(safeUrl('/apps/files/?fileid=3')).toBe('/apps/files/?fileid=3')
		expect(safeUrl('javascript:alert(1)')).toBe('')
		expect(safeUrl('//evil.example/x')).toBe('')
		expect(itemOf({ show: { url: '{url}' } }, { url: 'javascript:alert(1)' }).url).toBe('')
	})

	it('URL-encodes tokens only when asked', () => {
		expect(fill('/links/{id}', { id: 'a/b c' }, true)).toBe('/links/a%2Fb%20c')
		expect(fill('/links/{id}', { id: 'a/b c' })).toBe('/links/a/b c')
	})
})

const RECORD = '/remote.php/dav/files/pieter/.mail-links/1-42.json'

const LINK_BLOCK = {
	key: '72:workpackage',
	title: 'Work package',
	folder: 'Projects/{title}',
	search: { url: '/op/search', query: 'q', params: { type: 'wp' } },
	link: { method: 'POST', url: '/op/links', body: { workPackage: '{id}', files: '{files}' } },
	unlink: { list: '/op/wp/{id}/links', remove: '/op/links/{id}', fileId: 'originData.id' },
	show: { id: 'id', title: 'subject' },
}

const MAIL = { accountId: 1, messageId: 42, subject: 'Lights: Lindelaan', attachments: [{ attachmentId: '2', fileName: 'map.pdf' }] }

/**
 * Answer a PROPFIND with a file id counted up per file, and every other request with 201.
 *
 * @return {void}
 */
function answerDav() {
	let fileId = 100
	axios.request.mockImplementation((config) => {
		if (config.method === 'PROPFIND') {
			fileId += 1
			return Promise.resolve({ data: '<d:multistatus><oc:fileid>' + fileId + '</oc:fileid></d:multistatus>' })
		}
		return Promise.resolve({ status: 201, data: {} })
	})
}

/**
 * Answer GETs: the mail export, attachments, and the record (absent unless given).
 *
 * @param {Array<object>|null} record The stored record, or null for none.
 * @return {void}
 */
function answerGets(record = null) {
	axios.get.mockImplementation((url) => {
		if (url === RECORD) return Promise.resolve(record === null ? { status: 404, data: '' } : { status: 200, data: record })
		return Promise.resolve({ status: 200, data: 'bytes of ' + url })
	})
}

/**
 * The body written as the mail's record, parsed.
 *
 * @return {Array<object>|undefined}
 */
function writtenRecord() {
	const call = axios.put.mock.calls.find(([url]) => url === RECORD)
	return call ? JSON.parse(call[1]) : undefined
}

describe('file-link connections', () => {
	beforeEach(() => {
		jest.clearAllMocks()
		externalLinks.key = ''
		externalLinks.items = []
	})

	it('searches with the block\'s query parameter and shows each result as a card', async () => {
		axios.get.mockResolvedValue({ data: { ocs: { data: [{ id: 38, subject: 'Lights' }] } } })

		const items = await searchItems(LINK_BLOCK, 'light')

		expect(axios.get.mock.calls[0][0]).toBe('/op/search')
		expect(axios.get.mock.calls[0][1].params).toEqual({ type: 'wp', q: 'light' })
		expect(items.map((item) => [item.id, item.title])).toEqual([[38, 'Lights']])
	})

	it('connects a mail: saves the eml and attachment, links both and records the connection', async () => {
		answerDav()
		answerGets()
		axios.put.mockResolvedValue({})

		const connection = await connectMail(LINK_BLOCK, { id: 38, title: 'Lights / Lindelaan' }, MAIL)

		const saved = axios.put.mock.calls.map(([url]) => url).filter((url) => url !== RECORD)
		expect(saved).toEqual([
			'/remote.php/dav/files/pieter/Projects/Lights%20Lindelaan/Lights%20Lindelaan.eml',
			'/remote.php/dav/files/pieter/Projects/Lights%20Lindelaan/map.pdf',
		])
		const link = axios.request.mock.calls.map(([config]) => config).find((config) => config.url === '/op/links')
		expect(link.method).toBe('POST')
		expect(link.data).toEqual({ workPackage: 38, files: [{ id: 101, name: 'Lights Lindelaan.eml' }, { id: 102, name: 'map.pdf' }] })
		expect(connection.files.map((file) => file.id)).toEqual([101, 102])
		expect(writtenRecord()).toEqual([expect.objectContaining({ block: '72:workpackage', id: 38, folder: 'Projects/Lights Lindelaan' })])
		expect(externalLinks.items).toHaveLength(1)
	})

	it('takes the saved files back and writes no record when the link fails', async () => {
		answerDav()
		answerGets()
		axios.put.mockResolvedValue({})
		const dav = axios.request.getMockImplementation()
		axios.request.mockImplementation((config) => (config.url === '/op/links' ? Promise.reject(new Error('link refused')) : dav(config)))

		await expect(connectMail(LINK_BLOCK, { id: 38, title: 'Lights' }, MAIL)).rejects.toThrow('link refused')

		expect(axios.delete.mock.calls.map(([url]) => url)).toEqual([
			'/remote.php/dav/files/pieter/Projects/Lights/Lights%20Lindelaan.eml',
			'/remote.php/dav/files/pieter/Projects/Lights/map.pdf',
		])
		expect(writtenRecord()).toBeUndefined()
	})

	it('adds a dropped attachment to the connected item and its record', async () => {
		const connection = { block: '72:workpackage', id: 38, folder: 'Projects/Lights', files: [{ id: 101, name: 'a.eml', path: 'Projects/Lights/a.eml' }] }
		answerDav()
		answerGets([connection])
		axios.put.mockResolvedValue({})

		await addAttachment(LINK_BLOCK, connection, MAIL, { attachmentId: '3', fileName: 'photo.jpg' })

		const link = axios.request.mock.calls.map(([config]) => config).find((config) => config.url === '/op/links')
		expect(link.data.files).toEqual([{ id: 101, name: 'photo.jpg' }])
		expect(writtenRecord()[0].files.map((file) => file.name)).toEqual(['a.eml', 'photo.jpg'])
	})

	it('disconnects: removes the connection\'s links, deletes its files and drops the record', async () => {
		const connection = { block: '72:workpackage', id: 'wp/38', files: [{ id: 101, path: 'Projects/Lights/a.eml' }] }
		axios.get.mockImplementation((url) => {
			if (url === RECORD) return Promise.resolve({ status: 200, data: [connection] })
			return Promise.resolve({ data: [{ id: 7, originData: { id: 101 } }, { id: 8, originData: { id: 999 } }] })
		})
		axios.delete.mockResolvedValue({})
		axios.request.mockResolvedValue({ status: 201 })

		await disconnect(LINK_BLOCK, connection, MAIL)

		expect(axios.get.mock.calls[0][0]).toBe('/op/wp/wp%2F38/links')
		expect(axios.delete.mock.calls.map(([url]) => url)).toEqual([
			'/op/links/7',
			'/remote.php/dav/files/pieter/Projects/Lights/a.eml',
			RECORD,
		])
	})

	it('keeps the files when the block is no longer configured, and only drops the record', async () => {
		const connection = { block: 'gone', id: 38, files: [{ id: 101, path: 'Projects/Lights/a.eml' }] }
		answerGets([connection])
		axios.delete.mockResolvedValue({})
		axios.request.mockResolvedValue({ status: 201 })

		await disconnect(null, connection, MAIL)

		expect(axios.delete.mock.calls.map(([url]) => url)).toEqual([RECORD])
	})

	it('reads the connections back after a reload, and a missing record as none', async () => {
		answerGets([{ block: '72:workpackage', id: 38 }])
		await expect(loadConnections(1, 42)).resolves.toEqual([{ block: '72:workpackage', id: 38 }])
		expect(externalLinks.items).toHaveLength(1)

		answerGets(null)
		await expect(loadConnections(1, 42)).resolves.toEqual([])
	})

	it('does not take a failed read of the record as an empty record', async () => {
		axios.get.mockRejectedValue(new Error('Network Error'))

		await expect(loadConnections(1, 42)).rejects.toThrow('Network Error')
	})
})
