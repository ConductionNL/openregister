<!--
  Confirm one tenant lifecycle action on an organisation (suspend, reactivate
  or remove) and run it: PUT /api/organisations/{uuid}/{action}. Opened from the
  usage panel on the organisations page (board OrOrganisations: Heractiveren,
  Opheffen). Emits `done` with the server's answer, `close` when dismissed.

  @spec openspec/specs/tenant-lifecycle/spec.md
  SPDX-License-Identifier: EUPL-1.2
  SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<CnDialog :name="title" size="small" :open="true" @update:open="onOpenChange">
		<p class="or-lifecycle__text" data-testid="organisation-lifecycle-text">
			{{ text }}
		</p>
		<NcNoteCard v-if="error" type="error">
			<p>{{ error }}</p>
		</NcNoteCard>

		<template #actions>
			<NcButton :disabled="busy" @click="close">
				{{ t('openregister', 'Cancel') }}
			</NcButton>
			<NcButton
				:variant="action === 'deprovision' ? 'error' : 'primary'"
				:disabled="busy"
				data-testid="organisation-lifecycle-confirm"
				@click="confirm">
				{{ confirmLabel }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcNoteCard } from '@nextcloud/vue'
import { runLifecycleAction } from '../../services/organisationLifecycle.js'

/**
 * What each lifecycle action does, in plain words.
 *
 * @spec exclude Pure text table for the lifecycle dialog.
 * @return {object} The text per action
 */
function lifecycleTexts() {
	return {
		...reversibleLifecycleTexts(),
		deprovision: t(
			'openregister',
			'Access ends at once and the data of the organisation is deleted when its retention period is over. This cannot be undone.',
		),
	}
}

/**
 * The explanations of the lifecycle actions that can be undone.
 *
 * @spec exclude Pure text table for the lifecycle dialog.
 * @return {{suspend: string, activate: string}} The texts per action
 */
function reversibleLifecycleTexts() {
	return {
		suspend: t(
			'openregister',
			'Members can no longer use this organisation and its API is blocked. Its data stays and it can be reactivated later.',
		),
		activate: t(
			'openregister',
			'Members can use this organisation and its API again.',
		),
	}
}

export default {
	name: 'OrganisationLifecycleDialog',
	components: { CnDialog, NcButton, NcNoteCard },
	props: {
		/** The organisation the action runs on: needs uuid and name. */
		organisation: { type: Object, required: true },
		/** 'suspend', 'activate' or 'deprovision'. */
		action: {
			type: String,
			required: true,
			validator: (value) =>
				['suspend', 'activate', 'deprovision'].includes(value),
		},
	},

	emits: ['done', 'close'],
	data() {
		return { busy: false, error: '' }
	},

	computed: {
		/**
		 * The dialog heading.
		 *
		 * @return {string}
		 */
		title() {
			const name = this.organisation.name
			return {
				suspend: t('openregister', 'Suspend {organisation}?', {
					organisation: name,
				}),

				activate: t('openregister', 'Reactivate {organisation}?', {
					organisation: name,
				}),

				deprovision: t('openregister', 'Remove {organisation}?', {
					organisation: name,
				}),
			}[this.action]
		},

		/**
		 * What the action does, in plain words.
		 *
		 * @return {string}
		 */
		text() {
			return lifecycleTexts()[this.action]
		},

		/**
		 * The confirm button's label.
		 *
		 * @return {string}
		 */
		confirmLabel() {
			return {
				suspend: t('openregister', 'Suspend'),
				activate: t('openregister', 'Reactivate'),
				deprovision: t('openregister', 'Remove organisation'),
			}[this.action]
		},
	},

	methods: {
		t,
		/**
		 * Run the action; on success hand the answer to the page.
		 *
		 * @return {Promise<void>}
		 */
		async confirm() {
			this.busy = true
			this.error = ''
			try {
				const result = await runLifecycleAction(
					this.organisation.uuid,
					this.action,
				)
				/**
				 * @event done The action ran; carries the server's answer.
				 * @type {object}
				 */
				this.$emit('done', result)
			} catch (error) {
				this.error = error.message
			} finally {
				this.busy = false
			}
		},

		/**
		 * Close without running the action.
		 *
		 * @return {void}
		 */
		close() {
			/** @event close The dialog was dismissed. */
			this.$emit('close')
		},

		/**
		 * Close when the dialog's own close control is used.
		 *
		 * @param {boolean} open Whether the dialog stays open
		 * @return {void}
		 */
		onOpenChange(open) {
			if (!open) {
				this.close()
			}
		},
	},
}
</script>

<style scoped>
.or-lifecycle__text {
	margin: 0 0 12px;
}
</style>
