/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { collectivesIntegration } from './collectives.js'

describe('collectivesIntegration', () => {
	it('registers the Knowledge integration against the Collectives app', () => {
		expect(collectivesIntegration).toMatchObject({
			id: 'collectives',
			label: 'Knowledge',
			requiredApp: 'collectives',
			group: 'docs',
			storage: 'link-table',
			referenceType: 'collectives',
		})
	})

	it('uses the id as its reference type so a schema reference property finds it', () => {
		expect(collectivesIntegration.referenceType).toBe(collectivesIntegration.id)
	})
})
