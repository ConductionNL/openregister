<template>
	<ClearTableDialog
		:open="open"
		:clearing="clearing"
		:name="t('openregister', 'Clear blob storage objects')"
		:heading="t('openregister', 'Clear all blob storage objects?')"
		:description="
			t(
				'openregister',
				'All objects in blob storage will be permanently deleted. Objects in magic tables are not affected.',
			)
		"
		:countText="
			t('openregister', 'Current blob storage objects: {count}', {
				count: totalBlobObjects,
			})
		"
		warning="⚠️ This action cannot be undone!"
		@closing="$emit('closing')"
		@confirm="$emit('confirm')" />
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import ClearTableDialog from './ClearTableDialog.vue'

export default {
	name: 'ClearBlobObjectsDialog',
	components: { ClearTableDialog },
	props: {
		open: { type: Boolean, required: true },
		clearing: { type: Boolean, default: false },
		totalBlobObjects: { type: Number, default: 0 },
	},

	emits: ['closing', 'confirm'],

	methods: {
		t,
	},
}
</script>
