/*!
 * Function handlers the manifest names. main.js hands them to CnAppRoot as
 * `kind: 'handler'` entries of the v2 registry (ADR-036).
 *
 * CnIndexPage resolves a header action's `handler` string against this map.
 * Pages stay in `registry.js`; this file only holds handlers that no manifest
 * keyword can express.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import pinia from './pinia.js'
import {
	downloadJson,
	exportFilename,
	exportFlows,
} from './services/flowTransfer.js'
import { useNavigationStore } from './store/modules/navigation.js'
import { useObjectStore } from './store/modules/object.js'

/**
 * Where Add integration lands: integriq's overview, preset to OpenRegister, linking.
 */
export const INTEGRIQ_CONNECTIONS_PATH =
	'/apps/integriq/connections?app=openregister&link=1'

/**
 * The Connections page's Add integration header action.
 *
 * A connection row is integriq's, and a source is linked to it on integriq's
 * Connections overview (hydra connection-registry D9). `link=1` opens the
 * link-a-source dialog there, filtered to OpenRegister's connections.
 *
 * A function because a header action's `navigate` keyword only pushes a route
 * name inside this app's router, which cannot leave the app.
 *
 * @return {void}
 * @spec openspec/specs/app-connections/spec.md
 */
export function openIntegriqConnections() {
	window.location.assign(generateUrl(INTEGRIQ_CONNECTIONS_PATH))
}

/**
 * The dialog the Connections page's "Daily report by e-mail" action opens.
 */
export const CONNECTION_REPORT_DIALOG = 'connectionReport'

/**
 * The Connections page's Daily report by e-mail header action.
 *
 * Opens ConnectionReportDialog, which Dialogs.vue renders while the navigation
 * store names it as the active dialog.
 *
 * @return {void}
 * @spec openspec/specs/scheduled-report-jobs/spec.md
 */
export function openConnectionReportDialog() {
	useNavigationStore(pinia).setDialog(CONNECTION_REPORT_DIALOG)
}

/**
 * The modal the Flows page's Import flows action opens.
 */
export const IMPORT_FLOWS_MODAL = 'importFlows'

/**
 * The Flows page's Import flows header action: opens ImportFlows.
 *
 * @return {void}
 * @spec openspec/specs/flow-portability/spec.md#requirement-an-administrator-imports-flows-after-a-preview
 */
export function openFlowImport() {
	useNavigationStore(pinia).setModal(IMPORT_FLOWS_MODAL)
}

/**
 * The Flows page's Export bulk action: downloads the selected flows as one file.
 *
 * @param {{selectedIds: Array<string>}} scope The selection.
 * @return {Promise<void>}
 * @spec openspec/specs/flow-portability/spec.md#requirement-an-administrator-exports-flows-through-the-api
 */
export async function exportSelectedFlows(scope) {
	const ids = scope?.selectedIds ?? []
	if (ids.length === 0) {
		return
	}

	const { showError } = await import('@nextcloud/dialogs')
	try {
		const document = await exportFlows(ids)
		downloadJson(document, exportFilename(document.flows?.length ?? ids.length))
	} catch (error) {
		showError(exportFailureMessage(error))
	}
}

/**
 * The message shown when an export fails: the server's own error, or a generic one.
 *
 * @param {Error} error The failed request's error.
 * @return {string} The message.
 * @spec openspec/specs/flow-portability/spec.md#requirement-an-administrator-exports-flows-through-the-api
 */
function exportFailureMessage(error) {
	return (
		error?.response?.data?.error
		|| t('openregister', 'The flows could not be exported.')
	)
}

/**
 * The tables page's Migrate bulk action: opens the migration modal for the selection.
 *
 * @param {{selectedIds: Array<string>}} scope The selection.
 * @return {void}
 * @spec openspec/specs/entity-management-modals/spec.md
 */
export function openBulkMigrate(scope) {
	if (stageSelection(scope)) {
		useNavigationStore(pinia).setModal('migrationObject')
	}
}

/**
 * The tables page's Validate bulk action: opens the mass-validate dialog for the selection.
 *
 * @param {{selectedIds: Array<string>}} scope The selection.
 * @return {void}
 * @spec openspec/specs/entity-management-modals/spec.md
 */
export function openBulkValidate(scope) {
	if (stageSelection(scope)) {
		useNavigationStore(pinia).setDialog('massValidateObjects')
	}
}

/**
 * Hand a bulk action's selection to the object store, where the OpenRegister
 * modals read it.
 *
 * @param {{selectedIds: Array<string>}} scope The selection.
 * @return {boolean} Whether anything was selected.
 * @spec openspec/specs/entity-management-modals/spec.md
 */
function stageSelection(scope) {
	const ids = scope?.selectedIds ?? []
	if (ids.length === 0) {
		return false
	}
	useObjectStore(pinia).setSelectedObjects(ids)
	return true
}

export default {
	openIntegriqConnections,
	openConnectionReportDialog,
	openFlowImport,
	exportSelectedFlows,
	openBulkMigrate,
	openBulkValidate,
}
