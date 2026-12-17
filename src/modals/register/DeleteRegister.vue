<script setup>
import { translate as t } from '@nextcloud/l10n'
import { navigationStore, registerStore } from '../../store/store.js'
</script>

<template>
	<ConfirmDialogFrame
		v-if="navigationStore.dialog === 'deleteRegister'"
		:name="t('openregister', 'Delete register')"
		:success="success"
		:error="error"
		:loading="loading"
		:showConfirm="!success && registerStore.registerItem?.schemas.length === 0"
		:successText="t('openregister', 'Register successfully deleted')"
		:closeLabel="
			success || registerStore.registerItem?.schemas.length !== 0
				? t('openregister', 'Close')
				: t('openregister', 'Cancel')
		"
		:confirmLabel="t('openregister', 'Delete')"
		@cancel="closeDialog"
		@confirm="deleteRegister()">
		<p v-if="!success && registerStore.registerItem?.schemas.length === 0">
			{{ t('openregister', 'Are you sure you want to permanently delete') }}
			<b>{{ registerStore.registerItem?.title }}</b>?
			{{ t('openregister', 'This action cannot be undone.') }}
		</p>
		<p v-if="!success && registerStore.registerItem?.schemas.length > 0">
			{{
				t(
					'openregister',
					'This register cannot be deleted because it still contains schemas. Delete all its schemas first.',
				)
			}}
			{{
				t('openregister', 'Schemas in this register: {count}', {
					count: registerStore.registerItem?.schemas.length,
				})
			}}
		</p>
	</ConfirmDialogFrame>
</template>

<script>
import ConfirmDialogFrame from '../shared/ConfirmDialogFrame.vue'
import {
	confirmDialogState,
	settleConfirmRequest,
} from '../shared/confirmDialogState.js'

export default {
	name: 'DeleteRegister',
	components: {
		ConfirmDialogFrame,
	},

	mixins: [confirmDialogState(false)],

	methods: {
		/**
		 * @spec exclude Modal action plumbing — delegates deletion to registerStore.deleteRegister.
		 */
		async deleteRegister() {
			if (registerStore.registerItem?.schemas.length > 0) {
				return
			}
			this.loading = true
			settleConfirmRequest(
				this,
				{
					request: registerStore.deleteRegister({ ...registerStore.registerItem }),
					failure: 'Er is een fout opgetreden bij het verwijderen van het register',
				},
			)
		},
	},
}
</script>
