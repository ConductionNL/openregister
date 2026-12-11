<template>
	<div class="my-account">
		<h2>{{ t('openregister', 'My account') }}</h2>
		<p class="my-account__description">
			{{
				t(
					'openregister',
					'Limit what your app passwords may do in OpenRegister. Your password, avatar and personal settings are managed in Nextcloud\'s own settings.',
				)
			}}
		</p>

		<TokensSection />
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import TokensSection from './sections/TokensSection.vue'

export default {
	name: 'MyAccount',
	components: {
		TokensSection,
	},

	methods: {
		t,
	},
}
</script>

<style scoped>
.my-account {
	max-width: 900px;
	margin: 0 auto;
	padding: 20px;
}

.my-account__description {
	color: var(--color-text-maxcontrast);
	margin-bottom: 24px;
}
</style>
