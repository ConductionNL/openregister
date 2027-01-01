<template>
	<SettingsSection
		:name="t('openregister', 'Role-based access control (RBAC)')"
		:description="
			t('openregister', 'Configure access permissions and user groups')
		"
		:loading="loading"
		:loadingMessage="t('openregister', 'Loading RBAC settings...')">
		<template #actions>
			<SectionSaveActions v-bind="saveActions" />
		</template>

		<!-- Section Description -->
		<div class="section-description-full">
			<p class="main-description">
				{{
					t(
						'openregister',
						'Role-based access control (RBAC) lets you control who can access and modify the different parts of your Open Register. When it is enabled, users are assigned to Nextcloud groups that set their permissions for registers, schemas and objects. It uses the built-in Nextcloud groups, not separate roles.',
					)
				}}
			</p>
			<p class="toggle-status">
				<strong>{{ t('openregister', 'Status') }}:</strong>
				<span
					:class="
						rbacOptions.enabled ? 'status-enabled' : 'status-disabled'
					">
					{{
						rbacOptions.enabled
							? t('openregister', 'Role-based access control enabled')
							: t('openregister', 'Role-based access control disabled')
					}}
				</span>
			</p>
			<p class="impact-description">
				<strong>{{
					rbacOptions.enabled
						? t('openregister', 'Disabling RBAC will:')
						: t('openregister', 'Enabling RBAC will:')
				}}</strong><br />
				<span v-if="!rbacOptions.enabled">
					•
					{{
						t(
							'openregister',
							'Provide fine-grained access control over registers and schemas',
						)
					}}<br />
					•
					{{
						t(
							'openregister',
							'Let you assign users to Nextcloud groups (Viewer, Editor, Admin)',
						)
					}}<br />
					•
					{{
						t(
							'openregister',
							'Keep multi-user environments secure with clear permission boundaries',
						)
					}}<br />
					•
					{{
						t(
							'openregister',
							'Require a group for new users who access the system',
						)
					}}
				</span>
				<span v-else>
					•
					{{
						t(
							'openregister',
							'Remove all group-based restrictions and permissions',
						)
					}}<br />
					•
					{{
						t(
							'openregister',
							'Give all users full access to all registers and schemas',
						)
					}}<br />
					•
					{{
						t(
							'openregister',
							'Simplify user management but reduce security controls',
						)
					}}<br />
					•
					{{
						t(
							'openregister',
							'Allow unrestricted access to sensitive data and configuration',
						)
					}}
				</span>
			</p>
		</div>

		<!-- Enable RBAC Toggle -->
		<div class="option-section">
			<NcCheckboxRadioSwitch
				v-model="rbacOptions.enabled"
				:disabled="saving"
				type="switch">
				{{
					rbacOptions.enabled
						? t('openregister', 'Role-based access control enabled')
						: t('openregister', 'Role-based access control disabled')
				}}
			</NcCheckboxRadioSwitch>

			<!-- Admin Override -->
			<div v-if="rbacOptions.enabled">
				<NcCheckboxRadioSwitch
					v-model="rbacOptions.adminOverride"
					:disabled="saving"
					type="switch">
					{{
						rbacOptions.adminOverride
							? t('openregister', 'Admin override enabled')
							: t('openregister', 'Admin override disabled')
					}}
				</NcCheckboxRadioSwitch>
				<p class="option-description">
					{{
						t(
							'openregister',
							'Allow administrators to bypass all RBAC restrictions',
						)
					}}
				</p>

				<h4>{{ t('openregister', 'Default user groups') }}</h4>
				<p class="option-description">
					{{
						t(
							'openregister',
							'Configure which Nextcloud groups each type of user gets by default',
						)
					}}
				</p>

				<div class="groups-table">
					<div class="groups-row">
						<div class="group-label">
							<strong>{{
								t('openregister', 'Anonymous users')
							}}</strong>
							<p class="user-type-description">
								{{
									t(
										'openregister',
										'Visitors who are not logged in and open public content without authentication',
									)
								}}
							</p>
						</div>
						<div class="group-select">
							<NcSelect
								v-model="rbacOptions.anonymousGroup"
								:options="groupOptions"
								:inputLabel="t('openregister', 'Anonymous group')"
								:disabled="loading || saving" />
						</div>
					</div>

					<div class="groups-row">
						<div class="group-label">
							<strong>{{
								t('openregister', 'Default new users')
							}}</strong>
							<p class="user-type-description">
								{{
									t(
										'openregister',
										'Logged-in users who are not in a specific group yet',
									)
								}}
							</p>
						</div>
						<div class="group-select">
							<NcSelect
								v-model="rbacOptions.defaultNewUserGroup"
								:options="groupOptions"
								:inputLabel="t('openregister', 'New user group')"
								:disabled="loading || saving" />
						</div>
					</div>

					<div class="groups-row">
						<div class="group-label">
							<strong>{{
								t('openregister', 'Default object owner')
							}}</strong>
							<p class="user-type-description">
								{{
									t(
										'openregister',
										'The user who becomes owner of a new object when no owner is given',
									)
								}}
							</p>
						</div>
						<div class="group-select">
							<NcSelect
								v-model="rbacOptions.defaultObjectOwner"
								:options="userOptions"
								:inputLabel="t('openregister', 'Default owner')"
								:disabled="loading || saving" />
						</div>
					</div>
				</div>
			</div>
		</div>
	</SettingsSection>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcCheckboxRadioSwitch, NcSelect } from '@nextcloud/vue'
/**
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-oas-scope-generation-from-rbac-configuration
 * @spec openspec/specs/rbac-scopes/spec.md
 */
import SettingsSection from '../../../components/shared/SettingsSection.vue'
import SectionSaveActions from './SectionSaveActions.vue'
import { settingsSectionState } from './settingsSectionState.js'

export default {
	name: 'RbacConfiguration',

	components: {
		SectionSaveActions,
		SettingsSection,
		NcCheckboxRadioSwitch,
		NcSelect,
	},

	mixins: [settingsSectionState],

	computed: {
		rbacOptions: {
			/**
			 * @spec openspec/specs/rbac-scopes/spec.md#requirement-oas-scope-generation-from-rbac-configuration
			 */
			get() {
				return this.settingsStore.rbacOptions
			},

			/**
			 * @param {object} value
			 * @spec openspec/specs/rbac-scopes/spec.md#requirement-oas-scope-generation-from-rbac-configuration
			 */
			set(value) {
				this.settingsStore.rbacOptions = value
			},
		},

		/**
		 * @spec openspec/specs/rbac-scopes/spec.md#requirement-oas-scope-generation-from-rbac-configuration
		 */
		groupOptions() {
			return this.settingsStore.groupOptions
		},

		/**
		 * @spec openspec/specs/rbac-scopes/spec.md#requirement-oas-scope-generation-from-rbac-configuration
		 */
		userOptions() {
			return this.settingsStore.userOptions
		},
	},

	methods: {
		/**
		 * @spec openspec/specs/rbac-scopes/spec.md#requirement-oas-scope-generation-from-rbac-configuration
		 */
		async saveSettings() {
			await this.settingsStore.updateRbacSettings(this.rbacOptions)
		},
	},
}
</script>

<style scoped lang="scss">
@use '../../../styles/views.scss' as *;

/* SettingsSection handles all action button positioning and spacing */

@include section-description-full-2-rules;

.option-section {
	margin: 24px 0;
}

@include option-description-rules;
</style>
