import type { TOrganisation } from './organisation.types'

import { Organisation } from './organisation'

/**
 * The three sample organisations, without their timestamps: a default one, a company and a team.
 */
const ORGANISATION_FIXTURES: readonly TOrganisation[] = [
	{
		id: 1,
		uuid: '123e4567-e89b-12d3-a456-426614174000',
		name: 'Default Organisation',
		description:
			'Default organisation for users without specific organisation membership',
		users: ['alice', 'bob', 'charlie'],
		isDefault: true,
		owner: 'system',
	},
	{
		id: 2,
		uuid: '456e7890-e89b-12d3-a456-426614174001',
		name: 'ACME Corporation',
		description: 'Main corporate organisation for ACME Inc.',
		users: ['alice', 'diana'],
		isDefault: false,
		owner: 'alice',
	},
	{
		id: 3,
		uuid: '789e0123-e89b-12d3-a456-426614174002',
		name: 'Tech Startup',
		description: 'Innovation and development team organisation',
		users: ['bob', 'eve'],
		isDefault: false,
		owner: 'bob',
	},
]

/**
 * Fresh copies of the sample organisations, created and updated now, so a test that changes one does not change the next test's data.
 */
export function mockOrganisationData(): TOrganisation[] {
	return ORGANISATION_FIXTURES.map((item) => ({
		...item,
		users: item.users?.slice(),
		created: new Date().toISOString(),
		updated: new Date().toISOString(),
	}))
}

/**
 * The sample organisations as Organisation entities.
 *
 * @param data The organisations to wrap; fresh copies of the samples by default.
 */
export function mockOrganisation(
	data: TOrganisation[] = mockOrganisationData(),
): Organisation[] {
	return data.map((item) => new Organisation(item))
}
