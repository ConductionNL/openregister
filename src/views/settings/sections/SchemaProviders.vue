<!--
  SPDX-License-Identifier: EUPL-1.2
  SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<SettingsSection
		id="schema-providers"
		:name="t('openregister', 'Schema providers')"
		:description="
			t(
				'openregister',
				'Users with schema rights can import a schema from these providers. Imports always fetch live; there is no offline copy.',
			)
		"
		:loading="loading">
		<div class="schema-providers-toolbar">
			<NcCheckboxRadioSwitch
				type="switch"
				:modelValue="nightly.enabled"
				:disabled="savingNightly"
				@update:modelValue="setNightly">
				{{ t('openregister', 'Check nightly for updates') }}
			</NcCheckboxRadioSwitch>
			<span class="schema-providers-last-run">{{ lastRunLabel() }}</span>
			<NcButton variant="primary" @click="openEditor(null)">
				{{ t('openregister', 'Add provider') }}
			</NcButton>
		</div>

		<table v-if="providers.length > 0" class="schema-providers-table">
			<thead>
				<tr>
					<th scope="col">
						{{ t('openregister', 'On') }}
					</th>
					<th scope="col">
						{{ t('openregister', 'Provider') }}
					</th>
					<th scope="col">
						{{ t('openregister', 'Kind') }}
					</th>
					<th scope="col">
						{{ t('openregister', 'Licence') }}
					</th>
					<th scope="col">
						{{ t('openregister', 'Credential') }}
					</th>
					<th scope="col">
						{{ t('openregister', 'Last test') }}
					</th>
					<th scope="col">
						{{ t('openregister', 'Nightly check') }}
					</th>
					<th scope="col">
						<span class="hidden-visually">{{ actionsHeading }}</span>
					</th>
				</tr>
			</thead>
			<tbody>
				<tr v-for="provider in providers" :key="provider.id">
					<td>
						<NcCheckboxRadioSwitch
							type="switch"
							:modelValue="provider.enabled"
							:disabled="busy === provider.id"
							:aria-label="
								t(
									'openregister',
									'Users can import from {provider}',
									{ provider: provider.title },
								)
							"
							@update:modelValue="toggle(provider, $event)" />
					</td>
					<td>
						<strong>{{ provider.title }}</strong>
						<div class="schema-providers-sub">
							{{ originLabel(provider) }}
						</div>
					</td>
					<td>{{ kindLabel(provider.kind) }}</td>
					<td>
						{{
							(provider.license
								&& (provider.license.spdx || provider.license.name))
							|| ''
						}}
					</td>
					<td>{{ credentialLabel(provider) }}</td>
					<td>
						<span
							:class="
								'schema-providers-probe--' + probeState(provider.id)
							">
							{{ probeLabel(provider.id) }}
						</span>
					</td>
					<td>{{ nightlyLabel(provider.id) }}</td>
					<td class="schema-providers-actions">
						<NcButton
							variant="tertiary"
							:disabled="probing === provider.id"
							@click="probe(provider)">
							<template #icon>
								<ConnectionTestIcon
									:testing="probing === provider.id"
									:result="probeIcon(provider.id)" />
							</template>
							{{ t('openregister', 'Test') }}
						</NcButton>
						<NcButton variant="tertiary" @click="openEditor(provider)">
							{{ t('openregister', 'Edit') }}
						</NcButton>
						<NcButton
							v-if="!provider.preset"
							variant="tertiary"
							:disabled="busy === provider.id"
							@click="remove(provider)">
							{{ t('openregister', 'Remove') }}
						</NcButton>
					</td>
				</tr>
			</tbody>
		</table>

		<p class="schema-providers-note">
			{{
				t(
					'openregister',
					'Keys and tokens are stored encrypted and never end up in an export. The GitHub token for DON and GGM is under Access, API tokens.',
				)
			}}
		</p>

		<EditSchemaProvider
			v-if="editorOpen"
			:provider="editing"
			@saved="onSaved"
			@close="editorOpen = false" />
	</SettingsSection>
</template>

<script>
import axios from '@nextcloud/axios'
import { showError } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcCheckboxRadioSwitch } from '@nextcloud/vue'
import SettingsSection from '../../../components/shared/SettingsSection.vue'
import EditSchemaProvider from '../../../modals/settings/EditSchemaProvider.vue'
import ConnectionTestIcon from './ConnectionTestIcon.vue'
import { probeProvider } from '../../../modals/settings/schemaProviderApi.js'
import { kindLabel } from '../../../modals/settings/schemaProviderForm.js'

const BASE = '/apps/openregister/api/schema-providers'

/**
 * Change a provider and return it as stored.
 *
 * @param {string} id The provider's id
 * @param {object} changes The fields to change
 * @return {Promise<object>} The stored provider
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
 */
async function putProvider(id, changes) {
	const response = await axios.put(generateUrl(BASE + '/{id}', { id }), changes)
	return response.data
}

/**
 * Switch the nightly update check and return its stored state.
 *
 * @param {boolean} enabled Whether it runs
 * @return {Promise<object>} The stored state
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
async function putNightlyCheck(enabled) {
	const response = await axios.put(
		generateUrl('/apps/openregister/api/schema-provider-settings/nightly-check'),
		{ enabled },
	)
	return response.data
}

/**
 * The rows without the one with this id.
 *
 * @param {Array<object>} rows The rows
 * @param {string} id The id to leave out
 * @return {Array<object>} The other rows
 */
function without(rows, id) {
	return rows.filter((row) => row.id !== id)
}

/**
 * The administrator's list of schema providers.
 *
 * Reads `GET /api/schema-providers` (with the nightly check summary admins get),
 * switches a provider on or off, tests its connection, opens the add and edit
 * dialog and removes a custom provider. A preset has no Remove action and its
 * configuration is locked in the dialog. The "Check nightly for updates" switch
 * writes `PUT /api/schema-provider-settings/nightly-check`. No credential ever
 * reaches this page: only whether one is stored.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
 */
export default {
	name: 'SchemaProviders',
	components: {
		ConnectionTestIcon,
		EditSchemaProvider,
		NcButton,
		NcCheckboxRadioSwitch,
		SettingsSection,
	},

	data() {
		return {
			providers: [],
			nightly: { enabled: true, lastRun: null, providers: {} },
			probes: {},
			loading: false,
			busy: '',
			probing: '',
			savingNightly: false,
			editorOpen: false,
			editing: null,
		}
	},

	computed: {
		/**
		 * The visually hidden heading of the actions column.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 * @return {string} The heading
		 */
		actionsHeading() {
			return this.t('openregister', 'Actions')
		},
	},

	/**
	 * Load the providers.
	 *
	 * @spec exclude UI plumbing: initial data fetch for display only
	 * @return {Promise<void>}
	 */
	async created() {
		await this.load()
	},

	methods: {
		/**
		 * Read every provider and the nightly check state.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
		 * @return {Promise<void>}
		 */
		async load() {
			this.loading = true
			try {
				this.applyList((await axios.get(generateUrl(BASE))).data)
			} catch {
				this.loadFailed()
			} finally {
				this.loading = false
			}
		},

		/**
		 * Keep the providers and the nightly check state of a list answer.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
		 * @param {object|undefined} data The answer's body
		 * @return {void}
		 */
		applyList(data) {
			const results = data?.results
			this.providers = Array.isArray(results) ? results : []
			if (data?.nightlyCheck) {
				this.nightly = data.nightlyCheck
			}
		},

		/**
		 * Empty the list and say the providers could not be read.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
		 * @return {void}
		 */
		loadFailed() {
			this.providers = []
			showError(
				this.t('openregister', 'The schema providers could not be loaded.'),
			)
		},

		/**
		 * Switch a provider on or off; for a preset that is the only change it takes.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
		 * @param {object} provider The provider
		 * @param {boolean} enabled Whether users can import from it
		 * @return {Promise<void>}
		 */
		async toggle(provider, enabled) {
			this.busy = provider.id
			try {
				this.replace(await putProvider(provider.id, { enabled }))
			} catch {
				showError(
					this.t('openregister', 'The provider could not be changed.'),
				)
			} finally {
				this.busy = ''
			}
		},

		/**
		 * Test a provider's connection and keep the answer for its row.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
		 * @param {object} provider The provider
		 * @return {Promise<void>}
		 */
		async probe(provider) {
			this.probing = provider.id
			const answer = await probeProvider(provider.id)
			this.probing = ''
			this.probes = {
				...this.probes,
				[provider.id]: { ...answer, at: new Date().toISOString() },
			}
		},

		/**
		 * Remove a custom provider and its credential.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
		 * @param {object} provider The provider
		 * @return {Promise<void>}
		 */
		async remove(provider) {
			if (provider.preset) return
			this.busy = provider.id
			try {
				await axios.delete(generateUrl(BASE + '/{id}', { id: provider.id }))
				this.providers = without(this.providers, provider.id)
			} catch {
				showError(
					this.t('openregister', 'The provider could not be removed.'),
				)
			} finally {
				this.busy = ''
			}
		},

		/**
		 * Switch the nightly update check on or off.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
		 * @param {boolean} enabled Whether it runs
		 * @return {Promise<void>}
		 */
		async setNightly(enabled) {
			this.savingNightly = true
			try {
				this.nightly = await putNightlyCheck(enabled)
			} catch {
				showError(
					this.t(
						'openregister',
						'The nightly check could not be changed.',
					),
				)
			} finally {
				this.savingNightly = false
			}
		},

		/**
		 * Open the dialog for a new provider (null) or an existing one.
		 *
		 * @param {object|null} provider The provider
		 * @return {void}
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		openEditor(provider) {
			this.editing = provider
			this.editorOpen = true
		},

		/**
		 * Take the provider the dialog stored into the list.
		 *
		 * @param {object} provider The stored provider
		 * @return {void}
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		onSaved(provider) {
			this.replace(provider)
			this.editorOpen = false
		},

		/**
		 * Put a stored provider in its row, or append it.
		 *
		 * @param {object} provider The stored provider
		 * @return {void}
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		replace(provider) {
			if (!provider || !provider.id) {
				return
			}
			const index = this.providers.findIndex((row) => row.id === provider.id)
			if (index === -1) {
				this.providers = [...this.providers, provider]
				return
			}
			const copy = [...this.providers]
			copy.splice(index, 1, provider)
			this.providers = copy
		},

		/**
		 * The kind as a reader sees it.
		 *
		 * @param {string} kind The kind
		 * @return {string} The label
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		kindLabel(kind) {
			return kindLabel(kind, this.t)
		},

		/**
		 * Preset or own, with the beta note.
		 *
		 * @param {object} provider The provider
		 * @return {string} The label
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		originLabel(provider) {
			const origin = provider.preset
				? this.t('openregister', 'Preset')
				: this.t('openregister', 'Own')
			return provider.config?.beta === true
				? origin + ' · ' + this.t('openregister', 'beta')
				: origin
		},

		/**
		 * Whether a credential is stored; never the credential.
		 *
		 * @param {object} provider The provider
		 * @return {string} The label
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		credentialLabel(provider) {
			if (provider.hasSecret) {
				return this.t('openregister', 'Credential stored')
			}
			return this.t('openregister', 'None')
		},

		/**
		 * The state of the last test this session: none, ok or failed.
		 *
		 * @param {string} id The provider id
		 * @return {string} none, ok or failed
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		probeState(id) {
			const answer = this.probes[id]
			if (!answer) {
				return 'none'
			}
			return answer.reachable ? 'ok' : 'failed'
		},

		/**
		 * The icon state for ConnectionTestIcon.
		 *
		 * @param {string} id The provider id
		 * @return {string|null} success, error or null
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		probeIcon(id) {
			return { ok: 'success', failed: 'error' }[this.probeState(id)] || null
		},

		/**
		 * The last test's answer for the row.
		 *
		 * @param {string} id The provider id
		 * @return {string} The label
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		probeLabel(id) {
			const answer = this.probes[id]
			if (!answer) {
				return this.t('openregister', 'Not tested yet')
			}
			const state = answer.reachable
				? this.t('openregister', 'Reachable')
				: this.t('openregister', 'Not reachable')
			return answer.message ? state + ' · ' + answer.message : state
		},

		/**
		 * What the nightly check marked for this provider in its last run.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
		 * @param {string} id The provider id
		 * @return {string} The label
		 */
		nightlyLabel(id) {
			const counts = this.nightly?.providers?.[id]
			if (!counts) {
				return '–'
			}
			return this.t(
				'openregister',
				'{checked} checked, {marked} with an update',
				{
					checked: counts.checked ?? 0,
					marked: counts.marked ?? 0,
				},
			)
		},

		/**
		 * When the nightly check last ran.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
		 * @return {string} The label
		 */
		lastRunLabel() {
			if (!this.nightly?.enabled) {
				return this.t(
					'openregister',
					'Imported schemas are not checked for updates.',
				)
			}
			if (!this.nightly?.lastRun) {
				return this.t('openregister', 'Not run yet.')
			}
			return this.t('openregister', 'Last run {time}', {
				time: new Date(this.nightly.lastRun).toLocaleString(),
			})
		},
	},
}
</script>

<style scoped>
/* The table has eight columns: the section takes the whole row of the
   settings grid, as the OrAdminSchemaProviders board draws it. */
#schema-providers {
	grid-column: 1 / -1;
}

.schema-providers-toolbar {
	display: flex;
	align-items: center;
	gap: 12px;
	flex-wrap: wrap;
	margin-bottom: 12px;
}

.schema-providers-last-run {
	flex: 1;
	color: var(--color-text-maxcontrast);
}

/* On a narrow screen the eight columns scroll inside the card instead of
   being cut off by it. */
.schema-providers-table {
	display: block;
	overflow-x: auto;
	width: 100%;
	border-collapse: collapse;
}

.schema-providers-table th,
.schema-providers-table td {
	padding: 8px;
	text-align: start;
	border-bottom: 1px solid var(--color-border);
	vertical-align: middle;
}

.schema-providers-sub,
.schema-providers-note {
	color: var(--color-text-maxcontrast);
}

.schema-providers-probe--ok {
	color: var(--color-success-text);
}

.schema-providers-probe--failed {
	color: var(--color-error-text);
}

.schema-providers-actions {
	white-space: nowrap;
}
</style>
