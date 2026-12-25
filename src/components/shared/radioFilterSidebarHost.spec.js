/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { radioFilterSidebarHost } from './radioFilterSidebarHost.js'

jest.mock('@nextcloud/l10n', () => ({ t: (app, text) => 'T:' + text }))

describe('radioFilterSidebarHost', () => {
	it('takes the search text, empty by default, and translates with t', () => {
		expect(radioFilterSidebarHost.props.search).toEqual({
			type: String,
			default: '',
		})
		expect(radioFilterSidebarHost.methods.t('openregister', 'Status')).toBe(
			'T:Status',
		)
	})
})
