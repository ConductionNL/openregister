<template>
	<CnDialog
		:name="name"
		:size="size"
		:variant="showConfirm ? 'danger' : 'default'"
		:noClose="!closable"
		@closing="closable && $emit('cancel')">
		<p v-if="message">
			{{ message }}
		</p>
		<slot />
		<NcNoteCard v-if="success && successText" type="success">
			<p>{{ successText }}</p>
		</NcNoteCard>
		<NcNoteCard v-if="error" type="error">
			<p>{{ error }}</p>
		</NcNoteCard>

		<template #actions>
			<CloseCancelButton
				data-cn-dialog-cancel
				:label="closeLabel"
				:disabled="cancelDisabled || undefined"
				@click="$emit('cancel')" />
			<NcButton
				v-if="showConfirm"
				:disabled="loading || confirmDisabled"
				variant="error"
				@click="$emit('confirm')">
				<template #icon>
					<NcLoadingIcon v-if="loading" :size="20" />
					<slot v-if="!loading" name="confirmIcon">
						<TrashCanOutline :size="20" />
					</slot>
				</template>
				{{ confirmLabel }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { NcButton, NcLoadingIcon, NcNoteCard } from '@nextcloud/vue'
import TrashCanOutline from 'vue-material-design-icons/TrashCanOutline.vue'
import CloseCancelButton from '../../components/shared/CloseCancelButton.vue'

/**
 * The frame of a dialog that asks before an irreversible action: the question
 * in its default slot, the outcome below it and the two buttons.
 *
 * It asks to be answered through its buttons unless it is `closable`; then
 * the dialog's own close (button, Escape) emits `cancel` as well.
 *
 * @spec exclude Presentational dialog frame shared by the confirm dialogs.
 */
export default {
	name: 'ConfirmDialogFrame',
	components: {
		CloseCancelButton,
		NcButton,
		CnDialog,
		NcLoadingIcon,
		NcNoteCard,
		TrashCanOutline,
	},

	props: {
		name: { type: String, required: true },
		size: { type: String, default: 'normal' },
		/** A plain question drawn above the slot (CnDialog has no message prop of its own). */
		message: { type: String, default: undefined },
		/** Offer the dialog's own close (button, Escape), which emits `cancel`. */
		closable: { type: Boolean, default: false },
		cancelDisabled: { type: Boolean, default: false },
		closeLabel: { type: String, required: true },
		confirmLabel: { type: String, required: true },
		showConfirm: { type: Boolean, default: false },
		confirmDisabled: { type: Boolean, default: false },
		success: { type: Boolean, default: false },
		successText: { type: String, default: '' },
		error: { type: [Boolean, String], default: false },
		loading: { type: Boolean, default: false },
	},

	emits: ['cancel', 'confirm'],
}
</script>
