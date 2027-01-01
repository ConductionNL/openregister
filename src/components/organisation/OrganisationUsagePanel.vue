<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<section
		v-if="record"
		class="usagePanel"
		data-testid="organisation-usage-panel">
		<div class="usagePanelHeader">
			<div>
				<span class="usagePanelLabel">{{ t('openregister', 'Quota') }}</span>
				<h3 class="usagePanelName">
					{{ record.name }}
				</h3>
			</div>
			<div class="usagePanelActions">
				<NcButton
					v-for="action in lifecycleActions"
					:key="action"
					variant="secondary"
					:data-testid="'organisation-lifecycle-' + action"
					@click="pendingAction = action">
					{{ actionLabel(action) }}
				</NcButton>
			</div>
		</div>
		<dl v-if="rows.length || statusLine" class="usagePanelLines">
			<div
				v-if="statusLine"
				class="usagePanelLine"
				data-testid="organisation-usage-status">
				<dt>{{ t('openregister', 'Status') }}</dt>
				<dd>{{ statusLine }}</dd>
			</div>
			<div
				v-for="line in rows"
				:key="line.kind"
				class="usagePanelLine"
				:data-testid="'organisation-usage-' + line.kind">
				<dt>{{ line.label }}</dt>
				<dd>{{ line.text }}</dd>
			</div>
		</dl>
		<p v-if="!rows.length" class="usagePanelEmpty">
			{{ t('openregister', 'No quota set') }}
		</p>
		<OrganisationLifecycleDialog
			v-if="pendingAction"
			:organisation="record"
			:action="pendingAction"
			@done="onDone"
			@close="pendingAction = null" />
	</section>
</template>

<script>
import { getCurrentUser } from '@nextcloud/auth'
import { showSuccess } from '@nextcloud/dialogs'
import { emit } from '@nextcloud/event-bus'
import { translate as t } from '@nextcloud/l10n'
import { NcButton } from '@nextcloud/vue'
import OrganisationLifecycleDialog from '../../dialogs/organisation/OrganisationLifecycleDialog.vue'
import { lifecycleActionsFor } from '../../services/organisationLifecycle.js'
import {
	lifecycleActionLabel,
	lifecycleDoneMessage,
	lifecycleLine,
	usagePanelRows,
} from '../../services/organisationUsagePanel.js'

/**
 * One organisation's usage against its quota, its lifecycle line and, for an
 * administrator, its lifecycle actions. The panel the organisations index
 * drew for a selected row, as a widget for the organisation detail page.
 *
 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md
 */
export default {
	name: 'OrganisationUsagePanel',

	components: { NcButton, OrganisationLifecycleDialog },

	props: {
		/** The organisation, with its quota and (measured) usage. */
		organisation: {
			type: Object,
			default: null,
		},

		/**
		 * The record a detail page's `widget-<id>` slot hands its widget.
		 * On the organisation detail page that is the organisation.
		 */
		object: {
			type: Object,
			default: null,
		},
	},

	emits: ['changed'],

	data() {
		return { pendingAction: null }
	},

	computed: {
		/**
		 * @return {object|null} The organisation shown: the prop, else the page's record
		 *
		 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md#requirement-the-objects-and-organisations-pages-are-declared-index-pages
		 */
		record() {
			return this.organisation ?? this.object ?? null
		},

		/**
		 * @return {Array<string>} The lifecycle actions, for an administrator only
		 *
		 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md#requirement-the-objects-and-organisations-pages-are-declared-index-pages
		 */
		lifecycleActions() {
			return getCurrentUser()?.isAdmin === true ? lifecycleActionsFor(this.record) : []
		},

		/**
		 * @return {Array<object>} The quota lines
		 *
		 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md#requirement-the-objects-and-organisations-pages-are-declared-index-pages
		 */
		rows() {
			return usagePanelRows(this.record)
		},

		/**
		 * @return {string} The lifecycle line
		 *
		 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md#requirement-the-objects-and-organisations-pages-are-declared-index-pages
		 */
		statusLine() {
			return lifecycleLine(this.record)
		},
	},

	methods: {
		t,
		actionLabel: lifecycleActionLabel,

		/**
		 * Confirm a finished lifecycle action and ask the page to reload.
		 *
		 * @param {object} result The organisation as the action left it
		 * @return {void}
		 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md#requirement-the-objects-and-organisations-pages-are-declared-index-pages
		 */
		onDone(result) {
			const action = this.pendingAction
			this.pendingAction = null
			showSuccess(lifecycleDoneMessage({ action, name: result?.name ?? this.record?.name ?? '' }))
			/**
			 * The organisation changed; the page reloads it.
			 */
			this.$emit('changed', result)
			// On the detail page the record comes from the page, which re-reads it on this event.
			emit('cn:page:refresh', { source: 'organisation-usage-panel', id: result?.id ?? this.record?.id })
		},
	},
}
</script>

<style scoped>
.usagePanel {
	margin: 0 16px 16px;
	padding: 16px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	background: var(--color-main-background);
}

.usagePanelHeader {
	display: flex;
	align-items: flex-start;
	justify-content: space-between;
	gap: 12px;
}

.usagePanelActions {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	align-items: flex-start;
}

.usagePanelLabel {
	color: var(--color-text-maxcontrast);
	font-size: 12px;
}

.usagePanelName {
	margin: 2px 0 0;
	font-size: 16px;
}

.usagePanelLines {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
	gap: 12px;
	margin: 12px 0 0;
}

.usagePanelLine {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
}

.usagePanelLine dt,
.usagePanelLine dd {
	margin: 0;
	padding: 0;
	text-align: start;
}

.usagePanelLine dt {
	color: var(--color-text-maxcontrast);
	font-size: 12px;
}
</style>
