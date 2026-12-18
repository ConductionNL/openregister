<script setup>
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { navigationStore, objectStore } from '../../store/store.js'
</script>

<template>
	<SelectedObjectsDialogFrame
		:name="
			n(
				'openregister',
				'Delete {count} object',
				'Delete {count} objects',
				selectedObjects.length,
				{ count: selectedObjects.length },
			)
		"
		stepClass="delete-step"
		:title="t('openregister', 'Confirm object deletion')"
		:objects="selectedObjects"
		:emptyDescription="
			t('openregister', 'No objects are currently selected for deletion.')
		"
		:success="success"
		:successText="successText"
		:error="error"
		:loading="loading"
		:actionLabel="t('openregister', 'Delete')"
		actionVariant="error"
		@close="closeDialog"
		@remove="removeObject"
		@submit="deleteObject()">
		<template #intro>
			{{
				t(
					'openregister',
					"Review the selected objects below. You can remove any objects you don't want to delete by clicking the remove button.",
				)
			}}<br /><br />
			{{ t('openregister', 'Objects will be soft deleted and moved to the') }}
			<a href="#" class="deleted-link" @click.prevent="navigateToDeleted">{{
				t('openregister', 'deleted objects section')
			}}</a>.
			{{
				t(
					'openregister',
					"They will be retained according to their schema's configured retention period and automatically permanently deleted when the retention period expires. The retention period is configurable per schema and can be found in the schema's settings.",
				)
			}}
		</template>
		<template #actionIcon>
			<TrashCanOutline :size="20" />
		</template>
	</SelectedObjectsDialogFrame>
</template>

<script>
import TrashCanOutline from 'vue-material-design-icons/TrashCanOutline.vue'
import SelectedObjectsDialogFrame from './SelectedObjectsDialogFrame.vue'
import selectedObjectsDialog, {
	refreshObjectLists,
} from './selectedObjectsDialog.js'

export default {
	name: 'MassDeleteObject',
	components: {
		SelectedObjectsDialogFrame,
		// Icons
		TrashCanOutline,
	},

	mixins: [selectedObjectsDialog],

	data() {
		return {
			success: null,
			successText: '',
			loading: false,
			error: false,
			result: null,
			closeModalTimeout: null,
		}
	},

	mounted() {
		this.initializeSelection()
	},

	methods: {
		/**
		 * @spec exclude modal close UI handler
		 */
		closeDialog() {
			clearTimeout(this.closeModalTimeout)
			this.startClosing = true
			navigationStore.setDialog(false)
		},

		/**
		 * @spec exclude router navigation UI handler
		 */
		navigateToDeleted() {
			// Close the dialog first
			this.closeDialog()
			// Navigate to the deleted objects section
			this.$router.push('/deleted')
		},

		/**
		 * @spec exclude modal bulk-delete submit handler delegating to objectStore.massDeleteObject
		 */
		async deleteObject() {
			this.loading = true

			objectStore
				.massDeleteObject(this.selectedObjects.map((obj) => obj.id))
				.then((result) => this.applyDeleteResult(result))
				.catch((error) => {
					this.success = false
					this.error =
						error.message
						|| t(
							'openregister',
							'An error occurred while deleting the object',
						)
				})
				.finally(() => {
					this.loading = false
				})
		},

		/**
		 * Show the counts of a bulk delete and refresh or close accordingly.
		 *
		 * @param {{successfulIds: Array, failedIds: Array}} result The bulk delete result.
		 * @spec exclude modal bulk-delete result display
		 */
		applyDeleteResult(result) {
			this.result = result
			const deleted = result.successfulIds.length
			const failed = result.failedIds.length
			this.success = deleted > 0
			this.successText = t('openregister', 'Objects deleted: {count}', {
				count: deleted,
			})
			this.error =
				failed > 0
					? t('openregister', 'Objects failed: {count}', { count: failed })
					: false
			this.afterDelete(deleted, failed)
		},

		/**
		 * Refresh the lists when anything went, and close when everything went.
		 *
		 * @param {number} deleted The number of objects deleted.
		 * @param {number} failed The number of objects that failed.
		 * @spec exclude modal bulk-delete follow-up
		 */
		afterDelete(deleted, failed) {
			if (deleted > 0) {
				refreshObjectLists()
			}
			// With a failure the dialog stays open so the user sees both
			// counts; it closes on its own only when every object went.
			if (deleted > 0 && failed === 0) {
				// Close immediately rather than after a 2s delay. The selection is
				// already empty at this point, so leaving the dialog mounted let the
				// template fall back to its "no objects selected" state — an empty
				// delete confirmation the user had to dismiss by hand.
				this.closeDialog()
			}
		},
	},
}
</script>

<style scoped lang="scss">
.deleted-link {
	color: var(--color-primary);
	text-decoration: underline;
	cursor: pointer;
}

.deleted-link:hover {
	color: var(--color-primary-hover);
}
</style>
