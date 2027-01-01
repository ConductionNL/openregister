/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-dashboard-read-can-carry-schema-ids-with-their-statistics-only
 */

import { joinDashboardSchemas } from './dashboardSchemaJoin.js'

const ten = {
	id: 10,
	uuid: 'u-10',
	slug: 'ten',
	title: 'Ten',
	properties: { a: { type: 'string' } },
}
const eleven = {
	id: 11,
	uuid: 'u-11',
	slug: 'eleven',
	title: 'Eleven',
	properties: {},
}
const statsOf = (total) => ({ objects: { total }, logs: { total: 0, size: 0 } })

describe('joinDashboardSchemas', () => {
	it('puts each schema back from the list with the entry statistics, as the full read sent it', () => {
		const lean = [
			{ id: 'totals', title: 'System Totals', stats: statsOf(5), schemas: [] },
			{
				id: 1,
				title: 'One',
				stats: statsOf(5),
				schemas: [
					{ id: 11, stats: statsOf(2) },
					{ id: 10, stats: statsOf(3) },
				],
			},
			{
				id: 'orphaned',
				title: 'Orphaned Items',
				stats: statsOf(0),
				schemas: [],
			},
		]

		expect(joinDashboardSchemas(lean, [ten, eleven])).toEqual([
			{ id: 'totals', title: 'System Totals', stats: statsOf(5), schemas: [] },
			{
				id: 1,
				title: 'One',
				stats: statsOf(5),
				schemas: [
					{ ...eleven, stats: statsOf(2) },
					{ ...ten, stats: statsOf(3) },
				],
			},
			{
				id: 'orphaned',
				title: 'Orphaned Items',
				stats: statsOf(0),
				schemas: [],
			},
		])
	})

	it('drops what the schema store adds to a list item', () => {
		const stored = { ...ten, '@self': { id: 10 }, showProperties: true }

		const [entry] = joinDashboardSchemas(
			[{ id: 1, schemas: [{ id: '10', stats: statsOf(1) }] }],
			[stored],
		)

		expect(entry.schemas[0]).toEqual({ ...ten, stats: statsOf(1) })
		expect(stored.showProperties).toBe(true)
	})

	it('answers null when an entry names a schema the list does not hold', () => {
		expect(
			joinDashboardSchemas(
				[{ id: 1, schemas: [{ id: 99, stats: statsOf(1) }] }],
				[ten],
			),
		).toBeNull()
	})

	it('answers null without a register or schema list', () => {
		expect(joinDashboardSchemas(undefined, [ten])).toBeNull()
		expect(joinDashboardSchemas([], null)).toBeNull()
	})

	it('keeps an entry without a schema list as it is', () => {
		const entry = { id: 3, title: 'No list' }

		expect(joinDashboardSchemas([entry], [ten])).toEqual([entry])
	})

	it('keeps a flagged register without schemas', () => {
		const flagged = {
			id: 2,
			title: 'Broken',
			error: 'conflict',
			stats: [],
			schemas: [],
		}

		expect(joinDashboardSchemas([flagged], [])).toEqual([flagged])
	})
})

describe('joinDashboardSchemas characterisation (unit split)', () => {
	it('keeps entries without a schema list, including null ones', () => {
		const plain = { id: 1, title: 'Plain' }
		expect(joinDashboardSchemas([null, plain], [ten])).toEqual([null, plain])
	})

	it('answers null when a later entry names an unknown schema', () => {
		const registers = [
			{ id: 1, schemas: [{ id: 10, stats: statsOf(1) }] },
			{ id: 2, schemas: [{ id: 99, stats: statsOf(2) }] },
		]
		expect(joinDashboardSchemas(registers, [ten, eleven])).toBeNull()
	})

	it('ignores list schemas without an id', () => {
		const registers = [{ id: 1, schemas: [{ id: 11, stats: statsOf(3) }] }]
		const joined = joinDashboardSchemas(registers, [{ title: 'No id' }, eleven])
		expect(joined[0].schemas[0]).toEqual({ ...eleven, stats: statsOf(3) })
	})
})
