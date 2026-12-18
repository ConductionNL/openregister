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
		v-if="navigationStore.modal === 'deleteSchemaProperty'"
		:name="t('openregister', 'Delete schema property')"
		size="small"
		:loading="loading"
		:cancelDisabled="loading"
		:closeLabel="
			success !== null
				? t('openregister', 'Close')
				: t('openregister', 'Cancel')
		"
		:confirmLabel="t('openregister', 'Delete')"
		:showConfirm="success === null"
		:confirmDisabled="!canDelete"
		@cancel="closeModal"
		@confirm="deleteProperty()">
		<div v-if="success !== null || error">
			<NcNoteCard v-if="success" type="success">
				<p>
					{{ t('openregister', 'Schema property successfully deleted') }}
				</p>
			</NcNoteCard>
			<NcNoteCard v-if="!success" type="error">
				<p>
					{{
						t(
							'openregister',
							'An error occurred while deleting the schema property',
						)
					}}
				</p>
			</NcNoteCard>
			<NcNoteCard v-if="error" type="error">
				<p>{{ error }}</p>
			</NcNoteCard>
		</div>

		<p v-if="success === null">
			{{ t('openregister', 'Are you sure you want to permanently delete') }}
			<b>{{
				schemaStore.schemaItem.properties[schemaStore.schemaPropertyKey]
					?.title
			}}</b>? {{ t('openregister', 'This action cannot be undone.') }}
		</p>
		<NcNoteCard v-if="!canDelete" type="warning">
			<p>
				{{
					t(
						'openregister',
						'Several objects will become unavailable because they use this property.',
					)
				}}
			</p>
		</NcNoteCard>
		<template #confirmIcon>
			<Delete :size="20" />
		</template>
	</ConfirmDialogFrame>
</template>

<script>
import { NcNoteCard } from '@nextcloud/vue'
import Delete from 'vue-material-design-icons/Delete.vue'
import ConfirmDialogFrame from '../shared/ConfirmDialogFrame.vue'
import {
	objectUsageGuard,
	refreshSchemaObjects,
} from '../../composables/objectUsageGuard.js'

export default {
	name: 'DeleteSchemaProperty',
	components: { ConfirmDialogFrame, NcNoteCard, Delete },

	mixins: [
		objectUsageGuard(() => navigationStore.modal === 'deleteSchemaProperty'),
	],

	data() {
		return {
			loading: false,
			success: null,
			error: false,
			closeModalTimeout: null,
			objects: [],
		}
	},

	methods: {
		/**
		 * @spec exclude Scans registers/objects for usage of the property to populate the warning list; UI form-loading plumbing.
		 */
		async initDialog() {
			await registerStore.refreshRegisterList()
			if (registerStore.registerList.length === 0) {
				return
			}

			for (const reg of registerStore.registerList) {
				if (
					reg.schemas.some(
						(regSchema) => regSchema.id === schemaStore.schemaItem.id,
					)
				) {
					await this.collectPropertyUsers(reg)
				}
			}
		},

		/**
		 * Load the schema's objects in one register and keep those that carry
		 * a value for the property.
		 *
		 * @spec exclude Scans registers/objects for usage of the property to populate the warning list; UI form-loading plumbing.
		 * @param {object} reg The register
		 * @return {Promise<void>}
		 */
		async collectPropertyUsers(reg) {
			await refreshSchemaObjects(reg)
			if (!objectStore.getCollection(objectStore.currentType).length) {
				return
			}
			for (const obj of objectStore.getCollection(objectStore.currentType)) {
				if (obj[schemaStore.schemaPropertyKey]) {
					this.objects.push(obj)
				}
			}
		},

		/**
		 * @spec exclude Modal close handler resetting navigationStore.modal and local state; UI plumbing.
		 */
		closeModal() {
			navigationStore.setModal(null)
			schemaStore.setSchemaPropertyKey(null)
			clearTimeout(this.closeModalTimeout)
			this.success = null
			this.error = false
			this.objects = []
			this.isUpdated = false
		},

		/**
		 * @spec exclude Delete-confirm handler removing the property and delegating to schemaStore.saveSchema; entity mutation lives in the store, this is modal orchestration plumbing.
		 */
		deleteProperty() {
			this.loading = true

			const schemaItemClone = { ...schemaStore.schemaItem }

			delete schemaItemClone.properties[schemaStore.schemaPropertyKey]

			const newSchemaItem = {
				...schemaItemClone,
				required: schemaItemClone.required.filter(
					(requiredProp) => requiredProp !== schemaStore.schemaPropertyKey,
				),
			}

			schemaStore
				.saveSchema(newSchemaItem)
				.then(({ response }) => {
					this.loading = false
					this.success = response.ok

					this.closeModalTimeout = setTimeout(this.closeModal, 2000)
				})
				.catch((err) => {
					this.error = err
					this.loading = false
				})
		},
	},
}
</script>

<style>
.modal__content {
	margin: var(--OC-margin-50);
	text-align: center;
}

.schemaDetailsContainer {
	margin-block-start: var(--OC-margin-20);
	margin-inline-start: var(--OC-margin-20);
	margin-inline-end: var(--OC-margin-20);
}

.success {
	color: green;
}
</style>
