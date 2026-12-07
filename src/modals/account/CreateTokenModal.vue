<template>
	<CnDialog :name="t('openregister', 'Create API token')" @closing="$emit('close')">
		<div class="tokens-section__modal">
			<div class="section__field">
				<label for="token-name">{{ t('openregister', 'Token name') }}</label>
				<NcTextField
					id="token-name"
					:modelValue="tokenName"
					:label="t('openregister', 'Token name')"
					@update:modelValue="$emit('update:tokenName', $event)" />
			</div>
			<div class="section__field">
				<label for="token-expires">{{
					t('openregister', 'Expires in (e.g., 90d)')
				}}</label>
				<NcTextField
					id="token-expires"
					:modelValue="tokenExpires"
					:label="t('openregister', 'Expiration')"
					@update:modelValue="$emit('update:tokenExpires', $event)" />
			</div>
		</div>
		<template #actions>
			<NcButton
				variant="primary"
				:disabled="!tokenName"
				@click="$emit('create')">
				{{ t('openregister', 'Create') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcTextField } from '@nextcloud/vue'

export default {
	name: 'CreateTokenModal',
	components: { CnDialog, NcButton, NcTextField },
	props: {
		tokenName: { type: String, default: '' },
		tokenExpires: { type: String, default: '' },
	},

	emits: ['close', 'create', 'update:tokenName', 'update:tokenExpires'],
	methods: { t },
}
</script>

<style scoped lang="scss">
@use '../../styles/common.scss' as *;

.section__field {
	margin-bottom: 12px;
}

@include section-field-label;

.tokens-section__modal {
	padding: 24px;
}
</style>
