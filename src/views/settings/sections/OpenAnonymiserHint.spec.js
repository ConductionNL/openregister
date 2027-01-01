/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import OpenAnonymiserHint from './OpenAnonymiserHint.vue'

jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))

describe('OpenAnonymiserHint', () => {
	it('states the reason as a status and links to the install page in a new tab', () => {
		const wrapper = mount(OpenAnonymiserHint, {
			props: {
				hint: 'The ExApp is not installed.',
				installLink: '/settings/apps/tools/openanonymiser',
			},
		})
		const p = wrapper.find('p')
		expect(p.attributes('role')).toBe('status')
		expect(p.text()).toBe('The ExApp is not installed. Install OpenAnonymiser')
		const link = wrapper.find('a')
		expect(link.attributes()).toMatchObject({
			href: '/settings/apps/tools/openanonymiser',
			target: '_blank',
			rel: 'noopener noreferrer',
		})
	})
})
