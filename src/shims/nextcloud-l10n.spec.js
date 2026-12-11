/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The @nextcloud/l10n build shim: a plain translate() call is answered once per catalogue.
 *
 * @spec exclude Unit test of a build shim over a third-party package.
 */

const mockTranslate = jest.fn((app, text) => `[${app}] ${globalThis._oc_l10n_registry_translations?.[app]?.[text] ?? text}`)

jest.mock('@nextcloud/l10n-actual', () => ({
	translate: (...args) => mockTranslate(...args),
	getLanguage: () => 'nl',
}), { virtual: true })

import { getLanguage, MAX_REMEMBERED, t, translate } from './nextcloud-l10n.js'

describe('nextcloud-l10n shim', () => {
	beforeEach(() => {
		mockTranslate.mockClear()
		globalThis._oc_l10n_registry_translations = { openregister: { Objects: 'Objecten' } }
	})

	it('answers a plain call once per catalogue, through the package', () => {
		expect(translate('openregister', 'Objects')).toBe('[openregister] Objecten')
		expect(t('openregister', 'Objects')).toBe('[openregister] Objecten')
		expect(translate('openregister', 'Objects')).toBe('[openregister] Objecten')
		expect(mockTranslate).toHaveBeenCalledTimes(1)
		expect(mockTranslate).toHaveBeenCalledWith('openregister', 'Objects')
	})

	it('asks again once the app registers translations (a new catalogue object)', () => {
		expect(translate('openregister', 'Schemas')).toBe('[openregister] Schemas')
		globalThis._oc_l10n_registry_translations.openregister = {
			...globalThis._oc_l10n_registry_translations.openregister,
			Schemas: 'Schema\'s',
		}
		expect(translate('openregister', 'Schemas')).toBe('[openregister] Schema\'s')
		expect(mockTranslate).toHaveBeenCalledTimes(2)
	})

	it('keeps the answers of each app apart', () => {
		globalThis._oc_l10n_registry_translations['nextcloud-vue'] = { Objects: 'Items' }
		expect(translate('openregister', 'Objects')).toBe('[openregister] Objecten')
		expect(translate('nextcloud-vue', 'Objects')).toBe('[nextcloud-vue] Items')
	})

	it('sends every call with placeholders, a number or options to the package', () => {
		translate('openregister', 'Objects', { count: 1 })
		translate('openregister', 'Objects', { count: 1 })
		translate('openregister', 'Objects', undefined, 2)
		translate('openregister', 'Objects', undefined, undefined, { escape: false })
		expect(mockTranslate).toHaveBeenCalledTimes(4)
	})

	it('remembers nothing for an app without a catalogue', () => {
		translate('unknown-app', 'Objects')
		translate('unknown-app', 'Objects')
		expect(mockTranslate).toHaveBeenCalledTimes(2)
	})

	it('stops remembering at the cap but still answers', () => {
		for (let i = 0; i < MAX_REMEMBERED + 5; i++) {
			translate('openregister', `label ${i}`)
		}
		mockTranslate.mockClear()
		expect(translate('openregister', 'label 0')).toBe('[openregister] label 0')
		expect(translate(`openregister`, `label ${MAX_REMEMBERED + 1}`)).toBe(`[openregister] label ${MAX_REMEMBERED + 1}`)
		expect(mockTranslate).toHaveBeenCalledTimes(1)
	})

	it('passes the rest of the package through', () => {
		expect(getLanguage()).toBe('nl')
	})
})
