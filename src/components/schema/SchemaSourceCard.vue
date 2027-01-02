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
				{{ providerTitle }}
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
			<dd>{{ lastCheckLine }}</dd>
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
import {
	checkedFrom,
	relinkTarget,
	sourceState,
} from '../../modals/schema/sourceUpdateState.js'
import { useSchemaImportStore } from '../../store/modules/schemaImport.js'
import { navigationStore } from '../../store/store.js'

/**
 * A stored ISO timestamp or date in the reader's locale; text that is no date stays as it is.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 * @param {string} value The stored value
 * @return {string} The localised text, or '-' when there is no value
 */
export function localisedWhen(value) {
	if (!value) {
		return '-'
	}
	const date = new Date(value)
	if (Number.isNaN(date.getTime())) {
		return String(value)
	}
	const hasTime = String(value).includes('T')
	return date.toLocaleString(document.documentElement.lang || undefined, {
		dateStyle: 'medium',
		...(hasTime ? { timeStyle: 'short' } : { timeZone: 'UTC' }),
	})
}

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
		/**
		 * The stored provenance, with the result of a check made here laid over it.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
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

		/**
		 * The provider's title when the provider list knows it, else its id.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		providerTitle() {
			const id = this.importSource.provider
			if (!id) {
				return id
			}
			const known = (useSchemaImportStore().providers || []).find(
				(provider) => provider.id === id,
			)
			return known?.title || id
		},

		/**
		 * The last check time in the reader's locale.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		lastCheckLine() {
			return localisedWhen(this.importSource.lastCheck?.at)
		},

		/**
		 * The state of the source for the badge.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		state() {
			return sourceState(this.importSource)
		},

		/**
		 * The badge text for the source state.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		badge() {
			return {
				'update-available': t('openregister', 'Update available'),
				'up-to-date': t('openregister', 'Up to date'),
				'not-found': t('openregister', 'Not found at the source'),
				error: t('openregister', 'Source not reachable'),
				unchecked: t('openregister', 'Not checked yet'),
			}[this.state]
		},

		/**
		 * The upstream version the schema was imported at.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		upstreamVersion() {
			return this.importSource.upstream?.version || '-'
		},

		/**
		 * The upstream URL, only when it is http or https.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		upstreamUrl() {
			const url = this.importSource.upstream?.url || ''
			return url.startsWith('https://') || url.startsWith('http://') ? url : ''
		},

		/**
		 * The licence the schema was imported under.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		licence() {
			const license = this.importSource.license || {}
			return license.spdx || license.name || '-'
		},

		/**
		 * When and by whom the schema was imported.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		importedLine() {
			const at = localisedWhen(this.importSource.importedAt)
			const user = this.importSource.importedBy
			if (!user) {
				return at
			}
			const vars = { at, user }
			return t('openregister', '{at} by {user}', vars, undefined, {
				escape: false,
			})
		},
	},

	/**
	 * Load the provider list once, so the panel can name the provider by its title.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
	 */
	created() {
		if (!this.importSource.provider) {
			return
		}
		const store = useSchemaImportStore()
		if (!(store.providers || []).length) {
			store.loadProviders().catch(() => {})
		}
	},

	methods: {
		/**
		 * Check the source for updates.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		async check() {
			this.checking = true
			this.checkError = ''
			try {
				const answer = await useSchemaImportStore().checkSourceUpdate(
					this.schema.id,
				)
				this.checked = checkedFrom(answer)
			} catch (error) {
				this.checkFailed(error)
			} finally {
				this.checking = false
			}
		},

		/**
		 * Show a failed check, and offer relink when the reference is gone.
		 *
		 * @param {Error} error The error the check threw.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		checkFailed(error) {
			this.checkError = error.message
			if (error.code === 'reference_not_found') {
				this.checked = { error: 'reference_not_found' }
			}
		},

		t,

		/**
		 * Open the update-from-source dialog.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		openUpdate() {
			navigationStore.setModal('updateSchemaFromSource')
		},

		/**
		 * Open the wizard to relink the schema to another reference.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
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
