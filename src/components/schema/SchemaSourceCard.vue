<template>
	<section
		v-if="state !== 'none'"
		class="schemaSourceCard"
		data-testid="schema-source-card">
		<div class="schemaSourceCardHead">
			<h3>{{ t('openregister', 'Source') }}</h3>
			<span
				class="schemaSourceBadge"
				:data-state="state"
				data-testid="schema-source-badge"
				>{{ badge }}</span
			>
		</div>
		<dl class="schemaSourceList">
			<dt>{{ t('openregister', 'Provider') }}</dt>
			<dd data-testid="schema-source-provider">
				{{ importSource.provider }}
			</dd>
			<dt>{{ t('openregister', 'Upstream version') }}</dt>
			<dd>
				<a
					v-if="upstreamUrl"
					:href="upstreamUrl"
					target="_blank"
					rel="noopener noreferrer"
					>{{ upstreamVersion }}</a
				>
				<span v-else>{{ upstreamVersion }}</span>
			</dd>
			<dt>{{ t('openregister', 'Licence') }}</dt>
			<dd>{{ licence }}</dd>
			<dt>{{ t('openregister', 'Imported') }}</dt>
			<dd>{{ importedLine }}</dd>
			<dt>{{ t('openregister', 'Last check') }}</dt>
			<dd>{{ importSource.lastCheck?.at || '-' }}</dd>
		</dl>
		<p v-if="checkError" class="schemaSourceError">
			{{ checkError }}
		</p>
		<div class="schemaSourceActions">
			<NcButton
				:disabled="checking"
				data-testid="schema-source-check"
				@click="check()">
				<template #icon>
					<NcLoadingIcon v-if="checking" :size="20" />
				</template>
				{{ t('openregister', 'Check for updates') }}
			</NcButton>
			<NcButton
				variant="primary"
				data-testid="schema-source-update"
				@click="openUpdate()">
				{{ t('openregister', 'Update from source') }}
			</NcButton>
			<NcButton
				v-if="state === 'not-found'"
				data-testid="schema-source-relink"
				@click="openRelink()">
				{{ t('openregister', 'Relink') }}
			</NcButton>
		</div>
	</section>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcLoadingIcon } from '@nextcloud/vue'
import { relinkTarget, sourceState } from '../../modals/schema/sourceUpdateState.js'
import { useSchemaImportStore } from '../../store/modules/schemaImport.js'
import { navigationStore } from '../../store/store.js'

/**
 * The "Source" panel of an imported schema: provider, upstream version and
 * link, licence, who imported it and when, the last check, and the
 * actions "Check for updates", "Update from source" and "Relink" (only
 * after a check answered that the reference is gone). A schema without
 * `configuration.importSource.provider` shows nothing.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
export default {
	name: 'SchemaSourceCard',
	components: { NcButton, NcLoadingIcon },
	props: {
		/** The schema, with its configuration. */
		schema: { type: Object, required: true },
	},

	data() {
		return {
			checking: false,
			checkError: '',
			checked: null,
		}
	},

	computed: {
		importSource() {
			const stored = this.schema?.configuration?.importSource || {}
			if (!this.checked) {
				return stored
			}
			return {
				...stored,
				lastCheck: { ...(stored.lastCheck || {}), ...this.checked },
			}
		},

		state() {
			return sourceState(this.importSource)
		},

		badge() {
			return {
				'update-available': t('openregister', 'Update available'),
				'up-to-date': t('openregister', 'Up to date'),
				'not-found': t('openregister', 'Not found at the source'),
				error: t('openregister', 'Source not reachable'),
				unchecked: t('openregister', 'Not checked yet'),
			}[this.state]
		},

		upstreamVersion() {
			return this.importSource.upstream?.version || '-'
		},

		upstreamUrl() {
			const url = this.importSource.upstream?.url || ''
			return /^https?:\/\//.test(url) ? url : ''
		},

		licence() {
			const license = this.importSource.license || {}
			return license.spdx || license.name || '-'
		},

		importedLine() {
			const at = this.importSource.importedAt || '-'
			return this.importSource.importedBy
				? t(
						'openregister',
						'{at} by {user}',
						{ at, user: this.importSource.importedBy },
						undefined,
						{ escape: false },
					)
				: at
		},
	},

	methods: {
		t,
		async check() {
			this.checking = true
			this.checkError = ''
			try {
				const answer = await useSchemaImportStore().checkSourceUpdate(
					this.schema.id,
				)
				this.checked = {
					at: answer.upstream?.fetchedAt || new Date().toISOString(),
					updateAvailable: answer.upstream?.changed === true,
					error: undefined,
				}
			} catch (error) {
				this.checkError = error.message
				if (error.code === 'reference_not_found') {
					this.checked = { error: 'reference_not_found' }
				}
			} finally {
				this.checking = false
			}
		},

		openUpdate() {
			navigationStore.setModal('updateSchemaFromSource')
		},

		openRelink() {
			navigationStore.setTransferData({
				relinkSchema: relinkTarget(this.schema),
			})
			navigationStore.setModal('importSchemaWizard')
		},
	},
}
</script>

<style scoped>
.schemaSourceCard {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	padding: calc(var(--default-grid-baseline) * 3);
	margin-block: calc(var(--default-grid-baseline) * 3);
}

.schemaSourceCardHead,
.schemaSourceActions {
	display: flex;
	align-items: center;
	gap: calc(var(--default-grid-baseline) * 2);
}

.schemaSourceCardHead {
	justify-content: space-between;
}

.schemaSourceList {
	display: grid;
	grid-template-columns: max-content 1fr;
	gap: var(--default-grid-baseline) calc(var(--default-grid-baseline) * 4);
}

.schemaSourceList dt {
	color: var(--color-text-maxcontrast);
}

.schemaSourceBadge {
	padding: 2px calc(var(--default-grid-baseline) * 2);
	border-radius: var(--border-radius-pill);
	background: var(--color-background-dark);
}

.schemaSourceBadge[data-state='update-available'] {
	background: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
}

.schemaSourceError {
	color: var(--color-error-text);
}
</style>
