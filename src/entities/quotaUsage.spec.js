/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The quota and usage validation schemas: every resource optional, a quota
 * may be null (unlimited), a usage is a number.
 *
 * @spec exclude Unit test of entity validation schemas.
 */

import { QUOTA_SCHEMA, USAGE_SCHEMA } from './quotaUsage.js'

describe('QUOTA_SCHEMA', () => {
	it('accepts numbers and null for any resource, and a missing block', () => {
		expect(QUOTA_SCHEMA.safeParse({ storage: 10, users: null }).success).toBe(
			true,
		)
		expect(QUOTA_SCHEMA.safeParse({}).success).toBe(true)
		expect(QUOTA_SCHEMA.safeParse(undefined).success).toBe(true)
	})

	it('refuses a resource that is not a number or null', () => {
		expect(QUOTA_SCHEMA.safeParse({ storage: '10' }).success).toBe(false)
		expect(QUOTA_SCHEMA.safeParse({ groups: true }).success).toBe(false)
	})

	it('covers the five resources and strips any other field', () => {
		const parsed = QUOTA_SCHEMA.parse({
			storage: 1,
			bandwidth: 2,
			requests: 3,
			users: 4,
			groups: 5,
			objects: 6,
		})

		expect(parsed).toEqual({
			storage: 1,
			bandwidth: 2,
			requests: 3,
			users: 4,
			groups: 5,
		})
	})
})

describe('USAGE_SCHEMA', () => {
	it('accepts numbers, and refuses null because usage is always counted', () => {
		expect(USAGE_SCHEMA.safeParse({ storage: 0, requests: 12 }).success).toBe(
			true,
		)
		expect(USAGE_SCHEMA.safeParse({ storage: null }).success).toBe(false)
		expect(USAGE_SCHEMA.safeParse({ users: 'many' }).success).toBe(false)
	})
})
