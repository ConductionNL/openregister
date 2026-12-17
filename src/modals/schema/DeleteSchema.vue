<script setup>
import { translate as t } from '@nextcloud/l10n'
import {
	navigationStore,
	objectStore,
	registerStore,
	schemaStore,
} from '../../store/store.js'
</script>

<template>
	<ConfirmDialogFrame
		v-if="navigationStore.dialog === 'deleteSchema'"
		:name="t('openregister', 'Delete schema')"
		:success="success"
		:error="error"
		:loading="loading"
		:showConfirm="!success"
		:confirmDisabled="!canDelete"
		:closeLabel="
			success ? t('openregister', 'Close') : t('openregister', 'Cancel')
		"
		:confirmLabel="t('openregister', 'Delete')"
		@cancel="closeDialog"
		@confirm="deleteSchema()">
		<p v-if="!success && canDelete">
			{{ t('openregister', 'Are you sure you want to permanently delete') }}
			<b>{{ schemaStore.schemaItem?.title }}</b>?
			{{ t('openregister', 'This action cannot be undone.') }}
		</p>
		<p v-if="!success && !canDelete">
			{{
				t(
					'openregister',
					'This schema cannot be deleted while register {register} still holds its objects. Delete those objects first.',
					{ register: registerName },
				)
			}}
			{{ t('openregister', 'Objects: {count}', { count: objects.length }) }}
		</p>
	</ConfirmDialogFrame>
</template>

<script>
import ConfirmDialogFrame from '../shared/ConfirmDialogFrame.vue'
import {
	objectUsageGuard,
	refreshSchemaObjects,
} from '../../composables/objectUsageGuard.js'
import {
	confirmDialogState,
	settleConfirmRequest,
} from '../shared/confirmDialogState.js'

/**
 * The first register that holds the schema being deleted.
 *
 * @return {object|undefined} The register
 */
function registerHoldingSchema() {
	return registerStore.registerList.find(registerHolds)
}

/**
 * Whether a register holds the selected schema. The register list is read
 * with `_extend[]=schemas`, so `schemas` holds schema objects there and ids
 * elsewhere; both are matched, by id as a string.
 *
 * @param {object} reg The register
 * @return {boolean} True when the register lists the selected schema
 */
function registerHolds(reg) {
	const id = String(schemaStore.schemaItem.id)
	return (reg.schemas || []).some((schema) => String(schema?.id ?? schema) === id)
}

export default {
	name: 'DeleteSchema',
	components: {
		ConfirmDialogFrame,
	},

	mixins: [
		confirmDialogState(false),
		objectUsageGuard(() => navigationStore.dialog === 'deleteSchema'),
	],

	data() {
		return {
			objects: [],
			registerName: '',
		}
	},

	methods: {
		/**
		 * @spec exclude Modal data-load plumbing — counts objects referencing the schema before delete.
		 */
		async initDialog() {
			await registerStore.refreshRegisterList()
			if (!registerStore.registerList.length) {
				return
			}

			try {
				await this.countFromStats()
			} catch (err) {
				console.warn(
					'Could not load schema stats, falling back to individual register checks:',
					err,
				)
				await this.collectFromRegisters()
			}
		},

		/**
		 * Collect the schema's objects register by register, from every
		 * register that holds the schema.
		 *
		 * @spec exclude Modal data-load plumbing — counts objects referencing the schema before delete.
		 * @return {Promise<void>}
		 */
		async collectFromRegisters() {
			for (const reg of registerStore.registerList) {
				if (registerHolds(reg)) {
					await this.collectFromRegister(reg)
				}
			}
		},

		/**
		 * Count the schema's objects through the stats endpoint and name the
		 * first register that holds the schema. The objects are placeholders,
		 * only their number is shown.
		 *
		 * @spec exclude Modal data-load plumbing — counts objects referencing the schema before delete.
		 * @return {Promise<void>}
		 */
		async countFromStats() {
			const stats = await schemaStore.getSchemaStats(schemaStore.schemaItem.id)
			const totalObjects = stats.objects?.total || 0
			const register = totalObjects > 0 && registerHoldingSchema()
			if (register) {
				this.registerName = register.title
				this.objects = Array(totalObjects).fill({
					id: '...',
					name: 'Object',
				})
			}
		},

		/**
		 * Load the schema's objects in one register and keep them when there
		 * are any.
		 *
		 * @spec exclude Modal data-load plumbing — counts objects referencing the schema before delete.
		 * @param {object} reg The register
		 * @return {Promise<void>}
		 */
		async collectFromRegister(reg) {
			await refreshSchemaObjects(reg)
			if (objectStore.getCollection(objectStore.currentType).length) {
				this.objects.push(
					...objectStore.getCollection(objectStore.currentType),
				)
				this.registerName = reg.title
			}
		},

		/**
		 * @spec exclude Modal close plumbing — closes the dialog and resets state.
		 */
		closeDialog() {
			navigationStore.setDialog(false)
			clearTimeout(this.closeModalTimeout)
			this.success = false
			this.loading = false
			this.error = false
			this.objects = []
			this.registerName = ''
			this.isUpdated = false
		},

		/**
		 * @spec exclude Modal action plumbing — delegates deletion to schemaStore.deleteSchema.
		 */
		async deleteSchema() {
			this.loading = true

			settleConfirmRequest(
				this,
				{
					request: schemaStore.deleteSchema({ ...schemaStore.schemaItem }),
					failure: 'An error occurred while deleting the schema',
				},
			)
		},
	},
}
</script>
