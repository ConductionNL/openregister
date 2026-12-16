<template>
	<ClearTableDialog
		:open="open"
		:clearing="clearing"
		:name="t('openregister', 'Clear search trails')"
		:heading="t('openregister', 'Clear all search trails?')"
		:description="
			t(
				'openregister',
				'All search trails will be permanently deleted. This action cannot be undone.',
			)
		"
		:countText="
			t('openregister', 'Current search trails: {count}', {
				count: totalSearchTrails,
			})
		"
		@closing="$emit('closing')"
		@confirm="$emit('confirm')" />
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import ClearTableDialog from './ClearTableDialog.vue'

export default {
	name: 'ClearSearchTrailsDialog',
	components: { ClearTableDialog },
	props: {
		open: { type: Boolean, required: true },
		clearing: { type: Boolean, default: false },
		totalSearchTrails: { type: Number, default: 0 },
	},

	emits: ['closing', 'confirm'],

	methods: {
		t,
	},
}
</script>
