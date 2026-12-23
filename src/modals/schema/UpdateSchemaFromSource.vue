<template>
	<CnDialog
		v-if="navigationStore.modal === 'updateSchemaFromSource'"
		:name="t('openregister', 'Update from source')"
		size="large"
		@closing="closeModal">
		<div class="or-source-update">
			<p
				class="or-source-update__versions"
				data-testid="source-update-versions">
				{{ versionLine }}
			</p>

			<NcNoteCard v-if="error" type="error">
				<p>{{ error }}</p>
			</NcNoteCard>
			<NcNoteCard v-if="done" type="success">
				<p>
					{{ t('openregister', 'The schema is updated from its source.') }}
				</p>
			</NcNoteCard>

			<NcLoadingIcon v-if="loading" :size="32" />
			<template v-else-if="preview && !done">
				<p v-if="rows.length === 0">
					{{ t('openregister', 'Nothing changed at the source.') }}
				</p>
				<table v-else class="or-source-update__table">
					<thead>
						<tr>
							<th scope="col">
								{{ t('openregister', 'Property') }}
							</th>
							<th scope="col">
								{{ t('openregister', 'Change') }}
							</th>
							<th scope="col">
								{{ t('openregister', 'Local') }}
							</th>
							<th scope="col">
								{{ t('openregister', 'Decision') }}
							</th>
						</tr>
					</thead>
					<tbody>
						<tr
							v-for="row in rows"
							:key="`${row.change}-${row.property}`"
							:class="{
								'or-source-update__row--breaking': row.breaking,
							}"
							:data-property="row.property"
							:data-change="row.change">
							<td>{{ row.property }}</td>
							<td>
								{{ changeLabel(row.change) }}
								<strong v-if="row.breaking">{{
									t('openregister', 'Breaking')
								}}</strong>
							</td>
							<td>{{ localType(row.property) }}</td>
							<td>
								<fieldset
									v-if="row.change === 'conflicts'"
									class="or-source-update__decision">
									<legend class="hidden-visually">
										{{
											t(
												'openregister',
												'Decision for {property}',
												{ property: row.property },
											)
										}}
									</legend>
									<NcCheckboxRadioSwitch
										type="radio"
										:name="`decision-${row.property}`"
										value="local"
										:modelValue="decisions[row.property] || ''"
										@update:modelValue="
											decide(row.property, 'local')
										">
										{{ t('openregister', 'Keep local') }}
									</NcCheckboxRadioSwitch>
									<NcCheckboxRadioSwitch
										type="radio"
										:name="`decision-${row.property}`"
										value="upstream"
										:modelValue="decisions[row.property] || ''"
										@update:modelValue="
											decide(row.property, 'upstream')
										">
										{{ t('openregister', 'Take upstream') }}
									</NcCheckboxRadioSwitch>
								</fieldset>
							</td>
						</tr>
					</tbody>
				</table>

				<p v-if="keepsLocal" class="or-source-update__note">
					{{
						t(
							'openregister',
							'Keeping your local version of a conflicting property is not possible yet. Take the upstream version, or cancel and change the property by hand.',
						)
					}}
				</p>

				<template v-if="isBreaking">
					<NcCheckboxRadioSwitch v-model="acknowledgeBreaking">
						{{
							t(
								'openregister',
								'I understand this update can break existing objects',
							)
						}}
					</NcCheckboxRadioSwitch>
					<NcTextArea
						v-model="changeNotice"
						:label="
							t(
								'openregister',
								'Change notice for the people who use this schema',
							)
						"
						resize="vertical"
						rows="3" />
				</template>
			</template>
		</div>

		<template #actions>
			<NcButton @click="closeModal()">
				{{ done ? t('openregister', 'Close') : t('openregister', 'Cancel') }}
			</NcButton>
			<NcButton
				v-if="!done"
				variant="primary"
				:disabled="!canApply || applying"
				@click="apply()">
				<template #icon>
					<NcLoadingIcon v-if="applying" :size="20" />
				</template>
				{{
					isBreaking
						? t('openregister', 'Apply breaking update')
						: t('openregister', 'Apply update')
				}}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import {
	NcButton,
	NcCheckboxRadioSwitch,
	NcLoadingIcon,
	NcNoteCard,
	NcTextArea,
} from '@nextcloud/vue'
import { useSchemaImportStore } from '../../store/modules/schemaImport.js'
import { navigationStore, schemaStore } from '../../store/store.js'
import {
	canApplyUpdate,
	diffRows,
	relinkBody,
	resolvedConflicts,
} from './sourceUpdateState.js'

/**
 * Update an imported schema from its source: the old and new upstream
 * version, the classified diff, a decision per conflict, and the
 * acknowledgement and change notice a breaking update needs.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
export default {
	name: 'UpdateSchemaFromSource',
	components: {
		CnDialog,
		NcButton,
		NcCheckboxRadioSwitch,
		NcLoadingIcon,
		NcNoteCard,
		NcTextArea,
	},

	data() {
		return {
			preview: null,
			loading: false,
			applying: false,
			done: false,
			error: '',
			decisions: {},
			acknowledgeBreaking: false,
			changeNotice: '',
			relink: navigationStore.transferData?.relink ?? null,
			opener: null,
		}
	},

	computed: {
		navigationStore() {
			return navigationStore
		},

		importStore() {
			return useSchemaImportStore()
		},

		applyPayload() {
			const breaking = this.isBreaking
			return {
				...relinkBody(this.relink),
				apply: true,
				acknowledgeBreaking: breaking ? this.acknowledgeBreaking : undefined,
				changeNotice:
					breaking && this.changeNotice ? this.changeNotice : undefined,

				resolvedConflicts: resolvedConflicts(this.decisions),
			}
		},

		schema() {
			return schemaStore.schemaItem || {}
		},

		importSource() {
			return this.schema.configuration?.importSource || {}
		},

		rows() {
			return diffRows(this.preview)
		},

		isBreaking() {
			return this.preview?.classification === 'breaking'
		},

		keepsLocal() {
			return Object.values(this.decisions).includes('local')
		},

		canApply() {
			return canApplyUpdate(this.preview, {
				decisions: this.decisions,
				acknowledged: this.acknowledgeBreaking,
				relinking: Boolean(this.relink),
			})
		},

		versionLine() {
			const current =
				this.importSource.upstream?.version || t('openregister', 'unknown')
			const fresh = this.preview?.upstream?.version
			if (!fresh) {
				return t('openregister', 'Imported version: {version}', {
					version: current,
				})
			}
			return t(
				'openregister',
				'Imported version: {current}. Source version: {fresh}.',
				{ current, fresh },
			)
		},
	},

	mounted() {
		this.opener = document.activeElement
		this.load()
	},

	beforeUnmount() {
		if (this.opener && typeof this.opener.focus === 'function') {
			this.opener.focus()
		}
	},

	methods: {
		t,
		changeLabel(change) {
			return (
				{
					added: t('openregister', 'Added at the source'),
					removed: t('openregister', 'Removed at the source'),
					changed: t('openregister', 'Changed at the source'),
					keptLocal: t('openregister', 'Changed here, kept'),
					conflicts: t('openregister', 'Changed on both sides'),
					excluded: t('openregister', 'Not included'),
				}[change] || change
			)
		},

		localType(property) {
			const local = this.schema.properties?.[property]
			if (!local) {
				return ''
			}
			return local.format
				? `${local.type || ''} (${local.format})`
				: local.type || ''
		},

		decide(property, decision) {
			this.decisions = { ...this.decisions, [property]: decision }
		},

		async load() {
			this.loading = true
			this.error = ''
			try {
				this.preview = await this.importStore.reimport(
					this.schema.id,
					relinkBody(this.relink),
				)
			} catch (error) {
				this.error = error.message
			} finally {
				this.loading = false
			}
		},

		async apply() {
			this.applying = true
			this.error = ''
			try {
				await this.importStore.reimport(this.schema.id, this.applyPayload)
				this.done = true
				schemaStore.refreshSchemaList?.()
			} catch (error) {
				this.error = error.message
			} finally {
				this.applying = false
			}
		},

		closeModal() {
			navigationStore.setModal(false)
			if (this.relink) {
				navigationStore.setTransferData?.(null)
			}
		},
	},
}
</script>

<style scoped>
.or-source-update {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
	padding: calc(var(--default-grid-baseline) * 4);
}

.or-source-update__table {
	width: 100%;
	border-collapse: collapse;
}

.or-source-update__table th,
.or-source-update__table td {
	padding: var(--default-grid-baseline) calc(var(--default-grid-baseline) * 2);
	border-bottom: 1px solid var(--color-border);
	text-align: start;
}

.or-source-update__row--breaking {
	box-shadow: inset 3px 0 0 0 var(--color-error);
}

.or-source-update__decision {
	border: none;
	margin: 0;
	padding: 0;
}

.or-source-update__note {
	color: var(--color-text-maxcontrast);
}
</style>
