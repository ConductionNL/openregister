/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { presentationErrorsFrom, saveFailureMessage } from './presentationErrors.js'

describe('presentationErrorsFrom', () => {
	it('puts the message under each presentation field it names', () => {
		const message =
			'calendar.dateField and calendar.endDateField must name a date property'
		expect(presentationErrorsFrom(message)).toEqual({
			'calendar.dateField': message,
			'calendar.endDateField': message,
		})
	})

	it('puts the message under the kanban grouping field', () => {
		expect(presentationErrorsFrom('kanban.groupByField is unknown')).toEqual({
			'kanban.groupByField': 'kanban.groupByField is unknown',
		})
	})

	it('is empty for a message naming no presentation field, or no message', () => {
		expect(presentationErrorsFrom('Name is required')).toEqual({})
		expect(presentationErrorsFrom(undefined)).toEqual({})
	})
})

describe('saveFailureMessage', () => {
	it('prefers the body error, then the response data error, then the message', () => {
		expect(
			saveFailureMessage({
				body: { error: 'body' },
				response: { data: { error: 'data' } },
				message: 'msg',
			}),
		).toBe('body')
		expect(
			saveFailureMessage({
				response: { data: { error: 'data' } },
				message: 'msg',
			}),
		).toBe('data')
		expect(saveFailureMessage({ message: 'msg' })).toBe('msg')
	})

	it('is null when nothing explains the failure', () => {
		expect(saveFailureMessage({})).toBeNull()
		expect(saveFailureMessage(undefined)).toBeNull()
	})
})
