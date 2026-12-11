<template>
	<!-- Placeholder div -->
	<div>
		<AuditTrailDetails v-if="navigationStore.dialog === 'auditTrailDetails'" />
		<AuditTrailChanges v-if="navigationStore.dialog === 'auditTrailChanges'" />
		<ClearAuditTrails v-if="navigationStore.dialog === 'clearAuditTrails'" />
		<DeleteApplication v-if="navigationStore.dialog === 'deleteApplication'" />
		<BulkTranslateDialog
			v-if="navigationStore.dialog === 'bulkTranslate' && bulkTranslate"
			:open="true"
			:uuid="bulkTranslate.uuid"
			:languages="bulkTranslate.languages"
			@translated="onTranslated"
			@close="closeBulkTranslate" />
		<ConnectionReportDialog
			v-if="navigationStore.dialog === 'connectionReport'" />
	</div>
</template>

<script setup>
import { computed, defineAsyncComponent } from 'vue'
import { navigationStore } from '../store/store.js'

defineOptions({ name: 'Dialogs' })

// Every dialog here is mounted only while its navigation key is set and loads
// as its own chunk when first opened (as Modals.vue does). Imported
// statically, every OpenRegister page evaluated all six with their
// dependencies (CnDialog, the audit-trail value renderers, the translate and
// connection-report dialogs) and inserted their styles at boot, while closed.
const DeleteApplication = defineAsyncComponent(() => import('../modals/application/DeleteApplication.vue'))
const AuditTrailChanges = defineAsyncComponent(() => import('../modals/logs/AuditTrailChanges.vue'))
const AuditTrailDetails = defineAsyncComponent(() => import('../modals/logs/AuditTrailDetails.vue'))
const ClearAuditTrails = defineAsyncComponent(() => import('../modals/logs/ClearAuditTrails.vue'))
const ConnectionReportDialog = defineAsyncComponent(() => import('./connections/ConnectionReportDialog.vue'))
const BulkTranslateDialog = defineAsyncComponent(() => import('./i18n/BulkTranslateDialog.vue'))

/**
 * What the object page handed the Translate dialog: the object's uuid, the
 * register's languages and the callback that saves the answer.
 *
 * @spec openspec/changes/ai-translation-with-a-glossary/tasks.md
 */
const bulkTranslate = computed(() => {
	const data = navigationStore.transferData
	return data && typeof data.uuid === 'string' && Array.isArray(data.languages) ? data : null
})

/**
 * Hand the answer to the object page, which saves it on the object.
 *
 * @param {object} result The bulk-translate answer.
 * @return {Promise<void>}
 * @spec openspec/changes/ai-translation-with-a-glossary/tasks.md
 */
async function onTranslated(result) {
	await bulkTranslate.value?.onTranslated?.(result)
}

/**
 * Close the Translate dialog and drop what was handed to it.
 *
 * @return {void}
 * @spec exclude dialog close handler, UI plumbing
 */
function closeBulkTranslate() {
	navigationStore.setDialog(false)
	navigationStore.clearTransferData()
}
</script>
