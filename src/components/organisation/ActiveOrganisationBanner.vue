<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<div
		v-if="active"
		class="activeOrgBanner"
		data-testid="active-organisation-banner">
		<div class="activeOrgInfo">
			<span class="activeOrgLabel">{{ t('openregister', 'Active organisation:') }}</span>
			<span class="activeOrgName">{{ active.name }}</span>
			<span v-if="active.isDefault" class="defaultBadge">
				{{ t('openregister', 'Default') }}
			</span>
		</div>
		<NcButton
			v-if="stats.total > 1"
			variant="secondary"
			data-testid="active-organisation-switch"
			@click="showSwitcher = true">
			<template #icon>
				<SwapHorizontal :size="20" />
			</template>
			{{ t('openregister', 'Switch organisation') }}
		</NcButton>
		<SwitchOrganisationModal
			:show="showSwitcher"
			:organisations="stats.list"
			:activeOrganisationUuid="active.uuid"
			@close="showSwitcher = false"
			@switch="switchTo" />
	</div>
</template>

<script>
import { showError, showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { NcButton } from '@nextcloud/vue'
import SwapHorizontal from 'vue-material-design-icons/SwapHorizontal.vue'
import SwitchOrganisationModal from '../../modals/organisation/SwitchOrganisationModal.vue'
import { reloadAppData } from '../../services/AppInitializationService.js'
import { organisationStore } from '../../store/store.js'

/**
 * The active organisation above the organisations index, with a switch when
 * the user belongs to more than one. Fills the index page's `below-header`
 * slot from the registry, so the page itself stays manifest config.
 *
 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md
 */
export default {
	name: 'ActiveOrganisationBanner',

	components: { NcButton, SwapHorizontal, SwitchOrganisationModal },

	data() {
		return { showSwitcher: false }
	},

	computed: {
		/**
		 * @return {object} The user's organisation stats from the store
		 *
		 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md#requirement-the-objects-and-organisations-pages-are-declared-index-pages
		 */
		stats() {
			return organisationStore.userStats || {}
		},

		/**
		 * @return {object|null} The active organisation
		 *
		 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md#requirement-the-objects-and-organisations-pages-are-declared-index-pages
		 */
		active() {
			return this.stats.active || null
		},
	},

	methods: {
		t,

		/**
		 * Make the picked organisation active and reload the app's data for it.
		 *
		 * @spec openspec/specs/organisation-quota/spec.md
		 * @param {object} organisation The picked organisation
		 * @return {Promise<void>}
		 */
		async switchTo(organisation) {
			try {
				await organisationStore.setActiveOrganisationById(organisation.uuid)
				showSuccess(t('openregister', 'Active organisation changed successfully'))
				this.showSwitcher = false
				await reloadAppData()
			} catch (error) {
				showError(t('openregister', 'Failed to change active organisation: {error}', { error: error.message }))
			}
		},
	},
}
</script>

<style scoped lang="scss">
@use '../../styles/views.scss' as *;

.activeOrgBanner {
	background: var(--color-primary-light);
	border: 1px solid var(--color-primary-element-light);
	border-radius: 8px;
	padding: 16px;
	margin-bottom: 20px;
	display: flex;
	align-items: center;
	justify-content: space-between;
}

.activeOrgInfo {
	display: flex;
	align-items: center;
	gap: 8px;
}

.activeOrgLabel {
	font-weight: 600;
	color: var(--color-text-dark);
}

.activeOrgName {
	font-weight: 700;
	color: var(--color-primary-light-text);
}

.defaultBadge {
	display: inline-block;
	padding: 2px 8px;
	border-radius: 12px;
	font-size: 11px;
	font-weight: 600;
	text-transform: uppercase;
	white-space: nowrap;
}

@include default-badge-rules;
</style>
