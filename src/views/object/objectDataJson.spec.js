/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

import { objectDataJson } from './objectDataJson.js'

describe("the Data tab prints the record's own data", () => {
	it('🔴 prints the top-level properties the object API answers, without @self', () => {
		const item = {
			id: 'u1',
			title: 'Case 1',
			note: 'n 1',
			'@self': { id: 'u1', register: '28' },
		}

		expect(JSON.parse(objectDataJson(item))).toEqual({
			id: 'u1',
			title: 'Case 1',
			note: 'n 1',
		})
	})

	it('prints an item that carries its data under object (older shape) from there', () => {
		expect(
			JSON.parse(objectDataJson({ object: { title: 'Old' }, '@self': {} })),
		).toEqual({ title: 'Old' })
	})

	it('prints nothing without an item', () => {
		expect(objectDataJson(false)).toBe('')
		expect(objectDataJson(null)).toBe('')
	})
})
