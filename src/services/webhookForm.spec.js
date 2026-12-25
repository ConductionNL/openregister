/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The mapping between a stored webhook and the edit form: the save payload
 * with its defaults and the selections a stored webhook sets.
 *
 * @spec exclude Unit test of client-side webhook form mapping.
 */

import {
	defaultMethodOption,
	findOption,
	storedSelections,
	webhookPayload,
} from './webhookForm.js'

const methods = [
	{ value: 'GET', label: 'GET' },
	{ value: 'POST', label: 'POST' },
]
const retryPolicies = [
	{ value: 'exponential', label: 'Exponential' },
	{ value: 'linear', label: 'Linear' },
]
const mappings = [{ value: 5, label: 'Zaak to event' }]

describe('webhookForm options', () => {
	it('finds an option by value, and nothing for an unknown value', () => {
		expect(findOption(methods, 'POST')).toBe(methods[1])
		expect(findOption(methods, 'PUT')).toBeUndefined()
	})

	it('defaults to POST, else the first method', () => {
		expect(defaultMethodOption(methods)).toBe(methods[1])
		expect(defaultMethodOption([methods[0]])).toBe(methods[0])
	})
})

describe('webhookPayload', () => {
	it('fills every delivery setting the form leaves empty', () => {
		expect(
			webhookPayload(
				{ name: 'Hook', url: 'https://example.com/h', method: 'POST' },
				null,
			),
		).toEqual({
			name: 'Hook',
			url: 'https://example.com/h',
			method: 'POST',
			enabled: true,
			events: [],
			maxRetries: 3,
			timeout: 30,
			retryPolicy: 'exponential',
			secret: null,
			headers: {},
			filters: {},
			configuration: {},
			mapping: null,
		})
	})

	it('keeps what the form set, makes the selected event the only event and keeps the id', () => {
		const payload = webhookPayload(
			{
				id: 9,
				name: 'Hook',
				url: 'https://example.com/h',
				method: 'PUT',
				enabled: false,
				maxRetries: 5,
				timeout: 10,
				retryPolicy: 'linear',
				secret: 's3',
				headers: { 'X-A': '1' },
				mapping: 5,
			},
			'OCA\\OpenRegister\\Event\\ObjectCreatedEvent',
		)

		expect(payload).toMatchObject({
			id: 9,
			enabled: false,
			events: ['OCA\\OpenRegister\\Event\\ObjectCreatedEvent'],
			maxRetries: 5,
			timeout: 10,
			retryPolicy: 'linear',
			secret: 's3',
			headers: { 'X-A': '1' },
			mapping: 5,
		})
	})

	it('leaves the id out for a new webhook and enables it unless it says false', () => {
		const payload = webhookPayload({ name: 'N', url: 'u', method: 'GET' }, 'e')

		expect('id' in payload).toBe(false)
		expect(payload.enabled).toBe(true)
	})

	it('gives every payload its own default objects', () => {
		const first = webhookPayload({}, null)
		const second = webhookPayload({}, null)

		first.headers.x = '1'

		expect(second.headers).toEqual({})
	})
})

describe('storedSelections', () => {
	it('selects the stored mapping, method, retry policy, event and configuration', () => {
		const selections = storedSelections(
			{
				mapping: 5,
				method: 'GET',
				retryPolicy: 'linear',
				events: ['A', 'B'],
				configuration: { eventProperty: 'status', other: 1 },
			},
			{ mappings, methods, retryPolicies },
		)

		expect(selections).toEqual({
			selectedMapping: mappings[0],
			selectedMethod: methods[0],
			selectedRetryPolicy: retryPolicies[1],
			selectedEvent: 'A',
			configuration: { eventProperty: 'status', other: 1 },
			selectedEventProperty: { value: 'status', label: 'status' },
		})
	})

	it('returns only the selections the webhook sets, the mapping as null when unknown', () => {
		expect(storedSelections({}, { mappings, methods, retryPolicies })).toEqual({
			selectedMapping: null,
		})
	})

	it('falls back to POST and the first retry policy for values the options lack', () => {
		const selections = storedSelections(
			{ method: 'TRACE', retryPolicy: 'weird', events: [] },
			{ mappings, methods, retryPolicies },
		)

		expect(selections.selectedMethod).toBe(methods[1])
		expect(selections.selectedRetryPolicy).toBe(retryPolicies[0])
		expect('selectedEvent' in selections).toBe(false)
	})

	it('copies the configuration so editing the form leaves the stored one alone', () => {
		const stored = { eventProperty: 'x' }

		const selections = storedSelections(
			{ configuration: stored },
			{ mappings, methods, retryPolicies },
		)

		expect(selections.configuration).toEqual(stored)
		expect(selections.configuration).not.toBe(stored)
	})
})
