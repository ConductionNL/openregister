import type { TSchema } from './schema.types'

import { Schema } from './schema'

/**
 * The two sample schemas, without their timestamps: characters and items, each with its properties and stats.
 */
const SCHEMA_FIXTURES: readonly Omit<TSchema, 'created' | 'updated'>[] = [
	{
		id: '5678a1e5-b54d-43ad-abd1-4b5bff5fcd3f',
		title: 'Character Schema',
		description: 'Defines the structure for character data',
		summary: 'Character Schema',
		required: ['name'],
		properties: {
			name: { type: 'string' },
			description: { type: 'string' },
		},
		version: '1.0.0',
		archive: {},
		slug: 'character-schema',
		hardValidation: false,
		maxDepth: 2,
		stats: {
			objects: {
				total: 10,
				size: 2048,
				invalid: 1,
				deleted: 0,
				locked: 0,
			},
			logs: { total: 2, size: 512 },
			files: { total: 1, size: 128 },
		},
	},
	{
		id: '9012a1e5-b54d-43ad-abd1-4b5bff5fcd3f',
		title: 'Item Schema',
		description: 'Defines the structure for item data',
		summary: 'Item Schema',
		required: ['name', 'value'],
		properties: {
			name: { type: 'string' },
			value: { type: 'number' },
		},
		version: '1.1.0',
		archive: {},
		slug: 'item-schema',
		hardValidation: true,
		maxDepth: 1,
		stats: {
			objects: {
				total: 5,
				size: 1024,
				invalid: 0,
				deleted: 0,
				locked: 0,
			},
			logs: { total: 1, size: 256 },
			files: { total: 0, size: 0 },
		},
	},
]

/**
 * Fresh deep copies of the sample schemas, updated and created now, so a test that changes one does not change the next test's data.
 */
export function mockSchemaData(): TSchema[] {
	return SCHEMA_FIXTURES.map((item) => ({
		...JSON.parse(JSON.stringify(item)),
		updated: new Date().toISOString(),
		created: new Date().toISOString(),
	}))
}

/**
 * The sample schemas as Schema entities.
 *
 * @param data The schemas to wrap; fresh copies of the samples by default.
 */
export function mockSchema(data: TSchema[] = mockSchemaData()): TSchema[] {
	return data.map((item) => new Schema(item))
}
