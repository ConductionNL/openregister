/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { inheritedProperties } from './inheritedProperties.js'

jest.mock('../../store/store.js', () => ({
	schemaStore: {
		schemaList: [
			{
				id: 1,
				uuid: 'u-base',
				properties: {
					title: { type: 'string' },
					status: { type: 'string' },
				},
			},
			{
				id: 2,
				uuid: 'u-dated',
				properties: {
					date: { type: 'string', format: 'date' },
					status: { type: 'integer' },
				},
			},
			{ id: 3, uuid: 'u-empty' },
		],
	},
}))

describe('inheritedProperties', () => {
	it('is empty for a schema without parents, or without a schema', () => {
		expect(inheritedProperties({ properties: {} })).toEqual({})
		expect(inheritedProperties(null)).toEqual({})
	})

	it('collects the properties of every parent, a later parent winning a shared name', () => {
		expect(inheritedProperties({ allOf: [1, 'u-dated'] })).toEqual({
			title: { type: 'string' },
			status: { type: 'integer' },
			date: { type: 'string', format: 'date' },
		})
	})

	it('finds a parent by an object reference or a numeric string id', () => {
		expect(Object.keys(inheritedProperties({ allOf: [{ id: 2 }] }))).toEqual([
			'date',
			'status',
		])
		expect(Object.keys(inheritedProperties({ allOf: ['1'] }))).toEqual([
			'title',
			'status',
		])
	})

	it('skips a parent it cannot find or that has no properties', () => {
		expect(inheritedProperties({ allOf: [99, 3] })).toEqual({})
	})
})
