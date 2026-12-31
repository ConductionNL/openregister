import { navigationStore } from '../../store/store.js'
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */
import { confirmDialogState, settleConfirmRequest } from './confirmDialogState.js'

jest.mock('../../store/store.js', () => ({
	navigationStore: { setDialog: jest.fn() },
}))

describe('confirmDialogState', () => {
	afterEach(() => jest.useRealTimers())

	it('starts unanswered, idle and without error', () => {
		expect(confirmDialogState(null).data()).toEqual({
			success: null,
			loading: false,
			error: false,
			closeModalTimeout: null,
		})
		expect(confirmDialogState(false).data().success).toBe(false)
	})

	it('closes the dialog, cancels the pending close and resets its state', () => {
		jest.useFakeTimers()
		const mixin = confirmDialogState(null)
		const dialog = { ...mixin.data(), success: true, loading: true, error: 'x' }
		const late = jest.fn()
		dialog.closeModalTimeout = setTimeout(late, 1000)
		mixin.methods.closeDialog.call(dialog)
		jest.advanceTimersByTime(2000)
		expect(late).not.toHaveBeenCalled()
		expect(navigationStore.setDialog).toHaveBeenCalledWith(false)
		expect(dialog).toMatchObject({ success: null, loading: false, error: false })
	})
})

describe('settleConfirmRequest', () => {
	afterEach(() => jest.useRealTimers())

	it('marks an ok answer as success and closes the dialog two seconds later', async () => {
		jest.useFakeTimers()
		const dialog = { loading: true, closeDialog: jest.fn() }
		await settleConfirmRequest(dialog, {
			request: Promise.resolve({ response: { ok: true } }),
			failure: 'Failed',
		})
		expect(dialog).toMatchObject({ success: true, error: false, loading: false })
		jest.advanceTimersByTime(1999)
		expect(dialog.closeDialog).not.toHaveBeenCalled()
		jest.advanceTimersByTime(1)
		expect(dialog.closeDialog).toHaveBeenCalledTimes(1)
	})

	it('keeps the dialog open on an answer that is not ok', async () => {
		const dialog = { loading: true, closeDialog: jest.fn() }
		await settleConfirmRequest(dialog, {
			request: Promise.resolve({ response: { ok: false } }),
			failure: 'Failed',
		})
		expect(dialog).toMatchObject({
			success: false,
			error: false,
			loading: false,
		})
		expect(dialog.closeModalTimeout).toBeUndefined()
	})

	it('shows the error of a failed request, or the given failure text', async () => {
		const dialog = { loading: true }
		await settleConfirmRequest(dialog, {
			request: Promise.reject(new Error('Server down')),
			failure: 'Failed',
		})
		expect(dialog).toMatchObject({
			success: false,
			error: 'Server down',
			loading: false,
		})
		const other = { loading: true }
		await settleConfirmRequest(other, {
			request: Promise.reject({}),
			failure: 'Failed',
		})
		expect(other.error).toBe('Failed')
	})
})
