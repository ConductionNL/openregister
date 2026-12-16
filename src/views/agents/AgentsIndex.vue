<!--
  The agents screen: every AI agent with the tools it may use and the views it may read.

  @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-is-held-to-its-tool-grant-on-every-path
  @visual exclude an admin screen whose rows are the instance's own agents, and
  the visual fixture seeds none, so a baseline would only ever capture the
  empty state. Its behaviour (who may edit, list versus structured grants, the
  saved row replacing the old one) is asserted in AgentsIndex.spec.js.
  SPDX-License-Identifier: EUPL-1.2
  SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<!-- eslint-disable vue/no-undef-components -- registered through pageShellComponents, which the rule cannot follow -->
	<NcAppContent>
		<div class="agents">
			<h2>{{ t('openregister', 'Agents') }}</h2>
			<p class="agents__intro">
				{{
					t(
						'openregister',
						'Choose which tools each AI agent may use. Chat and MCP clients that name the agent get the same limits.',
					)
				}}
			</p>
			<NcLoadingIcon v-if="loading" />
			<NcNoteCard v-else-if="error" type="error">
				{{ error }}
			</NcNoteCard>
			<NcEmptyContent
				v-else-if="agents.length === 0"
				:name="t('openregister', 'No agents yet')" />
			<CnDataTable
				v-else
				class="agents__table"
				:columns="columns"
				:rows="agents">
				<template #column-name="{ value }">
					{{ value }}
				</template>
				<template #column-tools="{ row: agent }">
					{{ labels(agent.tools, toolOptions) }}
				</template>
				<template #column-views="{ row: agent }">
					{{ labels(agent.views, viewOptions) }}
				</template>
				<template #actions-header>
					<span class="hidden-visually">{{
						t('openregister', 'Actions')
					}}</span>
				</template>
				<template #row-actions="{ row: agent }">
					<NcButton
						v-if="canEdit(agent)"
						:aria-label="
							t('openregister', 'Limits of {name}', {
								name: agent.name,
							})
						"
						@click="editing = agent">
						{{ t('openregister', 'Edit limits') }}
					</NcButton>
					<span v-else-if="!isListGrant(agent)" class="agents__readonly">
						{{
							t(
								'openregister',
								'This agent has a grant per app. Change it through the agents API.',
							)
						}}
					</span>
					<span v-else class="agents__readonly">
						{{
							t(
								'openregister',
								"Only the agent's owner can change its limits.",
							)
						}}
					</span>
				</template>
			</CnDataTable>
		</div>
		<EditAgentLimits
			v-if="editing"
			:agent="editing"
			:toolOptions="toolOptions"
			:viewOptions="viewOptions"
			@close="editing = null"
			@saved="onSaved" />
	</NcAppContent>
</template>

<script>
import { CnDataTable } from '@conduction/nextcloud-vue'
import { getCurrentUser } from '@nextcloud/auth'
import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import EditAgentLimits from '../../modals/agent/EditAgentLimits.vue'
import { pageShellComponents } from '../pageShell.js'

/**
 * Fetch the agents, the tool catalogue and the views, in one go.
 *
 * @return {Promise<Array<object>>} The three axios responses.
 */
function fetchAgentsToolsAndViews() {
	return Promise.all([
		axios.get(generateUrl('/apps/openregister/api/v1/agents')),
		axios.get(generateUrl('/apps/openregister/api/v1/agents/tools')),
		axios.get(generateUrl('/apps/openregister/api/v1/views')),
	])
}

/**
 * The tool catalogue as select options, named where the catalogue names them.
 *
 * @param {object} response The axios response.
 * @return {Array<{id: string, label: string}>} The options.
 */
function toolOptionsOf(response) {
	return Object.entries(response.data?.results || {}).map(([id, meta]) => ({
		id,
		label: meta?.name || id,
	}))
}

/**
 * The views as select options, by uuid and name.
 *
 * @param {object} response The axios response.
 * @return {Array<{id: string, label: string}>} The options.
 */
function viewOptionsOf(response) {
	return (response.data?.results || []).map((view) => ({
		id: view.uuid,
		label: view.name || view.uuid,
	}))
}

/**
 * Whether stored ids are a structured grant (an object keyed by app) rather than a list.
 *
 * @param {Array<string>|object|null} ids The stored ids
 * @return {boolean} True for a structured grant
 */
function isStructuredGrant(ids) {
	return Boolean(ids) && !Array.isArray(ids) && typeof ids === 'object'
}

/**
 * The label of a known option, else the id itself.
 *
 * @param {Array<{id: string, label: string}>} options Known options
 * @param {string} id The id
 * @return {string} The label
 */
function optionLabel(options, id) {
	return options.find((o) => o.id === id)?.label || id
}

export default {
	name: 'AgentsIndex',
	components: {
		CnDataTable,
		EditAgentLimits,
		...pageShellComponents,
	},

	data() {
		return {
			agents: [],
			toolOptions: [],
			viewOptions: [],
			loading: true,
			error: '',
			editing: null,
		}
	},

	computed: {
		/**
		 * The agents table columns; the row actions add the last one.
		 *
		 * @return {Array<object>} The CnDataTable columns
		 */
		columns() {
			return [
				{
					key: 'name',
					label: t('openregister', 'Name'),
					cellClass: 'cn-cell--wrap',
				},
				{
					key: 'tools',
					label: t('openregister', 'Tools'),
					cellClass: 'cn-cell--wrap',
				},
				{
					key: 'views',
					label: t('openregister', 'Views'),
					cellClass: 'cn-cell--wrap',
				},
			]
		},
	},

	async mounted() {
		await this.load()
	},

	methods: {
		t,
		/**
		 * Load the agents, the tool catalogue and the views in one go.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-is-held-to-its-tool-grant-on-every-path
		 */
		async load() {
			this.loading = true
			this.error = ''
			try {
				const [agents, tools, views] = await fetchAgentsToolsAndViews()
				this.agents = agents.data?.results || []
				this.toolOptions = toolOptionsOf(tools)
				this.viewOptions = viewOptionsOf(views)
			} catch {
				this.error = t('openregister', 'Could not load the agents')
			} finally {
				this.loading = false
			}
		},

		/**
		 * Whether the signed-in user may change this agent (the API allows its owner only).
		 *
		 * @param {object} agent The agent
		 * @return {boolean} True for the owner
		 *
		 * @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-is-held-to-its-tool-grant-on-every-path
		 */
		canEdit(agent) {
			return this.isListGrant(agent) && agent.owner === getCurrentUser()?.uid
		},

		/**
		 * Whether the agent's grant is a plain list of tool ids, the form this screen edits.
		 * A structured grant (app, subject, action) is left alone: saving a list over it
		 * would drop its structure.
		 *
		 * @param {object} agent The agent
		 * @return {boolean} True for no grant or a list grant
		 *
		 * @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-is-held-to-its-tool-grant-on-every-path
		 */
		isListGrant(agent) {
			return (
				agent.tools === null
				|| agent.tools === undefined
				|| Array.isArray(agent.tools)
			)
		},

		/**
		 * Readable list of the ids an agent holds.
		 *
		 * @param {Array<string>|object|null} ids The stored ids (a structured grant reads as its app names)
		 * @param {Array<{id: string, label: string}>} options Known options
		 * @return {string} Comma-separated labels, or a dash for none
		 *
		 * @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-is-held-to-its-tool-grant-on-every-path
		 */
		labels(ids, options) {
			if (isStructuredGrant(ids)) {
				return Object.keys(ids).join(', ')
			}
			if (!Array.isArray(ids) || ids.length === 0) {
				return '-'
			}
			return ids.map((id) => optionLabel(options, id)).join(', ')
		},

		/**
		 * Replace the saved agent in the list and close the modal.
		 *
		 * @param {object} saved The agent as the API returned it
		 *
		 * @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-is-held-to-its-tool-grant-on-every-path
		 */
		onSaved(saved) {
			this.agents = this.agents.map((a) => (a.id === saved.id ? saved : a))
			this.editing = null
		},
	},
}
</script>

<style scoped>
.agents {
	padding: 16px 24px;
}

.agents__intro {
	color: var(--color-text-maxcontrast);
	margin-bottom: 16px;
}

.agents__readonly {
	color: var(--color-text-maxcontrast);
}
</style>
