<template>
	<CnDialog
		v-if="navigationStore.modal === 'previewConfiguration'"
		:name="t('openregister', 'Preview update')"
		size="large"
		noClose>
		<NcNoteCard
			v-if="error"
			type="error"
			data-testid="preview-configuration-error">
			<p>{{ error }}</p>
		</NcNoteCard>

		<div v-if="loading" class="previewConfiguration__loading">
			<NcLoadingIcon :size="32" />
			<p>{{ t('openregister', 'Loading…') }}</p>
		</div>

		<div
			v-else-if="preview"
			class="formContainer previewConfiguration"
			data-testid="preview-configuration">
			<p class="previewConfiguration__versions">
				<span
					>{{ t('openregister', 'Local version') }}:
					{{
						preview.metadata?.localVersion
						|| t('openregister', 'Unknown')
					}}</span
				>
				<span
					>{{ t('openregister', 'Remote version') }}:
					{{
						preview.metadata?.remoteVersion
						|| t('openregister', 'Unknown')
					}}</span
				>
			</p>

			<p v-if="groups.length === 0">
				{{ t('openregister', 'No change') }}
			</p>

			<section
				v-for="group in groups"
				:key="group.kind"
				class="previewConfiguration__group"
				:data-testid="`preview-group-${group.kind}`">
				<h3>{{ groupLabel(group.kind) }}</h3>
				<ul class="previewConfiguration__rows">
					<li
						v-for="(row, index) in group.rows"
						:key="row.key || `${group.kind}-${index}`"
						class="previewConfiguration__row"
						:data-testid="`preview-row-${row.action}`"
						:data-key="row.key">
						<NcCheckboxRadioSwitch
							v-if="row.selectable"
							:modelValue="isPicked(group.kind, row.key)"
							@update:modelValue="
								setPicked({ kind: group.kind, key: row.key }, $event)
							">
							<strong>{{ row.title || row.slug }}</strong>
							<span class="previewConfiguration__action">{{
								actionLabel(row.action)
							}}</span>
						</NcCheckboxRadioSwitch>
						<div v-else class="previewConfiguration__skipped">
							<strong>{{ row.title || row.slug }}</strong>
							<span
								v-if="row.reason"
								class="previewConfiguration__reason"
								>{{ row.reason }}</span
							>
						</div>
						<table
							v-if="row.changes.length > 0"
							class="previewConfiguration__changes">
							<thead>
								<tr>
									<th scope="col">
										{{ t('openregister', 'Field') }}
									</th>
									<th scope="col">
										{{ t('openregister', 'Current') }}
									</th>
									<th scope="col">
										{{ t('openregister', 'New value') }}
									</th>
								</tr>
							</thead>
							<tbody>
								<tr
									v-for="change in row.changes"
									:key="change.field"
									data-testid="preview-change">
									<td>{{ change.field }}</td>
									<td>{{ changeText(change.current) }}</td>
									<td>{{ changeText(change.proposed) }}</td>
								</tr>
							</tbody>
						</table>
					</li>
				</ul>
			</section>
		</div>

		<template #actions>
			<CloseCancelButton
				:label="t('openregister', 'Cancel')"
				@click="closeModal" />
			<BusyButton
				:busy="importing"
				:disabled="loading || importing || pickedCount === 0"
				variant="primary"
				data-testid="preview-configuration-import"
				@click="importSelection">
				<template #icon>
					<Download :size="20" />
				</template>
				{{ t('openregister', 'Import') }}
			</BusyButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcCheckboxRadioSwitch, NcLoadingIcon, NcNoteCard } from '@nextcloud/vue'
import Download from 'vue-material-design-icons/Download.vue'
import BusyButton from '../../components/shared/BusyButton.vue'
import CloseCancelButton from '../../components/shared/CloseCancelButton.vue'
import { configurationStore, navigationStore } from '../../store/store.js'
import {
	changeText,
	defaultSelection,
	previewGroups,
	selectionCount,
} from './previewSelection.js'

/**
 * The failure text of a request: the server's error, the error's message, or the fallback.
 *
 * @param {Error} error    What went wrong
 * @param {string} fallback The text when nothing better is known
 * @return {string} The message
 */
function failureText(error, fallback) {
	return (
		error?.response?.data?.error
		|| error?.response?.data?.message
		|| error?.message
		|| fallback
	)
}

/**
 * PreviewConfiguration — the "Preview update" modal of a configuration: what
 * importing its remote version would create, update or skip (per register,
 * schema and object, with the changed fields), and an import of the picked rows.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-configuration-preview-names-what-an-import-would-change
 */
export default {
	name: 'PreviewConfiguration',
	components: {
		BusyButton,
		CloseCancelButton,
		CnDialog,
		Download,
		NcCheckboxRadioSwitch,
		NcLoadingIcon,
		NcNoteCard,
	},

	/**
	 * @spec exclude Vue setup() exposing stores to the template; framework plumbing.
	 */
	setup() {
		return { configurationStore, navigationStore }
	},

	data() {
		return {
			loading: false,
			importing: false,
			error: null,
			preview: null,
			picked: { registers: [], schemas: [], objects: [] },
		}
	},

	computed: {
		/**
		 * @spec exclude UI derivation over the pure previewGroups helper.
		 */
		groups() {
			return previewGroups(this.preview)
		},

		/**
		 * @spec exclude UI derivation — enables Import when something is picked.
		 */
		pickedCount() {
			return selectionCount(this.picked)
		},
	},

	mounted() {
		this.loadPreview()
	},

	methods: {
		t,
		changeText,

		/**
		 * Load the preview of the selected configuration and pick every create and update row.
		 *
		 * @spec openspec/specs/data-import-export/spec.md#requirement-the-configuration-preview-names-what-an-import-would-change
		 */
		async loadPreview() {
			const id = configurationStore.configurationItem?.id
			if (!id) {
				this.error = t('openregister', 'Error')
				return
			}
			await this.runBusy({
				flag: 'loading',
				failure: t('openregister', 'Error'),
				send: async () => {
					const { data } = await axios.get(
						generateUrl(
							`/apps/openregister/api/configurations/${id}/preview`,
						),
					)
					this.preview = data
					this.picked = defaultSelection(previewGroups(data))
				},
			})
		},

		/**
		 * Import the picked rows, refresh the list and close.
		 *
		 * @spec openspec/specs/data-import-export/spec.md#requirement-selective-configuration-import-and-auto-update-must-import-what-they-name
		 */
		async importSelection() {
			const id = configurationStore.configurationItem?.id
			if (!id || this.pickedCount === 0) {
				return
			}
			await this.runBusy({
				flag: 'importing',
				failure: t('openregister', 'Failed to import configuration'),
				send: async () => {
					await axios.post(
						generateUrl(
							`/apps/openregister/api/configurations/${id}/import`,
						),
						{ selection: this.picked },
					)
					await configurationStore.refreshConfigurationList()
					this.closeModal()
				},
			})
		},

		/**
		 * Run one request while a busy flag is set, and show its failure.
		 *
		 * @spec exclude UI plumbing — the busy flag and error note around a request.
		 * @param {{flag: string, failure: string, send: function(): Promise<void>}} job The flag to raise, the fallback failure text and the request.
		 * @return {Promise<void>} Resolves when the request settled.
		 */
		async runBusy(job) {
			this[job.flag] = true
			this.error = null
			try {
				await job.send()
			} catch (error) {
				this.error = failureText(error, job.failure)
			} finally {
				this[job.flag] = false
			}
		},

		/**
		 * @spec exclude UI state helper — whether a row's key is picked.
		 * @param {string} kind The row kind
		 * @param {string} key  The row key
		 * @return {boolean}
		 */
		isPicked(kind, key) {
			return this.picked[kind].includes(key)
		},

		/**
		 * @spec exclude UI state helper — pick or unpick a row.
		 * @param {{kind: string, key: string}} row   The row kind and key
		 * @param {boolean}                     value Picked or not
		 */
		setPicked(row, value) {
			const rest = this.picked[row.kind].filter((k) => k !== row.key)
			this.picked = {
				...this.picked,
				[row.kind]: value ? [...rest, row.key] : rest,
			}
		},

		/**
		 * @spec exclude UI label helper.
		 * @param {string} kind The row kind
		 * @return {string}
		 */
		groupLabel(kind) {
			return {
				registers: t('openregister', 'Registers'),
				schemas: t('openregister', 'Schemas'),
				objects: t('openregister', 'Objects'),
			}[kind]
		},

		/**
		 * @spec exclude UI label helper.
		 * @param {string} action The row action
		 * @return {string}
		 */
		actionLabel(action) {
			return action === 'create'
				? t('openregister', 'Create')
				: t('openregister', 'Update')
		},

		/**
		 * @spec exclude Modal close plumbing.
		 */
		closeModal() {
			navigationStore.setModal(false)
			this.preview = null
			this.error = null
		},
	},
}
</script>

<style scoped>
.previewConfiguration__loading {
	display: flex;
	align-items: center;
	gap: 8px;
}

.previewConfiguration__versions {
	display: flex;
	gap: 16px;
	color: var(--color-text-maxcontrast);
}

.previewConfiguration__rows {
	list-style: none;
	padding: 0;
}

.previewConfiguration__row {
	padding-block: 6px;
	border-block-end: 1px solid var(--color-border);
}

.previewConfiguration__action,
.previewConfiguration__reason {
	margin-inline-start: 8px;
	color: var(--color-text-maxcontrast);
}

.previewConfiguration__skipped {
	padding-inline-start: 44px;
}

.previewConfiguration__changes {
	margin-inline-start: 44px;
	margin-block-start: 4px;
	font-size: 0.9em;
}

.previewConfiguration__changes th,
.previewConfiguration__changes td {
	padding: 2px 8px;
	text-align: start;
	/* the spec's definition of the deprecated `word-break: break-word` */
	word-break: normal;
	overflow-wrap: anywhere;
}
</style>
