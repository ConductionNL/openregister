/*!
 * The Flows page's Import flows and Export actions: declared in the manifest,
 * admin only, and backed by a handler CnAppRoot receives.
 *
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

jest.mock('@nextcloud/auth', () => ({
	getCurrentUser: () => null,
	getRequestToken: () => null,
	onRequestTokenUpdate: () => {},
}))
jest.mock('@nextcloud/initial-state', () => ({
	loadState: (app, key, fallback) => fallback,
}))
jest.mock('@nextcloud/dialogs', () => ({
	showError: jest.fn(),
	showSuccess: jest.fn(),
}))
jest.mock('../services/flowTransfer.js', () => ({
	exportFlows: jest.fn(),
	downloadJson: jest.fn(),
	exportFilename: (count) => `flows-${count}.json`,
}))
import fs from 'fs'
import path from 'path'
import customComponents, {
	exportSelectedFlows,
	IMPORT_FLOWS_MODAL,
	openFlowImport,
} from '../customComponents.js'
import pinia from '../pinia.js'
import { useNavigationStore } from '../store/modules/navigation.js'

const service = jest.requireMock('../services/flowTransfer.js')
const dialogs = jest.requireMock('@nextcloud/dialogs')
const manifest = JSON.parse(
	fs.readFileSync(path.resolve(__dirname, '..', 'manifest.json'), 'utf8'),
)
const page = manifest.pages.find((p) => p.id === 'flows')

beforeEach(() => jest.clearAllMocks())

describe('Flows page transfer actions', () => {
	it('declares Import flows and Export for administrators, with handlers that exist', () => {
		const importAction = page.config.headerActions.find(
			(a) => a.id === 'import-flows',
		)
		const exportAction = page.config.bulkActions.find(
			(a) => a.id === 'export-flows',
		)

		expect(importAction.adminOnly).toBe(true)
		expect(exportAction.adminOnly).toBe(true)
		expect(customComponents[importAction.handler]).toBe(openFlowImport)
		expect(customComponents[exportAction.handler]).toBe(exportSelectedFlows)
	})

	it('opens the import modal', () => {
		openFlowImport()

		expect(useNavigationStore(pinia).modal).toBe(IMPORT_FLOWS_MODAL)
	})

	it('exports the selection as one file', async () => {
		const document = { type: 'openregister.flows', flows: [{}, {}] }
		service.exportFlows.mockResolvedValue(document)

		await exportSelectedFlows({ selectedIds: ['a', 'b'], count: 2 })

		expect(service.exportFlows).toHaveBeenCalledWith(['a', 'b'])
		expect(service.downloadJson).toHaveBeenCalledWith(document, 'flows-2.json')
	})

	it('shows the server reason when the export is refused', async () => {
		service.exportFlows.mockRejectedValue({
			response: { data: { error: 'No such flow.' } },
		})

		await exportSelectedFlows({ selectedIds: ['a'] })

		expect(dialogs.showError).toHaveBeenCalledWith('No such flow.')
		expect(service.downloadJson).not.toHaveBeenCalled()
	})
})
