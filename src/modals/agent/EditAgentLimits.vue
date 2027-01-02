<!--
  Edit which tools one AI agent may use, and which views it may read.

  The tool limit is the agent's own `tools` grant: the chat enforces it, and so
  does the MCP server for a client that names the agent. The view limit is the
  agent's `views`: its chat search only finds objects inside them
  (hermiq's context retrieval). Over MCP the data scope stays the user's.

  @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-is-held-to-its-tool-grant-on-every-path
  @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-reads-only-the-views-it-is-granted
  SPDX-License-Identifier: EUPL-1.2
  SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<CnDialog
		:name="t('openregister', 'Limits of {name}', { name: agent.name })"
		size="normal"
		@closing="$emit('close')">
		<div class="agent-limits">
			<NcSelect
				v-model="selectedTools"
				:inputLabel="t('openregister', 'Tools')"
				:options="toolOptions"
				label="label"
				trackBy="id"
				:multiple="true"
				keepOpen
				:disabled="saving" />
			<NcSelect
				v-model="selectedViews"
				:inputLabel="t('openregister', 'Views')"
				:options="viewOptions"
				label="label"
				trackBy="id"
				:multiple="true"
				keepOpen
				:disabled="saving" />
			<NcNoteCard v-if="error" type="error">
				{{ error }}
			</NcNoteCard>
		</div>
		<template #actions>
			<NcButton :disabled="saving" @click="$emit('close')">
				{{ t('openregister', 'Cancel') }}
			</NcButton>
			<NcButton variant="primary" :disabled="saving" @click="save">
				{{ t('openregister', 'Save') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcNoteCard, NcSelect } from '@nextcloud/vue'

/**
 * Turn stored ids into select options, keeping an id the catalogue no longer lists.
 *
 * @param {Array<string>} ids The stored ids
 * @param {Array<{id: string, label: string}>} options The known options
 * @return {Array<{id: string, label: string}>} The selected options
 */
export function toSelected(ids, options) {
	return (Array.isArray(ids) ? ids : []).map((id) => optionFor(id, options))
}

/**
 * The known option for an id, or one labelled with the id itself.
 *
 * @param {string} id The stored id
 * @param {Array<{id: string, label: string}>} options The known options
 * @return {{id: string, label: string}} The option
 */
function optionFor(id, options) {
	const known = options.find((o) => o.id === id)
	return known || { id, label: id }
}

/**
 * The tool and view grant to store, as ids.
 *
 * @param {Array<{id: string}>} tools The chosen tools
 * @param {Array<{id: string}>} views The chosen views
 * @return {{tools: Array<string>, views: Array<string>}} The grant
 */
function limitsOf(tools, views) {
	return {
		tools: tools.map((o) => o.id),
		views: views.map((o) => o.id),
	}
}

/**
 * Store a grant on an agent.
 *
 * @param {number|string} id The agent id
 * @param {object} limits The grant
 * @return {Promise<object>} The axios response
 */
function patchAgent(id, limits) {
	return axios.patch(
		generateUrl('/apps/openregister/api/v1/agents/{id}', {
			id,
		}),
		limits,
	)
}

/**
 * Why a save failed: the API's refusal, else a general message.
 *
 * @param {Error} e What went wrong
 * @return {string} The message
 */
function saveFailedText(e) {
	return e?.response?.data?.error || t('openregister', 'Could not save the limits')
}

export default {
	name: 'EditAgentLimits',
	components: { CnDialog, NcButton, NcNoteCard, NcSelect },
	props: {
		agent: { type: Object, required: true },
		toolOptions: { type: Array, default: () => [] },
		viewOptions: { type: Array, default: () => [] },
	},

	emits: ['close', 'saved'],
	data() {
		return {
			selectedTools: toSelected(this.agent.tools, this.toolOptions),
			selectedViews: toSelected(this.agent.views, this.viewOptions),
			saving: false,
			error: '',
		}
	},

	methods: {
		t,
		/**
		 * Store the chosen tools and views on the agent.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-is-held-to-its-tool-grant-on-every-path
		 * @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-reads-only-the-views-it-is-granted
		 */
		async save() {
			this.saving = true
			this.error = ''
			try {
				const limits = limitsOf(this.selectedTools, this.selectedViews)
				const { data } = await patchAgent(this.agent.id, limits)
				this.$emit('saved', data)
			} catch (e) {
				this.error = saveFailedText(e)
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.agent-limits {
	display: flex;
	flex-direction: column;
	gap: 12px;
	padding: 24px;
}

.agent-limits__actions {
	display: flex;
	justify-content: flex-end;
	gap: 8px;
}
</style>
