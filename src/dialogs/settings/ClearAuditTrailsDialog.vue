<template>
	<ClearTableDialog
		:open="open"
		:clearing="clearing"
		:name="t('openregister', 'Clear audit trails')"
		:heading="t('openregister', 'Clear all audit trails?')"
		:description="
			t(
				'openregister',
				'All audit trails will be permanently deleted. This action cannot be undone.',
			)
		"
		:countText="
			t('openregister', 'Current audit trails: {count}', {
				count: totalAuditTrails,
			})
		"
		@closing="$emit('closing')"
		@confirm="$emit('confirm')" />
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import ClearTableDialog from './ClearTableDialog.vue'

export default {
	name: 'ClearAuditTrailsDialog',
	components: { ClearTableDialog },
	props: {
		open: { type: Boolean, required: true },
		clearing: { type: Boolean, default: false },
		totalAuditTrails: { type: Number, default: 0 },
	},

	emits: ['closing', 'confirm'],

	methods: {
		t,
	},
}
</script>
