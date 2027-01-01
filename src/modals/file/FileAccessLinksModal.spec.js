/*!
 * Sharing a file by link: the file subject the modal names.
 *
 * @spec openspec/specs/public-access-links/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import FileAccessLinksModal from './FileAccessLinksModal.vue'

jest.mock('@nextcloud/vue', () => ({
	__esModule: true,
	NcAppContent: {},
	NcEmptyContent: {},
	NcLoadingIcon: {},
	NcModal: {},
}))
jest.mock('@nextcloud/dialogs', () => ({
	showError: jest.fn(),
	showSuccess: jest.fn(),
}))
jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), post: jest.fn() },
}))
jest.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))

describe('FileAccessLinksModal', () => {
	it('names the file as <object uuid>/<file id>', () => {
		const subject = FileAccessLinksModal.computed.fileSubject.call({
			file: { id: 42, objectUuid: 'obj-1' },
		})

		expect(subject).toBe('obj-1/42')
	})
})
