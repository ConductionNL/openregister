<!--
  Asks before a processing activity is archived, then archives it. The declared
  AVG page opens it from the Archive row action, because a record-list row
  action over an endpoint cannot ask first.

  SPDX-License-Identifier: EUPL-1.2
  SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<CnDialog
		:name="t('openregister', 'Archive')"
		size="small"
		:noClose="saving"
		@closing="$emit('close')">
		<p>{{ question }}</p>
		<NcNoteCard v-if="error" type="error">
			{{ error }}
		</NcNoteCard>
		<div class="avgArchiveActions">
			<NcButton variant="tertiary" :disabled="saving" @click="$emit('close')">
				{{ t('openregister', 'Cancel') }}
			</NcButton>
			<NcButton variant="error" :disabled="saving" @click="onArchive">
				<template #icon>
					<NcLoadingIcon v-if="saving" :size="20" />
				</template>
				{{ t('openregister', 'Archive') }}
			</NcButton>
		</div>
	</CnDialog>
</template>

<script>
// The confirm step of the declared AVG page's Archive row action.
import { CnDialog } from '@conduction/nextcloud-vue'
import { emit } from '@nextcloud/event-bus'
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcLoadingIcon, NcNoteCard } from '@nextcloud/vue'
import { avgStore } from '../../store/store.js'

/**
 * Confirms and archives one processing activity.
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */
export default {
	name: 'ArchiveActivityDialog',

	components: { CnDialog, NcButton, NcLoadingIcon, NcNoteCard },

	props: {
		/** The activity to archive, as the record-list row action passes it. */
		row: { type: Object, default: null },
	},

	emits: ['close', 'saved'],

	data() {
		return { saving: false, error: null }
	},

	computed: {
		/**
		 * The activity's id as the archive endpoint takes it.
		 *
		 * @return {string|null} The uuid, id or code, or null
		 * @spec openspec/specs/avg-verwerkingsregister/spec.md
		 */
		identifier() {
			return this.row?.uuid ?? this.row?.id ?? this.row?.code ?? null
		},

		/**
		 * The confirmation question.
		 *
		 * @return {string} The question
		 * @spec openspec/specs/avg-verwerkingsregister/spec.md
		 */
		question() {
			return t('openregister', 'Archive this processing activity? Audit-trail rows will keep referring to it.')
		},
	},

	methods: {
		t,

		/**
		 * Archive the activity, reload the page's lists and close.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/avg-verwerkingsregister/spec.md
		 */
		async onArchive() {
			if (this.identifier === null) {
				return
			}

			this.saving = true
			this.error = null
			try {
				await avgStore.archiveActivity(this.identifier)
				this.finish()
			} catch (e) {
				this.error = avgStore.getError ?? e.message ?? ''
			} finally {
				this.saving = false
			}
		},

		/**
		 * Tell the parent the activity is archived, reload the lists and close.
		 *
		 * @return {void}
		 * @spec openspec/specs/avg-verwerkingsregister/spec.md
		 */
		finish() {
			this.$emit('saved')
			emit('cn:page:refresh', {})
			this.$emit('close')
		},
	},
}
</script>

<style scoped>
.avgArchiveActions {
	display: flex;
	justify-content: flex-end;
	gap: 8px;
	margin-top: 16px;
}
</style>
