import type { TRegister } from './register.types'

/**
 * @spec openspec/specs/mock-registers/spec.md#requirement-brp-mock-register-basisregistratie-personen
 */
import { Register } from './register'

/**
 * The two sample registers, without their timestamps: characters and items, each with its stats.
 */
const REGISTER_FIXTURES: readonly Omit<TRegister, 'created' | 'updated'>[] = [
	{
		id: '1234a1e5-b54d-43ad-abd1-4b5bff5fcd3f',
		title: 'Character Register',
		description: 'Stores character data for the game',
		schemas: ['5678a1e5-b54d-43ad-abd1-4b5bff5fcd3f'],
		source: '1',
		databaseId: 'db1-a1e5-b54d-43ad-abd1-4b5bff5fcd3f',
		tablePrefix: 'character_',
		slug: 'character-register',
		stats: {
			objects: {
				total: 20,
				size: 4096,
				invalid: 2,
				deleted: 1,
				locked: 0,
			},
			logs: { total: 3, size: 1024 },
			files: { total: 2, size: 256 },
		},
	},
	{
		id: '5678a1e5-b54d-43ad-abd1-4b5bff5fcd3f',
		title: 'Item Register',
		description: 'Stores item data for the game',
		schemas: ['9012a1e5-b54d-43ad-abd1-4b5bff5fcd3f'],
		source: '1',
		databaseId: 'db2-a1e5-b54d-43ad-abd1-4b5bff5fcd3f',
		tablePrefix: 'item_',
		slug: 'item-register',
		stats: {
			objects: {
				total: 8,
				size: 2048,
				invalid: 0,
				deleted: 0,
				locked: 0,
			},
			logs: { total: 1, size: 512 },
			files: { total: 1, size: 64 },
		},
	},
]

/**
 * Fresh copies of the sample registers, created and updated now, so a test that changes one does not change the next test's data.
 */
export function mockRegisterData(): TRegister[] {
	return REGISTER_FIXTURES.map((item) => ({
		...item,
		schemas: item.schemas?.slice(),
		created: new Date().toISOString(),
		updated: new Date().toISOString(),
		stats: item.stats && JSON.parse(JSON.stringify(item.stats)),
	}))
}

/**
 * The sample registers as Register entities.
 *
 * @param data The registers to wrap; fresh copies of the samples by default.
 */
export function mockRegister(data: TRegister[] = mockRegisterData()): TRegister[] {
	return data.map((item) => new Register(item))
}
