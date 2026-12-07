<template>
	<CnDialog :name="t('openregister', 'Confirm account deactivation')" @closing="$emit('close')">
		<div class="account-section__modal">
			<p>
				{{
					t(
						'openregister',
						'This action will submit a deactivation request to your administrators.',
					)
				}}
			</p>
			<div class="section__field">
				<label for="deactivation-reason">{{
					t('openregister', 'Reason (optional)')
				}}</label>
				<NcTextField
					id="deactivation-reason"
					:modelValue="reason"
					:label="t('openregister', 'Reason')"
					@update:modelValue="$emit('update:reason', $event)" />
			</div>
			<div class="section__field">
				<label for="confirm-username">
					{{ t('openregister', 'Type your username to confirm') }}:
					<strong>{{ username }}</strong>
				</label>
				<NcTextField
					id="confirm-username"
					:modelValue="confirmUsername"
					:label="t('openregister', 'Username')"
					@update:modelValue="$emit('update:confirmUsername', $event)" />
			</div>
		</div>
		<template #actions>
			<NcButton
				variant="error"
				:disabled="confirmUsername !== username"
				@click="$emit('confirm')">
				{{ t('openregister', 'Confirm deactivation') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcTextField } from '@nextcloud/vue'

export default {
	name: 'ConfirmDeactivationModal',
	components: { CnDialog, NcButton, NcTextField },
	props: {
		username: { type: String, required: true },
		reason: { type: String, default: '' },
		confirmUsername: { type: String, default: '' },
	},

	emits: ['close', 'confirm', 'update:reason', 'update:confirmUsername'],
	methods: { t },
}
</script>

<style scoped lang="scss">
@use '../../styles/common.scss' as *;

.section__field {
	margin-bottom: 12px;
}

@include section-field-label;

.account-section__modal {
	padding: 24px;
}
</style>
