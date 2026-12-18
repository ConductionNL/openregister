<template>
	<ConfirmDialogFrame
		v-if="show"
		:name="t('openregister', 'Remove user')"
		size="small"
		:closable="!removing"
		class="remove-user-dialog"
		:loading="removing"
		:cancelDisabled="removing"
		:closeLabel="t('openregister', 'Cancel')"
		:confirmLabel="t('openregister', 'Remove user')"
		showConfirm
		@cancel="$emit('cancel')"
		@confirm="$emit('confirm')">
		<p>
			{{
				t('openregister', 'Remove {userId} from this organisation?', {
					userId,
				})
			}}
		</p>
		<template #confirmIcon>
			<AccountMinus :size="20" />
		</template>
	</ConfirmDialogFrame>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import AccountMinus from 'vue-material-design-icons/AccountMinus.vue'
import ConfirmDialogFrame from '../shared/ConfirmDialogFrame.vue'

export default {
	name: 'RemoveUserDialog',
	components: { ConfirmDialogFrame, AccountMinus },

	props: {
		show: { type: Boolean, required: true },
		userId: { type: String, default: '' },
		removing: { type: Boolean, default: false },
	},

	emits: ['cancel', 'confirm'],
	methods: {
		t,
	},
}
</script>

<style scoped>
/* Ensure the remove user dialog appears above the parent dialog */
.remove-user-dialog :deep(.modal-container) {
	z-index: 10001 !important;
}
</style>
