import type { TObject } from './object.types'

import { ObjectEntity } from './object'

/**
 * A sample object as stored: its metadata block without the timestamps.
 */
type TObjectSample = { '@self': Omit<TObject['@self'], 'created' | 'updated'> }

/**
 * The two sample objects, without their timestamps: one with every metadata field filled and one mostly empty.
 */
const OBJECT_FIXTURES: readonly TObjectSample[] = [
	{
		'@self': {
			id: '1234a1e5-b54d-43ad-abd1-4b5bff5fcd3f',
			name: 'Character Example',
			description: 'Character object description',
			uuid: 'uuid-1234a1e5-b54d-43ad-abd1-4b5bff5fcd3f',
			uri: 'https://example.com/character/1234a1e5-b54d-43ad-abd1-4b5bff5fcd3f',
			version: '1.0.0',
			register: 'Character Register',
			schema: 'character_schema',
			schemaVersion: '1.0.0',
			relations: JSON.stringify({ key: 'value' }),
			files: JSON.stringify({ key: 'value' }),
			folder: 'https://example.com/character/1234a1e5-b54d-43ad-abd1-4b5bff5fcd3f',
			textRepresentation: 'Character object description',
			locked: ['token1', 'token2'],
			owner: 'user1',
			authorization: [{ role: 'admin', permissions: ['read', 'write'] }],
			application: 'OpenRegister',
			organisation: 'Example Org',
			groups: null,
			validation: [{ status: 'valid', errors: [] }],
			deleted: null,
			geo: [{ lat: 52.3676, lon: 4.9041 }],
			retention: [{ period: '7y', reason: 'legal' }],
			size: '1024',
		},
	},
	{
		'@self': {
			id: '5678a1e5-b54d-43ad-abd1-4b5bff5fcd3f',
			name: 'Item Example',
			description: null,
			uuid: 'uuid-5678a1e5-b54d-43ad-abd1-4b5bff5fcd3f',
			uri: 'https://example.com/item/5678a1e5-b54d-43ad-abd1-4b5bff5fcd3f',
			version: null,
			register: 'Item Register',
			schema: 'item_schema',
			schemaVersion: null,
			relations: JSON.stringify({ key: 'value' }),
			files: JSON.stringify({ key: 'value' }),
			folder: 'https://example.com/item/5678a1e5-b54d-43ad-abd1-4b5bff5fcd3f',
			textRepresentation: null,
			locked: null,
			owner: 'user2',
			authorization: null,
			application: null,
			organisation: null,
			groups: null,
			validation: null,
			deleted: null,
			geo: null,
			retention: null,
			size: '512',
		},
	},
]

/**
 * Fresh deep copies of the sample objects, created and updated now, so a test that changes one does not change the next test's data.
 */
export function mockObjectData(): TObject[] {
	return OBJECT_FIXTURES.map((item) => ({
		'@self': {
			...JSON.parse(JSON.stringify(item['@self'])),
			created: new Date().toISOString(),
			updated: new Date().toISOString(),
		},
	}))
}

/**
 * The sample objects as ObjectEntity instances.
 *
 * @param data The objects to wrap; fresh copies of the samples by default.
 */
export function mockObject(data: TObject[] = mockObjectData()): TObject[] {
	return data.map((item) => new ObjectEntity(item))
}
