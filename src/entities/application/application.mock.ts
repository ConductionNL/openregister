import type { TApplication } from './application.types'

import { Application } from './application'

/**
 * The two sample applications, without their timestamps: customer management and a product catalogue.
 */
const APPLICATION_FIXTURES: readonly TApplication[] = [
	{
		id: 1,
		uuid: '123e4567-e89b-12d3-a456-426614174000',
		name: 'Customer Management',
		description: 'Customer relationship management application',
		version: '1.0.0',
		organisation: 1,
		configurations: [1, 2],
		registers: [1, 2, 3],
		schemas: [1, 2, 3, 4],
		owner: 'admin',
		active: true,
	},
	{
		id: 2,
		uuid: '223e4567-e89b-12d3-a456-426614174001',
		name: 'Product Catalog',
		description: 'Product catalog and inventory management',
		version: '2.1.0',
		organisation: 1,
		configurations: [3],
		registers: [4, 5],
		schemas: [5, 6, 7],
		owner: 'admin',
		active: true,
	},
]

/**
 * Fresh copies of the sample applications, created and updated now, so a test that changes one does not change the next test's data.
 */
export function mockApplicationData(): TApplication[] {
	return APPLICATION_FIXTURES.map((item) => ({
		...item,
		configurations: item.configurations?.slice(),
		registers: item.registers?.slice(),
		schemas: item.schemas?.slice(),
		created: new Date().toISOString(),
		updated: new Date().toISOString(),
	}))
}

/**
 * The first sample application as an Application entity.
 */
export function mockApplication(): Application {
	return new Application(mockApplicationData()[0])
}
