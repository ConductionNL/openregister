<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V.
  SPDX-License-Identifier: EUPL-1.2

  Move a selection of records through one lifecycle action (records-bulk-transition).

  The actions offered are the transitions the selected records list on
  GET /api/objects/{register}/{schema}/{id}/actions, so static, graph and
  provider lifecycles all work the same. Confirming creates an
  `openregister:transition` bulk job: it comes back as a preview that writes
  nothing, and CnBulkJobProgress shows each record's outcome and applies it.
-->
<template>
	<CnDialog
		:name="t('openregister', 'Change status')"
		size="normal"
		:noClose="busy"
		data-testid="bulk-transition-dialog"
		@closing="close">
		<div v-if="job === null" class="bulkTransition">
			<NcLoadingIcon v-if="loading" :size="32" />
			<p v-else-if="actions.length === 0" data-testid="bulk-transition-none">
				{{ t('openregister', 'None of the selected records can change status.') }}
			</p>
			<template v-else>
				<NcSelect
					v-model="picked"
					:options="actions"
					label="label"
					:inputLabel="t('openregister', 'Action')"
					:clearable="false"
					data-testid="bulk-transition-action" />
				<NcTextField
					v-for="input in inputs"
					:key="input.key"
					v-model="data[input.key]"
					:label="input.label"
					:data-testid="`bulk-transition-input-${input.key}`" />
			</template>
			<p v-if="refusal" class="bulkTransition__error" role="alert" data-testid="bulk-transition-refusal">
				{{ refusal }}
			</p>
		</div>

		<CnBulkJobProgress
			v-else
			:job="job"
			@update:job="job = $event"
			@finished="finished" />

		<template #actions>
			<NcButton :disabled="busy" data-testid="bulk-transition-cancel" @click="close">
				{{ job === null ? t('openregister', 'Cancel') : t('openregister', 'Close') }}
			</NcButton>
			<NcButton
				v-if="job === null"
				variant="primary"
				:disabled="picked === null || busy"
				data-testid="bulk-transition-preview"
				@click="preview">
				{{ t('openregister', 'Preview') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnBulkJobProgress, CnDialog } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcLoadingIcon, NcSelect, NcTextField } from '@nextcloud/vue'

/**
 * How many selected records are asked for their actions. The job's preview
 * reports every record anyway; this only fills the list of choices.
 */
const PROBE_LIMIT = 25

/**
 * The transitions in a set of per-record action lists, once each, in first-seen order.
 *
 * @param {Array<Array<object>>} lists The `actions` of each record.
 * @return {Array<{key: string, label: string, inputs: object}>} The transitions.
 */
export function transitionsOf(lists) {
	const seen = new Map()
	for (const list of lists) {
		for (const action of list || []) {
			if (action?.kind !== 'transition' || seen.has(action.key)) {
				continue
			}
			seen.set(action.key, {
				key: String(action.key),
				label: String(action.label || action.key),
				inputs: action.inputs || {},
			})
		}
	}
	return [...seen.values()]
}

export default {
	name: 'BulkTransitionDialog',

	components: { CnBulkJobProgress, NcButton, CnDialog, NcLoadingIcon, NcSelect, NcTextField },

	props: {
		/** The register id of the selection. */
		register: { type: [String, Number], required: true },
		/** The schema id of the selection. */
		schema: { type: [String, Number], required: true },
		/** The selected records' uuids. */
		ids: { type: Array, required: true },
	},

	emits: ['close', 'done'],

	data() {
		return {
			loading: true,
			busy: false,
			actions: [],
			picked: null,
			data: {},
			job: null,
			refusal: '',
		}
	},

	computed: {
		/**
		 * The declared inputs of the picked action, one text field each.
		 *
		 * @spec openspec/changes/archive/2026-12-05-records-bulk-transition/specs/object-lifecycle/spec.md#requirement-a-bulk-job-can-move-selected-records-through-one-lifecycle-action
		 * @return {Array<{key: string, label: string}>} The inputs.
		 */
		inputs() {
			const properties = this.picked?.inputs?.properties || {}
			return Object.keys(properties).map((key) => ({ key, label: String(properties[key]?.title || key) }))
		},
	},

	mounted() {
		this.loadActions()
	},

	methods: {
		t,

		/**
		 * Read the transitions the selected records offer.
		 *
		 * @spec openspec/changes/archive/2026-12-05-records-bulk-transition/specs/object-lifecycle/spec.md#requirement-a-bulk-job-can-move-selected-records-through-one-lifecycle-action
		 * @return {Promise<void>} Resolves when the lists are read.
		 */
		async loadActions() {
			this.loading = true
			const reads = this.ids.slice(0, PROBE_LIMIT).map((id) => axios
				.get(generateUrl(`/apps/openregister/api/objects/${this.register}/${this.schema}/${id}/actions`))
				.then((response) => response.data?.actions || [])
				.catch(() => []))
			this.actions = transitionsOf(await Promise.all(reads))
			this.picked = this.actions.length === 1 ? this.actions[0] : null
			this.loading = false
		},

		/**
		 * Create the bulk job; it comes back as a preview that writes nothing.
		 *
		 * @spec openspec/changes/archive/2026-12-05-records-bulk-transition/specs/object-lifecycle/spec.md#scenario-the-preview-shows-what-would-move
		 * @return {Promise<void>} Resolves when the job is created or refused.
		 */
		async preview() {
			if (this.picked === null) {
				return
			}
			this.busy = true
			this.refusal = ''
			const data = {}
			for (const input of this.inputs) {
				if (this.data[input.key] !== undefined && this.data[input.key] !== '') {
					data[input.key] = this.data[input.key]
				}
			}
			try {
				const response = await axios.post(generateUrl('/apps/openregister/api/bulk-jobs'), {
					action: 'openregister:transition',
					parameters: { action: this.picked.key, data },
					selection: { ids: this.ids.map(String) },
					register: Number(this.register),
					schema: Number(this.schema),
				})
				this.job = response.data
			} catch (error) {
				const body = error?.response?.data
				this.refusal = String(body?.message || body?.error || error?.message || '')
			} finally {
				this.busy = false
			}
		},

		/**
		 * The job stopped: let the page reload its rows.
		 *
		 * @spec exclude UI plumbing — forwards the finished job
		 * @param {object} job The finished job.
		 * @return {void}
		 */
		finished(job) {
			this.$emit('done', job)
		},

		/**
		 * Close the dialog, unless a request is running.
		 *
		 * @spec exclude UI plumbing — closes the dialog
		 * @return {void}
		 */
		close() {
			if (this.busy) {
				return
			}
			this.$emit('close')
		},
	},
}
</script>

<style scoped>
.bulkTransition {
	display: flex;
	flex-direction: column;
	gap: 16px;
	padding: 8px 0;
}

.bulkTransition__error {
	color: var(--color-error-text);
}
</style>
