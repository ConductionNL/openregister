<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2
-->

<!--
  The sub-steps of one run step as nested rows: each with its status, counts,
  duration, error and, on request, its input and output. A long list shows a
  page of rows at a time; what the run log left out is counted at the end.
-->
<template>
	<div class="runSubSteps" :class="{ 'runSubSteps--nested': depth > 0 }">
		<ol class="runSubSteps__list" data-testid="run-substeps">
			<li
				v-for="(substep, index) in visible"
				:key="index"
				class="runSubSteps__row"
				:class="'runSubSteps__row--' + statusOf(substep)"
				data-testid="run-substep">
				<span
					class="runSubSteps__dot"
					:class="'runSubSteps__dot--' + statusOf(substep)"
					aria-hidden="true" />
				<div class="runSubSteps__main">
					<div class="runSubSteps__head">
						<span class="runSubSteps__name">{{ substep.name }}</span>
						<span
							v-if="statusOf(substep) !== 'completed'"
							class="runSubSteps__status"
							>{{ statusLabel(substep) }}</span
						>
						<span
							v-for="count in countsOf(substep)"
							:key="count"
							class="runSubSteps__count"
							>{{ count }}</span
						>
						<span class="runSubSteps__duration">{{
							duration(substep)
						}}</span>
					</div>
					<p v-if="substep.error" class="runSubSteps__error">
						{{ substep.error }}
					</p>
					<details
						v-if="substep.input || substep.output"
						class="runSubSteps__more">
						<summary>
							{{ t('openregister', 'Show input and output') }}
						</summary>
						<pre v-if="substep.input">{{ pretty(substep.input) }}</pre>
						<pre v-if="substep.output">{{ pretty(substep.output) }}</pre>
					</details>
					<FlowRunSubSteps
						v-if="hasChildren(substep)"
						:substeps="substep.substeps || []"
						:omitted="substep.substepsOmitted || null"
						:depth="depth + 1"
						:pageSize="pageSize" />
				</div>
			</li>
		</ol>
		<button
			v-if="hidden > 0"
			type="button"
			class="runSubSteps__moreButton"
			data-testid="run-substeps-more"
			@click="showMore">
			{{ t('openregister', 'Load more') }}
			<span class="runSubSteps__muted">{{
				t('openregister', 'and {count} more', { count: hidden })
			}}</span>
		</button>
		<p
			v-if="omitted && omitted.count > 0"
			class="runSubSteps__muted"
			data-testid="run-substeps-omitted">
			{{ omittedText }}
		</p>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { formatDuration } from './flowDetail.js'
import { subStepCounts } from './flowRunSubSteps.js'

export default {
	name: 'FlowRunSubSteps',

	props: {
		/**
		 * The sub-steps, in recorded order.
		 */
		substeps: {
			type: Array,
			required: true,
		},

		/**
		 * What the run log left out: `{count, failed}`, or null.
		 */
		omitted: {
			type: Object,
			default: null,
		},

		/**
		 * How deep these rows sit under the step, from 0.
		 */
		depth: {
			type: Number,
			default: 0,
		},

		/**
		 * How many rows show at first, and per "show more".
		 */
		pageSize: {
			type: Number,
			default: 20,
		},
	},

	data() {
		return {
			shown: this.pageSize,
		}
	},

	computed: {
		/**
		 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-the-run-page-shows-sub-steps-as-nested-rows-req-frsp-006
		 */
		visible() {
			return this.substeps.slice(0, this.shown)
		},

		/**
		 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-the-run-page-shows-sub-steps-as-nested-rows-req-frsp-006
		 */
		hidden() {
			return Math.max(0, this.substeps.length - this.shown)
		},

		/**
		 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-the-run-page-shows-sub-steps-as-nested-rows-req-frsp-006
		 */
		omittedText() {
			return t(
				'openregister',
				'{count} more were not kept in the run log, {failed} of them failed.',
				{
					count: this.omitted?.count ?? 0,
					failed: this.omitted?.failed ?? 0,
				},
			)
		},
	},

	methods: {
		t,

		/**
		 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-the-run-page-shows-sub-steps-as-nested-rows-req-frsp-006
		 */
		showMore() {
			this.shown += this.pageSize
		},

		/**
		 * @param {object} substep The sub-step.
		 * @return {string} Its status: completed, failed or skipped.
		 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-the-run-page-shows-sub-steps-as-nested-rows-req-frsp-006
		 */
		statusOf(substep) {
			return ['failed', 'skipped'].includes(substep?.status)
				? substep.status
				: 'completed'
		},

		/**
		 * @param {object} substep The sub-step.
		 * @return {string} Its status in words.
		 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-the-run-page-shows-sub-steps-as-nested-rows-req-frsp-006
		 */
		statusLabel(substep) {
			return this.statusOf(substep) === 'failed'
				? t('openregister', 'failed')
				: t('openregister', 'skipped')
		},

		/**
		 * @param {object} substep The sub-step.
		 * @return {Array<string>} Its counts as texts.
		 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-the-run-page-shows-sub-steps-as-nested-rows-req-frsp-006
		 */
		countsOf(substep) {
			return subStepCounts(substep)
		},

		/**
		 * @param {object} substep The sub-step.
		 * @return {string} Its duration in words.
		 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-the-run-page-shows-sub-steps-as-nested-rows-req-frsp-006
		 */
		duration(substep) {
			return formatDuration(substep?.durationMs)
		},

		/**
		 * @param {object} substep The sub-step.
		 * @return {boolean} Whether it has children or left some out.
		 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-sub-steps-nest-req-frsp-003
		 */
		hasChildren(substep) {
			return (
				(substep?.substeps?.length ?? 0) > 0
				|| (substep?.substepsOmitted?.count ?? 0) > 0
			)
		},

		/**
		 * @param {object} value A summary.
		 * @return {string} The summary as indented JSON.
		 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-the-run-page-shows-sub-steps-as-nested-rows-req-frsp-006
		 */
		pretty(value) {
			return JSON.stringify(value, null, 2)
		},
	},
}
</script>

<style scoped lang="scss">
.runSubSteps--nested {
	margin-inline-start: 12px;
	padding-inline-start: 12px;
	border-inline-start: 2px solid var(--color-border);
}

.runSubSteps__list {
	margin: 0;
	padding: 0;
	list-style: none;
}

.runSubSteps__row {
	display: grid;
	grid-template-columns: 12px minmax(0, 1fr);
	gap: 8px;
	align-items: start;
	padding: 6px 0;
}

.runSubSteps__row--failed {
	background: var(--color-error-hover, var(--color-background-hover));
}

.runSubSteps__row--skipped {
	color: var(--color-text-maxcontrast);
}

.runSubSteps__dot {
	width: 10px;
	height: 10px;
	margin-top: 5px;
	border-radius: 50%;
	background: var(--color-success);
}

.runSubSteps__dot--failed {
	background: var(--color-error);
}

.runSubSteps__dot--skipped {
	background: var(--color-border-dark);
}

.runSubSteps__main {
	display: flex;
	flex-direction: column;
	gap: 4px;
	min-width: 0;
}

.runSubSteps__head {
	display: flex;
	flex-wrap: wrap;
	gap: 4px 12px;
	align-items: baseline;
}

.runSubSteps__name {
	font-weight: 600;
	overflow-wrap: anywhere;
}

.runSubSteps__status {
	font-weight: 600;
}

.runSubSteps__row--failed .runSubSteps__status,
.runSubSteps__error {
	color: var(--color-error-text, var(--color-error));
}

.runSubSteps__count,
.runSubSteps__duration,
.runSubSteps__muted {
	font-size: 13px;
	color: var(--color-text-maxcontrast);
}

.runSubSteps__error {
	margin: 0;
	overflow-wrap: anywhere;
}

.runSubSteps__more pre {
	margin: 4px 0 0;
	white-space: pre-wrap;
	overflow-wrap: anywhere;
}

.runSubSteps__moreButton {
	min-height: var(--default-clickable-area, 44px);
	margin: 4px 0;
	padding: 0 12px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-element, var(--border-radius-large));
	background: var(--color-main-background);
	color: var(--color-main-text);
	cursor: pointer;
}

.runSubSteps__moreButton:hover,
.runSubSteps__moreButton:focus-visible {
	background: var(--color-background-hover);
}
</style>
