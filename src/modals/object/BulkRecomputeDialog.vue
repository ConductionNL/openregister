<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V.
  SPDX-License-Identifier: EUPL-1.2

  Recompute the materialised calculations of a selection of records
  (recompute-and-reindex-on-demand, REQ-RRD-001).

  Opening the dialog runs POST /api/objects/{register}/{schema}/recompute as a
  dry run, which counts what would change and writes nothing. Apply runs it
  for real and shows the same counts. A selection above the endpoint's
  synchronous limit comes back 202: the run is queued and shows on the
  operations console.
-->
<template>
	<CnDialog
		:name="t('openregister', 'Calculate')"
		size="small"
		:noClose="busy"
		data-testid="bulk-recompute-dialog"
		@closing="close">
		<div class="bulkRecompute">
			<NcLoadingIcon v-if="busy" :size="32" />
			<p v-else-if="phase === 'queued'" data-testid="bulk-recompute-queued">
				{{ t('openregister', 'Queued') }}
			</p>
			<template v-else-if="counts !== null">
				<h3 v-if="phase === 'preview'" class="bulkRecompute__phase">
					{{ t('openregister', 'Preview') }}
				</h3>
				<dl
					class="bulkRecompute__counts"
					data-testid="bulk-recompute-counts">
					<dt>{{ t('openregister', 'Updated') }}</dt>
					<dd data-testid="bulk-recompute-touched">
						{{ counts.touched }}
					</dd>
					<dt>{{ t('openregister', 'Unchanged') }}</dt>
					<dd data-testid="bulk-recompute-unchanged">
						{{ counts.unchanged }}
					</dd>
					<dt>{{ t('openregister', 'Failed') }}</dt>
					<dd data-testid="bulk-recompute-failed">
						{{ counts.failed }}
					</dd>
				</dl>
			</template>
			<p
				v-if="refusal"
				class="bulkRecompute__error"
				role="alert"
				data-testid="bulk-recompute-refusal">
				{{ refusal }}
			</p>
		</div>

		<template #actions>
			<NcButton
				:disabled="busy"
				data-testid="bulk-recompute-close"
				@click="close">
				{{
					phase === 'preview'
						? t('openregister', 'Cancel')
						: t('openregister', 'Close')
				}}
			</NcButton>
			<NcButton
				v-if="phase === 'preview'"
				variant="primary"
				:disabled="busy || counts === null || counts.touched === 0"
				data-testid="bulk-recompute-apply"
				@click="apply">
				{{ t('openregister', 'Apply') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcLoadingIcon } from '@nextcloud/vue'

/**
 * The three counts of a recompute answer.
 *
 * @param {object} body The endpoint's answer: touched, unchanged and the failed list.
 * @return {{touched: number, unchanged: number, failed: number}} The counts.
 */
export function countsOf(body) {
	return {
		touched: Number(body?.touched || 0),
		unchanged: Number(body?.unchanged || 0),
		failed: Array.isArray(body?.failed)
			? body.failed.length
			: Number(body?.failed || 0),
	}
}

/**
 * Why the endpoint refused, from a failed request.
 *
 * @param {object} error The axios error.
 * @return {string} The endpoint's message or error, else the error's own message, else ''.
 */
export function refusalOf(error) {
	const body = error?.response?.data
	return String(body?.message || body?.error || error?.message || '')
}

export default {
	name: 'BulkRecomputeDialog',

	components: { NcButton, CnDialog, NcLoadingIcon },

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
			busy: false,
			// preview: the dry run's counts; done: the real run's; queued: a 202.
			phase: 'preview',
			counts: null,
			refusal: '',
		}
	},

	mounted() {
		this.run(true)
	},

	methods: {
		t,

		/**
		 * Post the selection to the recompute endpoint.
		 *
		 * @spec openspec/specs/computed-fields/spec.md
		 * @param {boolean} dryRun Count only, write nothing.
		 * @return {Promise<void>} Resolves when the answer is shown.
		 */
		/**
		 * The recompute endpoint of this register and schema.
		 *
		 * @spec exclude helper of run
		 * @return {string} The URL
		 */
		recomputeUrl() {
			const { register, schema } = this
			return generateUrl(
				`/apps/openregister/api/objects/${register}/${schema}/recompute`,
			)
		},

		async run(dryRun) {
			this.busy = true
			this.refusal = ''
			try {
				const response = await axios.post(this.recomputeUrl(), {
					ids: this.ids.map(String),
					dryRun,
				})
				this.showAnswer(response, dryRun)
			} catch (error) {
				this.refusal = refusalOf(error)
			} finally {
				this.busy = false
			}
		},

		/**
		 * Show a recompute answer: queued on a 202, else its counts; a real run
		 * also tells the page.
		 *
		 * @param {{status: number, data: object}} response The endpoint's answer.
		 * @param {boolean} dryRun Whether it was a count-only run.
		 * @return {void}
		 */
		showAnswer(response, dryRun) {
			if (response.status === 202) {
				this.phase = 'queued'
				this.counts = null
			} else {
				this.counts = countsOf(response.data)
				this.phase = dryRun ? 'preview' : 'done'
			}
			if (!dryRun) {
				this.$emit('done', response.data)
			}
		},

		/**
		 * Recompute for real.
		 *
		 * @spec openspec/specs/computed-fields/spec.md
		 * @return {Promise<void>} Resolves when the counts are shown.
		 */
		apply() {
			return this.run(false)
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
.bulkRecompute {
	display: flex;
	flex-direction: column;
	gap: 12px;
	padding: 8px 0;
}

.bulkRecompute__phase {
	margin: 0;
	font-size: var(--default-font-size);
	font-weight: bold;
}

.bulkRecompute__counts {
	display: grid;
	grid-template-columns: max-content max-content;
	gap: 4px 24px;
	margin: 0;
}

.bulkRecompute__counts dd {
	margin: 0;
	font-variant-numeric: tabular-nums;
}

.bulkRecompute__error {
	color: var(--color-error-text);
}
</style>
