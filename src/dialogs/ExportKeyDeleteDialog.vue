<template>
	<NcDialog
		:name="t('openregister', 'Delete')"
		:message="
			t(
				'openregister',
				'Delete this export key? A set encrypted with it can no longer be opened here.',
			)
		"
		@closing="$emit('cancel')">
		<template #actions>
			<NcButton @click="$emit('cancel')">
				{{ t('openregister', 'Cancel') }}
			</NcButton>
			<NcButton variant="error" @click="$emit('confirm')">
				{{ t('openregister', 'Delete') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<script>
import { NcButton, NcDialog } from '@nextcloud/vue'

/**
 * Confirmation before an export key is deleted.
 *
 * @event confirm Emitted when the administrator confirms the deletion.
 * @event cancel Emitted when the dialog is cancelled or closed.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-export-keys-are-kept-in-the-credential-broker
 */
export default {
	name: 'ExportKeyDeleteDialog',
	components: { NcButton, NcDialog },
}
</script>
