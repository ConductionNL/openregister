/*!
 * The plain parts of a query console request.
 *
 * @spec openspec/specs/admin-query-console/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import {
	downloadName,
	failureMessage,
	messageOf,
	parseVariables,
} from './queryConsoleRequest.js'

describe('queryConsoleRequest', () => {
	it('reads the variables as a JSON object, empty text as none, anything else as invalid', () => {
		expect(parseVariables(' {"a": 1} ')).toEqual({ a: 1 })
		expect(parseVariables('  ')).toEqual({})
		expect(parseVariables('null')).toBeNull()
		expect(parseVariables('[1]')).toBeNull()
		expect(parseVariables('3')).toBeNull()
		expect(parseVariables('{')).toBeNull()
	})

	it('takes the first GraphQL error, else the message or error of a body', () => {
		expect(
			messageOf({
				errors: [{ message: 'A' }, { message: 'B' }],
				message: 'C',
			}),
		).toBe('A')
		expect(messageOf({ errors: [], message: 'C' })).toBe('C')
		expect(messageOf({ error: 'E' })).toBe('E')
		expect(messageOf(null)).toBe('')
	})

	it('names a download as the server did, else query.<format>', () => {
		expect(
			downloadName(
				{ headers: { 'content-disposition': 'attachment; filename=q.csv' } },
				'csv',
			),
		).toBe('q.csv')
		expect(
			downloadName(
				{ headers: { 'content-disposition': 'attachment' } },
				'csv',
			),
		).toBe('query.csv')
		expect(downloadName({}, 'json')).toBe('query.json')
	})

	it('reads the failure message from a body, a blob body or the failure itself', async () => {
		expect(
			await failureMessage({
				response: { data: { message: 'M' } },
				message: 'F',
			}),
		).toBe('M')
		const blob = { text: () => Promise.resolve('{"error": "B"}') }
		expect(
			await failureMessage({ response: { data: blob }, message: 'F' }),
		).toBe('B')
		const html = { text: () => Promise.resolve('<html>') }
		expect(
			await failureMessage({ response: { data: html }, message: 'F' }),
		).toBe('F')
		expect(await failureMessage(new Error('Network Error'))).toBe(
			'Network Error',
		)
		expect(await failureMessage(undefined)).toBe('')
	})
})
