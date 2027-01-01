<!--
  SPDX-FileCopyrightText: 2027 Conduction B.V.
  SPDX-License-Identifier: EUPL-1.2

  The tables page's Transition and Recompute bulk actions. The page keeps the
  picked register and schema in the address as slugs, while the bulk job
  dialogs post numeric ids, so this modal looks both up and then shows the
  dialog for the job it was opened for.
-->
<template>
	<BulkTransitionDialog
		v-if="resolved && job === 'transition'"
		:register="resolved.register"
		:schema="resolved.schema"
		:ids="ids"
		@close="$emit('close')" />
	<BulkRecomputeDialog
		v-else-if="resolved && job === 'recompute'"
		:register="resolved.register"
		:schema="resolved.schema"
		:ids="ids"
		@close="$emit('close')" />
</template>

<script>
import axios from '@nextcloud/axios'
import { showError } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import BulkRecomputeDialog from './BulkRecomputeDialog.vue'
import BulkTransitionDialog from './BulkTransitionDialog.vue'

/**
 * The numeric id of a register or schema, looked up by the id, uuid or slug
 * the address holds.
 *
 * @param {string} kind `registers` or `schemas`.
 * @param {string} key The id, uuid or slug.
 * @return {Promise<number>} The numeric id.
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-bulk-job-can-move-selected-records-through-one-lifecycle-action
 */
export async function numericIdOf(kind, key) {
	if (/^\d+$/.test(String(key))) {
		return Number(key)
	}
	const url = generateUrl(`/apps/openregister/api/${kind}/${encodeURIComponent(key)}`)
	const { data } = await axios.get(url)
	return Number(data.id)
}

export default {
	name: 'TablesBulkJobModal',

	components: { BulkRecomputeDialog, BulkTransitionDialog },

	props: {
		/** The bulk job to run: `transition` or `recompute`. */
		job: { type: String, required: true },
		/** The selected rows' ids, handed over by the index page. */
		selectedIds: { type: Array, default: () => [] },
	},

	emits: ['close'],

	data() {
		return { resolved: null }
	},

	computed: {
		/**
		 * The selection as the dialogs expect it.
		 *
		 * @return {Array<string>} The ids as strings.
		 */
		ids() {
			return this.selectedIds.map(String)
		},
	},

	async mounted() {
		const query = this.$route?.query ?? {}
		const register = [query.register].flat()[0]
		const schema = [query.schema].flat()[0]
		if (!register || !schema || this.ids.length === 0) {
			showError(t('openregister', 'Select a register and schema'))
			this.$emit('close')
			return
		}
		try {
			this.resolved = {
				register: await numericIdOf('registers', register),
				schema: await numericIdOf('schemas', schema),
			}
		} catch {
			showError(t('openregister', 'Register not found'))
			this.$emit('close')
		}
	},

}
</script>
