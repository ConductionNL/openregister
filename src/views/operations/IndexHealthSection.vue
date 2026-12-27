<!--
  The search index on the operations console: the five index probes with a
  preview and an apply of their repair, and a reindex of a selection with the
  progress of its run. Administrator only, like the console.

  @spec openspec/specs/zoeken-filteren/spec.md
  SPDX-License-Identifier: EUPL-1.2
  SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<section class="consoleSection indexHealth" data-testid="index-health">
		<h2>{{ t('openregister', 'Index') }}</h2>

		<div class="indexHealthBar">
			<NcButton
				:disabled="checking"
				data-testid="index-health-check"
				@click="check">
				{{
					checking
						? t('openregister', 'Running')
						: t('openregister', 'Run now')
				}}
			</NcButton>
		</div>

		<p v-if="error" class="indexHealthError" role="alert">
			{{ error }}
		</p>

		<table v-if="findings.length > 0" class="indexHealthTable">
			<thead>
				<tr>
					<th scope="col">{{ t('openregister', 'Description') }}</th>
					<th scope="col">{{ t('openregister', 'Count') }}</th>
					<th scope="col">{{ t('openregister', 'Details') }}</th>
				</tr>
			</thead>
			<tbody>
				<tr
					v-for="finding in findings"
					:key="finding.slug"
					:data-testid="`index-probe-${finding.slug}`">
					<td>
						<strong>{{ finding.title }}</strong>
						<div class="indexHealthMuted">
							{{ finding.description }}
						</div>
					</td>
					<td :data-testid="`index-probe-count-${finding.slug}`">
						{{
							finding.unavailable
								? t('openregister', 'Not available')
								: finding.count
						}}
					</td>
					<td>
						<span v-if="finding.unavailable" class="indexHealthMuted">{{
							finding.unavailable
						}}</span>
						<template v-else-if="finding.count > 0">
							<NcButton
								variant="tertiary"
								:data-testid="`index-probe-preview-${finding.slug}`"
								@click="preview(finding.slug)">
								{{ t('openregister', 'Preview') }}
							</NcButton>
							<NcButton
								v-if="plans[finding.slug]"
								variant="primary"
								:disabled="repairing === finding.slug"
								:data-testid="`index-probe-apply-${finding.slug}`"
								@click="apply(finding.slug)">
								{{ t('openregister', 'Apply') }}
							</NcButton>
							<p
								v-if="plans[finding.slug]"
								class="indexHealthPlan"
								:data-testid="`index-probe-plan-${finding.slug}`">
								{{ planText(finding.slug) }}
							</p>
						</template>
					</td>
				</tr>
			</tbody>
		</table>

		<h3>{{ t('openregister', 'Reindex') }}</h3>
		<div class="indexHealthReindex">
			<NcTextField
				:modelValue="register"
				:label="t('openregister', 'Register')"
				data-testid="index-reindex-register"
				@update:modelValue="register = $event" />
			<NcTextField
				:modelValue="schema"
				:label="t('openregister', 'Schema')"
				data-testid="index-reindex-schema"
				@update:modelValue="schema = $event" />
			<NcTextField
				:modelValue="ids"
				:label="t('openregister', 'Objects')"
				data-testid="index-reindex-ids"
				@update:modelValue="ids = $event" />
			<NcButton
				variant="primary"
				:disabled="starting"
				data-testid="index-reindex-start"
				@click="reindex">
				{{ t('openregister', 'Reindex') }}
			</NcButton>
		</div>

		<div v-if="run" class="indexHealthRun" data-testid="index-reindex-run">
			<span>{{ t('openregister', 'Progress') }}:</span>
			<strong data-testid="index-reindex-progress">{{ progressLabel }}</strong>
			<span v-if="runFailed > 0"
				>{{ t('openregister', 'Failed') }}: {{ runFailed }}</span
			>
			<NcButton
				variant="tertiary"
				data-testid="index-reindex-refresh"
				@click="refreshRun">
				{{ t('openregister', 'Refresh') }}
			</NcButton>
		</div>
	</section>
</template>

<script>
import axios from '@nextcloud/axios'
import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcTextField } from '@nextcloud/vue'
import {
	indexFindings,
	planLine,
	REINDEX_JOB,
	reindexBody,
	runProgress,
} from './indexHealth.js'

/**
 * The search index's health and its reindex, on the operations console
 * (REQ-SQF-006, REQ-SQF-007).
 *
 * @spec openspec/changes/archive/2026-12-05-search-quality-operators-and-facets/tasks.md#8.4
 */
export default {
	name: 'IndexHealthSection',

	components: { NcButton, NcTextField },

	data() {
		return {
			checking: false,
			error: null,
			findings: [],
			plans: {},
			repairing: null,
			register: '',
			schema: '',
			ids: '',
			starting: false,
			run: null,
			runDetails: null,
		}
	},

	computed: {
		progressLabel() {
			const { processed, total } = runProgress(this.runDetails, this.run)
			return `${processed} / ${total}`
		},

		runFailed() {
			return runProgress(this.runDetails, this.run).failed
		},
	},

	methods: {
		t,

		/**
		 * Run the probes and keep the index ones.
		 *
		 * @spec openspec/changes/archive/2026-12-05-search-quality-operators-and-facets/tasks.md#8.4
		 * @return {Promise<void>}
		 */
		async check() {
			this.checking = true
			this.error = null
			try {
				const answer = await axios.get(
					generateUrl('/apps/openregister/api/operations/consistency'),
				)
				this.findings = indexFindings(answer.data)
				this.plans = {}
			} catch (error) {
				this.error = error?.response?.data?.message || error.message
			} finally {
				this.checking = false
			}
		},

		/**
		 * Show what the repair of one probe would change, without changing it.
		 *
		 * @param {string} slug The probe
		 * @spec openspec/changes/archive/2026-12-05-search-quality-operators-and-facets/tasks.md#8.4
		 * @return {Promise<void>}
		 */
		async preview(slug) {
			this.error = null
			try {
				const answer = await axios.get(
					generateUrl('/apps/openregister/api/operations/repair-plan'),
					{ params: { check: slug } },
				)
				this.plans = { ...this.plans, [slug]: answer.data }
			} catch (error) {
				this.error = error?.response?.data?.message || error.message
			}
		},

		/**
		 * Apply the repair of one probe, then run the probes again.
		 *
		 * @param {string} slug The probe
		 * @spec openspec/changes/archive/2026-12-05-search-quality-operators-and-facets/tasks.md#8.4
		 * @return {Promise<void>}
		 */
		async apply(slug) {
			this.repairing = slug
			this.error = null
			try {
				await axios.post(
					generateUrl('/apps/openregister/api/operations/repair'),
					{ check: slug },
				)
				await this.check()
			} catch (error) {
				this.error = error?.response?.data?.message || error.message
			} finally {
				this.repairing = null
			}
		},

		/**
		 * What the repair of one probe would do, and to how many rows.
		 *
		 * @param {string} slug The probe
		 * @return {string}
		 */
		planText(slug) {
			return planLine(this.plans[slug])
		},

		/**
		 * The reindex request body for the selection in the form.
		 *
		 * @spec openspec/changes/archive/2026-12-05-search-quality-operators-and-facets/tasks.md#8.4
		 * @return {object} The body.
		 */
		reindexRequest() {
			return reindexBody({
				register: this.register,
				schema: this.schema,
				ids: this.ids,
			})
		},

		/**
		 * Start a reindex of the selection in the form.
		 *
		 * @spec openspec/changes/archive/2026-12-05-search-quality-operators-and-facets/tasks.md#8.4
		 * @return {Promise<void>}
		 */
		async reindex() {
			this.starting = true
			this.error = null
			try {
				const url = generateUrl('/apps/openregister/api/operations/reindex')
				const answer = await axios.post(url, this.reindexRequest())
				this.run = answer.data
				this.runDetails = null
			} catch (error) {
				this.error = error?.response?.data?.message || error.message
			} finally {
				this.starting = false
			}
		},

		/**
		 * Read the reindex run's progress from the run log.
		 *
		 * @spec openspec/changes/archive/2026-12-05-search-quality-operators-and-facets/tasks.md#8.4
		 * @return {Promise<void>}
		 */
		async refreshRun() {
			try {
				const answer = await axios.get(
					generateUrl('/apps/openregister/api/operations/runs'),
					{
						params: { job: REINDEX_JOB, hours: 24, limit: 1 },
					},
				)
				this.runDetails = answer.data?.results?.[0]?.details || null
			} catch (error) {
				this.error = error?.response?.data?.message || error.message
			}
		},
	},
}
</script>

<style scoped>
.indexHealthBar,
.indexHealthReindex,
.indexHealthRun {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	align-items: flex-end;
	margin: 8px 0;
}

.indexHealthTable {
	width: 100%;
	border-collapse: collapse;
}

.indexHealthTable th,
.indexHealthTable td {
	text-align: start;
	padding: 6px 8px;
	border-bottom: 1px solid var(--color-border);
	vertical-align: top;
}

.indexHealthMuted {
	color: var(--color-text-maxcontrast);
}

.indexHealthError {
	color: var(--color-error);
}

.indexHealthPlan {
	color: var(--color-text-maxcontrast);
}
</style>
