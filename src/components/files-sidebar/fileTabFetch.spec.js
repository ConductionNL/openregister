/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import axios from '@nextcloud/axios'
import { fetchFileTab, fileTab } from './fileTabFetch.js'

jest.mock('@nextcloud/axios', () => ({ get: jest.fn() }))
jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
jest.mock('@nextcloud/router', () => ({
	generateUrl: (path, vars) =>
		'/index.php' + path.replace('{fileId}', vars.fileId),
}))

describe('fetchFileTab', () => {
	beforeEach(() => jest.clearAllMocks())

	it('keeps the data of a successful answer and ends not loading', async () => {
		axios.get.mockResolvedValue({
			data: { success: true, data: { items: [1] } },
		})
		const keep = jest.fn()
		const tab = { fileId: 9, loading: false, error: true, errorMessage: 'old' }
		const result = await fetchFileTab(tab, {
			endpoint: '/apps/x/files/{fileId}',
			keep,
		})
		expect(axios.get).toHaveBeenCalledWith('/index.php/apps/x/files/9')
		expect(keep).toHaveBeenCalledWith({ items: [1] })
		expect(result).toBeNull()
		expect(tab).toMatchObject({ loading: false, error: false, errorMessage: '' })
	})

	it('is loading while the request runs', async () => {
		let during
		const tab = { fileId: 1 }
		axios.get.mockImplementation(async () => {
			during = tab.loading
			return { data: { success: true, data: {} } }
		})
		await fetchFileTab(tab, { endpoint: '/e', keep: () => {} })
		expect(during).toBe(true)
	})

	it('shows the error of an unsuccessful answer and keeps nothing', async () => {
		axios.get.mockResolvedValue({ data: { success: false, error: 'No access' } })
		const keep = jest.fn()
		const tab = { fileId: 1 }
		await fetchFileTab(tab, { endpoint: '/e', keep })
		expect(keep).not.toHaveBeenCalled()
		expect(tab).toMatchObject({
			error: true,
			errorMessage: 'No access',
			loading: false,
		})
	})

	it('says unknown error when the answer gives no reason', async () => {
		axios.get.mockResolvedValue({ data: undefined })
		const tab = { fileId: 1 }
		await fetchFileTab(tab, { endpoint: '/e', keep: jest.fn() })
		expect(tab.errorMessage).toBe('Unknown error')
	})

	it('returns the failure and shows the server error, or the message', async () => {
		const failure = Object.assign(new Error('boom'), {
			response: { data: { error: 'Denied' } },
		})
		axios.get.mockRejectedValueOnce(failure)
		const tab = { fileId: 1 }
		await expect(
			fetchFileTab(tab, { endpoint: '/e', keep: jest.fn() }),
		).resolves.toBe(failure)
		expect(tab).toMatchObject({
			error: true,
			errorMessage: 'Denied',
			loading: false,
		})
		axios.get.mockRejectedValueOnce(new Error('offline'))
		await fetchFileTab(tab, { endpoint: '/e', keep: jest.fn() })
		expect(tab.errorMessage).toBe('offline')
	})
})

describe('fileTab', () => {
	it('requires a numeric fileId and starts idle', () => {
		const tab = fileTab('load')
		expect(tab.props.fileId).toEqual({ type: Number, required: true })
		expect(tab.data()).toEqual({
			loading: false,
			error: false,
			errorMessage: '',
		})
	})

	it('reloads through the named method when a file is chosen, not when it is cleared', () => {
		const { handler, immediate } = fileTab('reloadIt').watch.fileId
		const ctx = { reloadIt: jest.fn() }
		handler.call(ctx, 5)
		expect(ctx.reloadIt).toHaveBeenCalledTimes(1)
		handler.call(ctx, 0)
		handler.call(ctx, null)
		expect(ctx.reloadIt).toHaveBeenCalledTimes(1)
		expect(immediate).toBe(true)
	})
})
