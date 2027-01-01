/*!
 * The dialogs a manifest page opens by name are registered as modal entries.
 *
 * @spec openspec/specs/public-access-links/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import modalEntries from './modalEntries.js'

describe('modal registry entries', () => {
	it('registers the access-links dialog as a modal, which a row action opens by name', () => {
		expect(modalEntries.FileAccessLinksModal.kind).toBe('modal')
		expect(typeof modalEntries.FileAccessLinksModal.component).toBe('object')
	})

	it('registers only modals', () => {
		for (const entry of Object.values(modalEntries)) {
			expect(entry.kind).toBe('modal')
		}
	})
})
