<!--
  The flow runs that changed an object, as a section of its detail page
  (manifest `objectDetail` > `config.bodyWidgets`). Read from the object's
  own audit rows, newest first, each with its flow, status, the nodes it
  changed the object in, and when. A run retention removed is still listed,
  without a link. Renders nothing when no run changed the object.

  @license EUPL-1.2
  @copyright 2026 Conduction B.V.
-->
<template>
	<section
		v-if="runs.length"
		class="objectFlowRuns"
		data-testid="object-flow-runs">
		<h3>{{ t('openregister', 'Runs') }}</h3>
		<ul>
			<li
				v-for="flowRun in runs"
				:key="flowRun.run"
				class="objectFlowRuns__run">
				<span
					v-if="flowRun.flowName"
					class="objectFlowRuns__flow">{{ flowRun.flowName }}</span>
				<router-link
					v-if="flowRun.kept"
					:to="{ name: 'flow-run-detail', params: { uuid: flowRun.run } }">
					{{ runName(flowRun) }}
				</router-link>
				<template v-else>
					<span>{{ runName(flowRun) }}</span>
					<span
						class="objectFlowRuns__pruned"
						data-testid="object-flow-run-pruned">{{ t('openregister', 'No longer kept') }}</span>
				</template>
				<CnStatusBadge
					v-if="flowRun.status"
					:label="statusLabel(flowRun.status)"
					:variant="statusVariant(flowRun.status)" />
				<span
					v-if="flowRun.nodes.length"
					class="objectFlowRuns__nodes">{{ flowRun.nodes.join(' › ') }}</span>
				<span
					v-if="flowRun.lastAt"
					class="objectFlowRuns__when">{{ formatDateTime(flowRun.lastAt) }}</span>
			</li>
		</ul>
	</section>
</template>

<script>
import { CnStatusBadge } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { unref } from 'vue'
import { formatDateTime, shortUuid, statusLabel, statusVariant } from '../flows/flowDetail.js'
import { describeFlowRuns, flowRunsOf } from './objectFlowRuns.js'

/**
 * GET an OpenRegister API path; null when it does not answer.
 *
 * @param {string} path The path under /apps/openregister.
 * @return {Promise<object|null>} The response body, or null.
 * @spec openspec/changes/archive/2026-11-30-flow-object-attribution/tasks.md#7-frontend
 */
async function readQuietly(path) {
	try {
		const response = await axios.get(generateUrl(`/apps/openregister${path}`))
		return response?.data || null
	} catch {
		return null
	}
}

export default {
	name: 'ObjectFlowRuns',

	components: { CnStatusBadge },

	inject: {
		cnSectionContext: { default: null },
	},

	data() {
		return { runs: [] }
	},

	computed: {
		/**
		 * The object this section lists runs for: its id, register and schema.
		 *
		 * @spec openspec/changes/archive/2026-11-30-flow-object-attribution/tasks.md#7-frontend
		 * @return {{objectId: string, register: string, schema: string}} The address.
		 */
		target() {
			const context = unref(this.cnSectionContext) || {}
			const self = context.object?.['@self'] || {}
			return {
				objectId: String(context.objectId || self.id || ''),
				register: String(context.register || self.register || ''),
				schema: String(context.schema || self.schema || ''),
			}
		},

		/**
		 * The target as one string, which changes only when the object does.
		 *
		 * @spec openspec/changes/archive/2026-11-30-flow-object-attribution/tasks.md#7-frontend
		 * @return {string} register/schema/objectId.
		 */
		targetKey() {
			const { objectId, register, schema } = this.target
			return `${register}/${schema}/${objectId}`
		},
	},

	watch: {
		// A string, so a context that is rebuilt for the same object reads nothing again.
		targetKey: {
			immediate: true,
			/**
			 * Read the runs again when the object changes.
			 *
			 * @spec openspec/changes/archive/2026-11-30-flow-object-attribution/tasks.md#7-frontend
			 * @return {void}
			 */
			handler() {
				this.load()
			},
		},
	},

	methods: {
		t,
		formatDateTime,
		statusLabel,
		statusVariant,

		/**
		 * Read the object's audit rows and describe the runs they name.
		 *
		 * @spec openspec/changes/archive/2026-11-30-flow-object-attribution/tasks.md#7-frontend
		 * @return {Promise<void>}
		 */
		async load() {
			const { objectId, register, schema } = this.target
			if (!objectId || !register || !schema) {
				this.runs = []
				return
			}
			const trail = await readQuietly(`/api/objects/${register}/${schema}/${objectId}/audit-trails?limit=500&_sort[created]=DESC`)
			this.runs = await describeFlowRuns(flowRunsOf(trail?.results), {
				run: (uuid) => readQuietly(`/api/v1/flow-runs/${uuid}`),
				flow: (id) => readQuietly(`/api/v1/flows/${id}`),
			})
		},

		/**
		 * A run in words: its short id.
		 *
		 * @param {{run: string}} flowRun The described run.
		 * @spec openspec/changes/archive/2026-11-30-flow-object-attribution/tasks.md#7-frontend
		 * @return {string} The words.
		 */
		runName(flowRun) {
			return t('openregister', 'Run {id}', { id: shortUuid(flowRun.run) })
		},
	},
}
</script>

<style scoped>
.objectFlowRuns ul {
	list-style: none;
	margin: 0;
	padding: 0;
}

.objectFlowRuns__run {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: calc(var(--default-grid-baseline) * 2);
	padding: calc(var(--default-grid-baseline) * 1) 0;
}

.objectFlowRuns__flow {
	font-weight: bold;
}

.objectFlowRuns__nodes,
.objectFlowRuns__when,
.objectFlowRuns__pruned {
	color: var(--color-text-maxcontrast);
}
</style>
