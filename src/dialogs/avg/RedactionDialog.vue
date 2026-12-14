<template>
	<CnDialog
		:name="t('openregister', 'Apply redaction')"
		size="normal"
		:noClose="saving"
		@closing="$emit('close')">
		<form class="redactionForm" @submit.prevent="onSubmit">
			<p class="redactionIntro">
				{{
					t(
						'openregister',
						'Record a field-level redaction on this case. The redaction and its ground are logged in the case audit trail.',
					)
				}}
			</p>

			<NcTextField
				v-model="form.field"
				:label="t('openregister', 'Field to redact *')"
				required />

			<NcTextField
				v-model="form.after"
				:label="
					t(
						'openregister',
						'Replacement value (leave empty to blank the field)',
					)
				" />

			<NcSelect
				v-model="form.ground"
				:options="groundOptions"
				:labelOutside="false"
				:inputLabel="t('openregister', 'Redaction ground')"
				:aria-label-combobox="t('openregister', 'Redaction ground')"
				:reduce="(o) => o.value"
				required />

			<AvgFormFooter
				:error="error"
				:saving="saving"
				:incomplete="!form.field || !form.ground"
				:submitLabel="t('openregister', 'Apply redaction')"
				@close="$emit('close')" />
		</form>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import {
	NcSelect,
	NcTextField,
} from '@nextcloud/vue'
import AvgFormFooter from './AvgFormFooter.vue'
import { avgStore } from '../../store/store.js'
import { caseDialogProps, groundOptions } from './caseDialog.js'

export default {
	name: 'RedactionDialog',

	components: {
		AvgFormFooter,
		CnDialog,
		NcTextField,
		NcSelect,
	},

	props: caseDialogProps,

	emits: ['close', 'redacted'],

	data() {
		return {
			form: {
				field: '',
				after: '',
				ground: '',
			},

			saving: false,
			error: null,
		}
	},

	computed: {
		groundOptions,
	},

	methods: {
		/**
		 * Apply the field-level redaction via the store.
		 *
		 * @spec exclude UI plumbing — delegates to avgStore.applyRedaction.
		 * @return {Promise<void>}
		 */
		async onSubmit() {
			if (!this.form.field || !this.form.ground) return
			this.saving = true
			this.error = null
			try {
				await avgStore.applyRedaction(this.caseId, this.redaction())
				this.$emit('redacted')
			} catch (e) {
				this.error = this.failureMessage(e)
			} finally {
				this.saving = false
			}
		},

		/**
		 * The message to show when applying the redaction failed: the store's
		 * error first, then the thrown one.
		 *
		 * @param {Error} e The thrown error.
		 * @return {string} The message.
		 */
		failureMessage(e) {
			return avgStore.getError ?? e.message ?? 'Redaction failed'
		},

		/**
		 * The redaction the form describes: the field, its new value and the
		 * ground for it.
		 *
		 * @return {{field: string, after: string, ground: string}} The redaction
		 */
		redaction() {
			return {
				field: this.form.field,
				after: this.form.after,
				ground: this.form.ground,
			}
		},
	},
}
</script>

<style scoped lang="scss">
@use '../../styles/dialogs.scss' as *;

.redactionForm {
	display: flex;
	flex-direction: column;
	gap: 12px;
	padding: 16px;
}

.redactionIntro {
	color: var(--color-text-maxcontrast);
}
</style>
