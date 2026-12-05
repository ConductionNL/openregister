/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the Tables page hands CnIndexPage's built-in bulk edit.
 *
 * @spec openspec/changes/tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
 */
import { tableBulkEdit, tableListQuery } from './tableBulkEdit.js'

describe('tableBulkEdit', () => {
	it('offers the writable scalar properties of the schema, in its order', () => {
		const schema = {
			properties: {
				titel: { type: 'string', order: 2 },
				prioriteit: { type: 'string', enum: ['laag', 'hoog'], order: 1 },
				aantal: { type: 'integer', order: 3 },
				actief: { type: 'boolean', order: 4 },
				nummer: { type: 'string', readOnly: true },
				bijlagen: { type: 'array', items: { type: 'string' } },
				adres: { type: 'object' },
				verborgen: { type: 'string', visible: false },
			},
		}

		expect(tableBulkEdit(schema)).toEqual({ fields: ['prioriteit', 'titel', 'aantal', 'actief'] })
	})

	it('offers nothing without a schema or writable property', () => {
		expect(tableBulkEdit(null)).toBeNull()
		expect(tableBulkEdit({ properties: { nummer: { type: 'string', readOnly: true } } })).toBeNull()
	})
})

describe('tableListQuery', () => {
	it('flattens the filters and keeps search and sort, without register, schema or paging', () => {
		const query = tableListQuery({
			register: 4,
			schema: 21,
			_limit: 25,
			_page: 3,
			_extend: ['@self.schema'],
			_search: 'park',
			_order: { titel: 'asc' },
			filters: { status: ['open'], wijk: [], prioriteit: 'hoog' },
		})

		expect(query).toEqual({ _search: 'park', _order: { titel: 'asc' }, status: ['open'], prioriteit: 'hoog' })
	})

	it('answers an empty query for no parameters', () => {
		expect(tableListQuery(undefined)).toEqual({})
	})
})
