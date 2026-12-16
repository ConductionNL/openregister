<template>
	<CnDialog
		:open="open"
		:name="t('openregister', 'Confirm rebase')"
		@closing="$emit('closing')">
		<div class="rebase-dialog-content">
			<h3>⚠️ {{ t('openregister', 'Confirm rebase') }}</h3>
			<p>
				{{
					t(
						'openregister',
						'This operation recalculates deletion times for all objects and logs from the current retention settings. It also assigns default owners and organisations to objects that have none.',
					)
				}}
			</p>
			<p>
				<strong>{{
					t(
						'openregister',
						'This operation may take some time to complete.',
					)
				}}</strong>
			</p>

			<SettingsDialogActions
				:busy="rebasing"
				:label="
					rebasing
						? t('openregister', 'Rebasing…')
						: t('openregister', 'Confirm rebase')
				"
				@cancel="$emit('closing')"
				@confirm="$emit('confirm')">
				<template #icon>
					<Refresh :size="20" />
				</template>
			</SettingsDialogActions>
		</div>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import Refresh from 'vue-material-design-icons/Refresh.vue'
import SettingsDialogActions from './SettingsDialogActions.vue'

export default {
	name: 'RebaseConfirmationDialog',
	components: { CnDialog, Refresh, SettingsDialogActions },
	props: {
		open: { type: Boolean, required: true },
		rebasing: { type: Boolean, default: false },
	},

	emits: ['closing', 'confirm'],
	methods: {
		t,
	},
}
</script>

<style scoped lang="scss">
@use '../../styles/dialogs.scss' as *;

.rebase-dialog-content {
	padding: 20px;
}

.rebase-dialog-content h3 {
	color: var(--color-text-light);
	margin: 0 0 16px 0;
}

.rebase-dialog-content p {
	color: var(--color-text-light);
	line-height: 1.5;
	margin: 0 0 12px 0;
}

@include dialog-actions;
</style>
