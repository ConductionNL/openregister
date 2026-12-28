<template>
	<div class="detailContainer">
		<div id="app-content">
			<div>
				<div class="head">
					<h1 class="h1">
						{{ objectStore.objectItem.id }}
					</h1>

					<CnFollowToggle
						v-if="followToggle"
						v-bind="followToggle"
						@error="onFollowError"
						@notFound="onRecordGone" />

					<NcActions
						:primary="true"
						:menuName="t('openregister', 'Actions')">
						<template #icon>
							<LockOutline v-if="lockInfo" :size="20" />
							<DotsHorizontal v-else :size="20" />
						</template>
						<NcActionButton
							closeAfterClick
							@click="navigationStore.setModal('viewObject')">
							<template #icon>
								<Pencil :size="20" />
							</template>
							{{ t('openregister', 'Edit') }}
						</NcActionButton>
						<NcActionButton
							v-if="!lockInfo"
							closeAfterClick
							@click="navigationStore.setModal('lockObject')">
							<template #icon>
								<LockOutline :size="20" />
							</template>
							{{ t('openregister', 'Lock') }}
						</NcActionButton>
						<NcActionButton
							v-if="lockInfo"
							closeAfterClick
							@click="unlockRecord()">
							<template #icon>
								<LockOpenOutline :size="20" />
							</template>
							{{ t('openregister', 'Unlock') }}
						</NcActionButton>
						<NcActionButton
							closeAfterClick
							@click="navigationStore.setDialog('deleteObject')">
							<template #icon>
								<TrashCanOutline :size="20" />
							</template>
							{{ t('openregister', 'Delete') }}
						</NcActionButton>
						<NcActionButton
							closeAfterClick
							:disabled="!objectStore.objectItem.folder"
							@click="openFolder(objectStore.objectItem.folder)">
							<template #icon>
								<FolderOutline :size="20" />
							</template>
							{{ t('openregister', 'Open folder') }}
						</NcActionButton>
						<NcActionButton
							v-if="canTranslateObject"
							closeAfterClick
							@click="openTranslate">
							<template #icon>
								<Translate :size="20" />
							</template>
							{{ t('openregister', 'Translate') }}
						</NcActionButton>
						<NcActionButton
							closeAfterClick
							data-testid="object-export-pdf"
							@click="exportPdf">
							<template #icon>
								<FilePdfBox :size="20" />
							</template>
							{{ t('openregister', 'Export {name}', { name: 'PDF' }) }}
						</NcActionButton>
						<NcActionButton
							v-for="handoff in offeredHandoffs"
							:key="'handoff-' + handoff.id"
							closeAfterClick
							:disabled="handoff.disabled || handoffBusy"
							:data-testid="'object-handoff-' + handoff.id"
							@click="executeHandoff(handoff)">
							<template #icon>
								<SendOutline :size="20" />
							</template>
							{{ handoffLabel(handoff) }}
						</NcActionButton>
						<NcActionButton
							v-if="followToggle"
							closeAfterClick
							@click="markUnread">
							<template #icon>
								<EmailMarkAsUnread :size="20" />
							</template>
							{{ t('openregister', 'Mark as unread') }}
						</NcActionButton>
					</NcActions>
				</div>

				<NcNoteCard v-if="lockInfo" type="warning" :showClose="false">
					<template #icon>
						<LockOutline :size="20" />
					</template>
					{{ lockNotice }}
				</NcNoteCard>

				<!--
					A change held for approval (records-change-held-for-approval 4.1):
					the delta, the submitter and the approver's task, above the record.
				-->
				<PendingChangePanel
					v-if="relationContext"
					:register="relationContext.register"
					:schema="relationContext.schema"
					:objectId="String(relationContext.id)"
					:published="objectStore.objectItem" />

				<span
					><b>{{ t('openregister', 'Object URI:') }}</b>
					{{
						objectStore.objectItem['@self']?.uri
						|| objectStore.objectItem.uri
					}}</span
				>
				<div class="detailGrid">
					<div class="gridContent gridFullWidth">
						<b>{{ t('openregister', 'Register:') }}</b>
						<p>
							{{
								objectStore.objectItem['@self']?.register
								|| objectStore.objectItem.register
							}}
						</p>
					</div>
					<div class="gridContent gridFullWidth">
						<b>{{ t('openregister', 'Schema:') }}</b>
						<p>
							{{
								objectStore.objectItem['@self']?.schema
								|| objectStore.objectItem.schema
							}}
						</p>
					</div>
					<div class="gridContent gridFullWidth">
						<b>{{ t('openregister', 'Folder:') }}</b>
						<p>
							{{
								objectStore.objectItem['@self']?.folder
								|| objectStore.objectItem.folder
								|| '-'
							}}
						</p>
					</div>
					<div class="gridContent gridFullWidth">
						<b>{{ t('openregister', 'Updated:') }}</b>
						<p>
							{{
								objectStore.objectItem['@self']?.updated
								|| objectStore.objectItem.updated
							}}
						</p>
					</div>
					<div class="gridContent gridFullWidth">
						<b>{{ t('openregister', 'Created:') }}</b>
						<p>
							{{
								objectStore.objectItem['@self']?.created
								|| objectStore.objectItem.created
							}}
						</p>
					</div>
				</div>

				<div class="tabContainer">
					<AppTabs contentClass="mt-3" justified>
						<AppTab :title="t('openregister', 'Data')" active>
							<pre class="json-display"><!-- do not remove this comment
                                -->{{ objectDataJson }}
                            </pre>
						</AppTab>
						<!--
							The object's own facts, from its `@self` block, grouped by
							the shared widget into Identity, Location, Ownership,
							Lifecycle and Archiving. This is the only place OR's own UI
							draws the resolved archival decision (`@self._retention`):
							appraisal, retention period, disposal date and record
							state. It is the same widget dossiq and the other leaf
							apps mount, deliberately: a second, OR-local rendering of
							those facts would drift from theirs the first time the
							resolver's vocabulary moves, which it already has once
							(openregister#3584).
						-->
						<AppTab :title="t('openregister', 'Metadata')">
							<CnObjectMetadataWidget
								:objectData="objectStore.objectItem" />
						</AppTab>
						<!--
							Both relation tabs read the /uses and /used endpoints
							rather than the raw relation map on the object. The map
							holds a property path and a uuid, which is what the Uses
							tab used to show; the endpoints resolve the far object
							AND say what the link is called from this side, so the
							same row reads "blocks" here and "blocked by" over
							there (relation-types-with-inverses).
						-->
						<AppTab
							:title="t('openregister', 'Uses')"
							@activate="openTab('relations')">
							<div v-if="objectStore.uses?.results?.length">
								<ObjectRelationItem
									v-for="(relation, key) in objectStore.uses
										.results"
									:key="`uses-${relationKey(relation, key)}`"
									:name="relationTitle(relation)"
									:subname="relationLabel(relation)" />
							</div>
							<div v-else class="tabPanel">
								{{ t('openregister', 'No relations found') }}
							</div>
						</AppTab>
						<AppTab
							:title="t('openregister', 'Used by')"
							@activate="openTab('relations')">
							<div v-if="objectStore.used?.results?.length">
								<ObjectRelationItem
									v-for="(relation, key) in objectStore.used
										.results"
									:key="`used-${relationKey(relation, key)}`"
									:name="relationTitle(relation)"
									:subname="relationLabel(relation)" />
								<CnPagination
									v-if="
										!relationsLoading
										&& objectStore.used?.total
											> pagination.relations.limit
									"
									class="tabPagination"
									:currentPage="pagination.relations.currentPage"
									:totalPages="relationsTotalPages"
									:totalItems="objectStore.used?.total"
									:currentPageSize="pagination.relations.limit"
									:minItemsToShow="10"
									@pageChanged="
										pagination.relations.currentPage = $event
									"
									@pageSizeChanged="onRelationsPageSizeChanged" />
							</div>
							<div v-else class="tabPanel">
								{{ t('openregister', 'No relations found') }}
							</div>
						</AppTab>
						<!--
							The reverse view (objects-as-the-hinge-between-cases):
							the records that point at this object, grouped by
							schema, each with its status and when it last changed.
							The Used by tab above lists them flat and ungrouped;
							this one is what makes an address readable as a
							history rather than a list of uuids.
						-->
						<AppTab
							v-if="relationContext"
							:title="t('openregister', 'Referenced by')">
							<ReferencedByTab
								:register="relationContext.register"
								:schema="relationContext.schema"
								:objectId="relationContext.id" />
						</AppTab>
						<AppTab
							:title="t('openregister', 'Files')"
							@activate="openTab('files')">
							<template #title>
								{{ t('openregister', 'Files') }}
								<NcCounterBubble
									v-if="unreadBadges.files"
									class="tab-unread"
									:count="unreadBadges.files" />
							</template>
							<NcButton
								@click="openFolder(objectStore.objectItem.folder)">
								<template #icon>
									<FolderOutline :size="20" />
								</template>
								{{ t('openregister', 'Open folder') }}
							</NcButton>

							<div v-if="objectStore.files?.results?.length > 0">
								<NcListItem
									v-for="(attachment, i) in objectStore.files
										?.results"
									:key="`${attachment}${i}`"
									:name="attachment.name ?? attachment?.title"
									:bold="false"
									:active="activeAttachment === attachment.id"
									:forceDisplayActions="true"
									@click="
										() => {
											if (activeAttachment === attachment.id)
												activeAttachment = null
											else activeAttachment = attachment.id
										}
									">
									<template #icon>
										<ExclamationThick
											v-if="
												!attachment.accessUrl
												|| !attachment.downloadUrl
											"
											class="warningIcon"
											:size="44" />
										<FileOutline
											v-else
											class="publishedIcon"
											disableMenu
											:size="44" />
									</template>

									<template #details>
										<span>{{
											formatFileSize(attachment?.size)
										}}</span>
									</template>
									<template #indicator>
										<div class="fileLabelsContainer">
											<span
												v-for="label of attachment.labels"
												:key="label"
												class="fileLabel">
												{{ label }}
											</span>
										</div>
									</template>
									<template #subname>
										{{
											attachment?.type
											|| t('openregister', 'No type')
										}}
										<!-- The SHA-256 sealed when the file was published (published-file-digest 2.5). -->
										<span
											v-if="
												attachment?.publishedDigest?.sha256
											"
											class="fileDigest"
											:title="
												attachment.publishedDigest.sha256
											">
											{{
												`SHA-256 ${attachment.publishedDigest.sha256.slice(0, 12)}…`
											}}
										</span>
									</template>
									<template #actions>
										<NcActionButton
											closeAfterClick
											@click="openFile(attachment)">
											<template #icon>
												<OpenInNew :size="20" />
											</template>
											{{ t('openregister', 'View file') }}
										</NcActionButton>
									</template>
								</NcListItem>

								<CnPagination
									v-if="
										!fileLoading
										&& objectStore.files?.total
											> pagination.files.limit
									"
									class="tabPagination"
									:currentPage="pagination.files.currentPage"
									:totalPages="filesTotalPages"
									:totalItems="objectStore.files?.total"
									:currentPageSize="pagination.files.limit"
									:minItemsToShow="10"
									@pageChanged="
										pagination.files.currentPage = $event
									"
									@pageSizeChanged="onFilesPageSizeChanged" />
							</div>

							<div v-if="objectStore.files?.results?.length === 0">
								{{ t('openregister', 'No attachments yet') }}
							</div>

							<div
								v-if="
									objectStore.files?.results?.length !== 0
									&& !objectStore.files?.results?.length > 0
									&& fileLoading
								">
								<NcLoadingIcon
									:size="64"
									class="loadingIcon"
									appearance="dark"
									:name="
										t('openregister', 'Loading attachments…')
									" />
							</div>
						</AppTab>
						<AppTab :title="t('openregister', 'Syncs')">
							<template #title>
								{{ t('openregister', 'Syncs') }}
								<NcCounterBubble
									v-if="unreadBadges.syncs"
									class="tab-unread"
									:count="unreadBadges.syncs" />
							</template>
							<div class="tabPanel">
								{{ t('openregister', 'No synchronizations found') }}
							</div>
						</AppTab>
						<AppTab
							v-if="relationContext && linkedTypeShown('email')"
							:title="t('openregister', 'Emails')">
							<template #title>
								{{ t('openregister', 'Emails') }}
								<NcCounterBubble
									v-if="unreadBadges.emails"
									class="tab-unread"
									:count="unreadBadges.emails" />
							</template>
							<EmailsTab
								:register="relationContext.register"
								:schema="relationContext.schema"
								:objectId="relationContext.id" />
						</AppTab>
						<AppTab
							v-if="relationContext && linkedTypeShown('calendar')"
							:title="t('openregister', 'Events')">
							<template #title>
								{{ t('openregister', 'Events') }}
								<NcCounterBubble
									v-if="unreadBadges.events"
									class="tab-unread"
									:count="unreadBadges.events" />
							</template>
							<EventsTab
								:register="relationContext.register"
								:schema="relationContext.schema"
								:objectId="relationContext.id" />
						</AppTab>
						<AppTab
							v-if="relationContext && linkedTypeShown('contacts')"
							:title="t('openregister', 'Contacts')">
							<template #title>
								{{ t('openregister', 'Contacts') }}
								<NcCounterBubble
									v-if="unreadBadges.contacts"
									class="tab-unread"
									:count="unreadBadges.contacts" />
							</template>
							<ContactsTab
								:register="relationContext.register"
								:schema="relationContext.schema"
								:objectId="relationContext.id" />
						</AppTab>
						<AppTab
							v-if="relationContext && linkedTypeShown('deck')"
							:title="t('openregister', 'Deck')">
							<template #title>
								{{ t('openregister', 'Deck') }}
								<NcCounterBubble
									v-if="unreadBadges.deck"
									class="tab-unread"
									:count="unreadBadges.deck" />
							</template>
							<DeckTab
								:register="relationContext.register"
								:schema="relationContext.schema"
								:objectId="relationContext.id" />
						</AppTab>
						<AppTab
							v-if="relationContext"
							:title="t('openregister', 'Relations')">
							<RelationsTab
								:register="relationContext.register"
								:schema="relationContext.schema"
								:objectId="relationContext.id" />
						</AppTab>
						<!--
							Tasks (record-tasks-tab): the flow tasks anchored on this
							record, from the library's tab with the flow-task source.
							It lists GET /api/flow-tasks?objectUuid=, creates with the
							record as anchor and shows only the verbs each row's `can`
							allows. VTODO reminders stay in the Integrations tab (D-3).
						-->
						<AppTab
							v-if="relationContext"
							data-testid="record-tasks-tab">
							<template #title>
								{{ t('openregister', 'Tasks') }}
								<NcCounterBubble
									v-if="openTaskCount"
									:count="openTaskCount"
									data-testid="record-tasks-count" />
							</template>
							<CnTasksTab
								source="flow-tasks"
								:objectId="String(relationContext.id)"
								:register="String(relationContext.register)"
								:schema="String(relationContext.schema)"
								@count="onTaskCount" />
						</AppTab>
						<AppTab
							v-if="
								relationContext
								&& (integrationProviders?.length || 0) > 0
							"
							:title="t('openregister', 'Integrations')">
							<!--
								Registry-driven integration surface. Renders the tabbed
								CnIntegrationWidget (nc-vue, ADR-019/024) — one app-faithful
								tab per advertised IntegrationProvider, with the app icon +
								brand accent on the active tab, the bespoke per-leaf content
								(provider.tab) in the active panel, and an NcEmptyContent
								set-up state (app icon + "{App} not available" + docs link)
								for any integration whose backing app is missing or
								unconfigured (Phase J-B availability capability).

								This SUPERSEDES the previous hand-rolled BTabs pills +
								`provider.tab || CnIntegrationTab` dispatch, which rendered a
								flat generic surface that erased each app's visual identity.
								The widget reads the same useIntegrationRegistry() singleton
								that OR's bootstrap (main.js) populates, so every registered
								leaf (5 built-ins + xwiki + 18 leaves) still becomes a
								deterministic Playwright target with no consumer-app wiring.
							-->
							<CnIntegrationWidget
								:register="String(relationContext.register)"
								:schema="String(relationContext.schema)"
								:objectId="String(relationContext.id)"
								:include="integrationInclude"
								surface="detail-page" />
						</AppTab>
						<!--
							Shares (group 6.2). The tab is gated on relationContext
							rather than rendered unconditionally: CnObjectAccessTab
							declares register / schema / objectId as REQUIRED, and it
							issues its first GET on mount. Rendered against a
							half-populated object it would both throw the missing-prop
							warnings and fire a request at
							`/api/objects/undefined/undefined/undefined/shares`.

							The component owns the scope switch as well as the grant
							list, so this one tab is the whole per-object access
							surface — the ceiling rule (a share never exceeds the
							sharer's own access) and the file coupling (a grant on the
							object also reaches the files in its folder) are enforced
							server-side and explained in the component's own hints.
						-->
						<AppTab
							v-if="relationContext"
							:title="t('openregister', 'Shares')">
							<CnObjectAccessTab
								:register="String(relationContext.register)"
								:schema="String(relationContext.schema)"
								:objectId="String(relationContext.id)" />
						</AppTab>
						<!--
							Access links (#4061): share this object by link with
							someone who has no account, and manage the links made.
						-->
						<AppTab
							v-if="relationContext"
							:title="t('openregister', 'Access links')">
							<ObjectAccessLinks
								:objectId="String(relationContext.id)" />
						</AppTab>
						<AppTab
							v-if="objectStore.auditTrails"
							:title="t('openregister', 'Audit trails')"
							@activate="openTab('auditTrails')">
							<!--
								The flow runs that changed this object
								(flow-object-attribution), from its audit rows. A
								pruned run is still listed by its identifiers.
							-->
							<section
								v-if="flowRuns.length"
								class="objectFlowRuns"
								data-testid="object-flow-runs">
								<h3>{{ t('openregister', 'Runs') }}</h3>
								<ul>
									<li
										v-for="flowRun in flowRuns"
										:key="flowRun.run">
										<router-link
											:to="{
												name: 'flow-run-detail',
												params: { uuid: flowRun.run },
											}">
											{{
												t('openregister', 'Run {id}', {
													id: flowRun.run.slice(0, 8),
												})
											}}
										</router-link>
										<span
											v-if="flowRun.nodes.length"
											class="objectFlowRuns__nodes"
											>{{ flowRun.nodes.join(' › ') }}</span
										>
										<span
											v-if="flowRun.lastAt"
											class="objectFlowRuns__when"
											>{{
												new Date(
													flowRun.lastAt,
												).toLocaleString()
											}}</span
										>
									</li>
								</ul>
							</section>
							<div v-if="objectStore.auditTrails?.results?.length">
								<NcListItem
									v-for="(auditTrail, key) in objectStore
										.auditTrails?.results"
									:key="key"
									:name="
										new Date(auditTrail.created).toLocaleString()
									"
									:bold="false"
									:details="auditTrail.action"
									:counterNumber="
										auditFieldCount(auditTrail)
									"
									:forceDisplayActions="true">
									<template #icon>
										<TimelineQuestionOutline
											disableMenu
											:size="44" />
									</template>
									<template #subname>
										{{ auditTrail.userName }}
										<template v-if="auditReason(auditTrail)">
											· {{ auditReason(auditTrail) }}
										</template>
									</template>
									<template #actions>
										<NcActionButton
											closeAfterClick
											@click="
												() => {
													objectStore.setAuditTrailItem(
														auditTrail,
													)
													navigationStore.setModal(
														'viewObjectAuditTrail',
													)
												}
											">
											<template #icon>
												<Eye :size="20" />
											</template>
											{{ t('openregister', 'View details') }}
										</NcActionButton>
									</template>
								</NcListItem>
								<CnPagination
									v-if="
										!auditTrailLoading
										&& objectStore.auditTrails?.total
											> pagination.auditTrails.limit
									"
									class="tabPagination"
									:currentPage="pagination.auditTrails.currentPage"
									:totalPages="auditTrailsTotalPages"
									:totalItems="objectStore.auditTrails?.total"
									:currentPageSize="pagination.auditTrails.limit"
									:minItemsToShow="10"
									@pageChanged="
										pagination.auditTrails.currentPage = $event
									"
									@pageSizeChanged="
										onAuditTrailsPageSizeChanged
									" />
							</div>
							<div v-if="!objectStore.auditTrails?.results?.length">
								{{ t('openregister', 'No audit trails found') }}
							</div>
						</AppTab>
						<!--
							Drafts (records-draft-versions 5.1, 5.2): named drafts of
							this object beside the published version. Edit, compare,
							preview, promote and discard; a promotion replaces the
							published object shown here.
						-->
						<AppTab
							v-if="relationContext"
							:title="t('openregister', 'Drafts')">
							<DraftsTab
								:register="relationContext.register"
								:schema="relationContext.schema"
								:objectId="relationContext.id"
								:published="objectStore.objectItem"
								@promoted="objectStore.setObjectItem($event)" />
						</AppTab>
					</AppTabs>
				</div>
			</div>
		</div>
	</div>
</template>

<script>
import {
	CnFollowToggle,
	CnIntegrationWidget,
	CnObjectAccessTab,
	CnObjectMetadataWidget,
	CnPagination,
	useIntegrationRegistry,
} from '@conduction/nextcloud-vue'
// The library's root entry does not export CnTasksTab (only CnObjectSidebar
// from its folder), so a named import from '@conduction/nextcloud-vue' is
// undefined and the Tasks tab rendered an empty <cntaskstab> element. Import
// the component file directly, as App.vue does for CnObjectSidebar.
// @spec openspec/changes/archive/2026-12-05-record-tasks-tab/tasks.md#task-2.2
import CnTasksTab from '@conduction/nextcloud-vue/dist/esm/components/CnObjectSidebar/CnTasksTab.vue.js'
import { getCurrentUser } from '@nextcloud/auth'
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import {
	NcActionButton,
	NcActions,
	NcButton,
	NcCounterBubble,
	NcListItem,
	NcLoadingIcon,
	NcNoteCard,
} from '@nextcloud/vue'
import { computed } from 'vue'
import DotsHorizontal from 'vue-material-design-icons/DotsHorizontal.vue'
import EmailMarkAsUnread from 'vue-material-design-icons/EmailMarkAsUnread.vue'
import ExclamationThick from 'vue-material-design-icons/ExclamationThick.vue'
import Eye from 'vue-material-design-icons/Eye.vue'
import FileOutline from 'vue-material-design-icons/FileOutline.vue'
import FilePdfBox from 'vue-material-design-icons/FilePdfBox.vue'
import FolderOutline from 'vue-material-design-icons/FolderOutline.vue'
import LockOpenOutline from 'vue-material-design-icons/LockOpenOutline.vue'
import LockOutline from 'vue-material-design-icons/LockOutline.vue'
import OpenInNew from 'vue-material-design-icons/OpenInNew.vue'
import Pencil from 'vue-material-design-icons/Pencil.vue'
import SendOutline from 'vue-material-design-icons/SendOutline.vue'
import TimelineQuestionOutline from 'vue-material-design-icons/TimelineQuestionOutline.vue'
import Translate from 'vue-material-design-icons/Translate.vue'
import TrashCanOutline from 'vue-material-design-icons/TrashCanOutline.vue'
import ObjectAccessLinks from '../../components/access-links/ObjectAccessLinks.vue'
import DraftsTab from '../../components/object-drafts/DraftsTab.vue'
import PendingChangePanel from '../../components/object-drafts/PendingChangePanel.vue'
import ContactsTab from '../../components/object-relations/ContactsTab.vue'
import DeckTab from '../../components/object-relations/DeckTab.vue'
import EmailsTab from '../../components/object-relations/EmailsTab.vue'
import EventsTab from '../../components/object-relations/EventsTab.vue'
import ReferencedByTab from '../../components/object-relations/ReferencedByTab.vue'
import RelationsTab from '../../components/object-relations/RelationsTab.vue'
import AppTab from '../../components/tabs/AppTab.vue'
import AppTabs from '../../components/tabs/AppTabs.vue'
import ObjectRelationItem from './ObjectRelationItem.vue'
import * as nextcloudFiles from '../../composables/nextcloudFiles.js'
import { changeReasonOf, fieldChangesOf } from '../../modals/objectAuditTrail/auditChangeReason.js'
import { ensureTypeWithSlugs, slugsOfPair } from '../../store/objectTypeSlugs.js'
import {
	navigationStore,
	objectStore,
	registerStore,
	schemaStore,
} from '../../store/store.js'
import {
	integrationInclude,
	linkedTypeShown,
	schemaLinkedTypes,
} from './linkedTypeTabs.js'
import { breaksLock } from './lockBreak.js'
import { objectDataJson } from './objectDataJson.js'
import { flowRunsOf } from './objectFlowRuns.js'
import { handoffsPath, offeredHandoffs } from './objectHandoffs.js'
import {
	canTranslate,
	registerLanguages,
	sameRecord,
	translatableProperties,
	withAllLanguages,
	withTranslations,
} from './objectTranslation.js'
import {
	fetchRecordCan,
	followProps,
	recordAddress,
	schemaMatches,
	schemaNotifiesWatchers,
	sendReadState,
	unreadBadges,
} from './recordFollow.js'
import { downloadRecordPdf } from './recordPdf.js'

/**
 * Register the live target's object type with the store, once, with the
 * register and schema slugs the stores hold, so the list's live collection
 * subscription to the same type does not read them again.
 *
 * @param {object} target The live target: its type and its register and schema
 * @return {void}
 * @spec openspec/changes/archive/2026-12-11-object-page-shares-its-context-reads/tasks.md
 */
function registerLiveType(target) {
	const { register, schema } = target.ctx
	const slugs = slugsOfPair(
		{ register: registerStore?.registerItem, schema: schemaStore?.schemaItem },
		{ register, schema },
	)
	ensureTypeWithSlugs(objectStore, { type: target.type, register, schema, slugs })
}

/**
 * The live-updates state the view starts from.
 *
 * Live-updates handle for the or-object-{uuid} subscription of the
 * currently opened object (adopt-live-updates-ui). Managed by
 * syncLiveSubscription(); liveKey is `${type}::${uuid}` so a re-render for
 * the same object is a no-op. livePendingKey marks an in-flight subscribe so
 * a concurrent same-key call doesn't double-subscribe; liveEpoch invalidates
 * in-flight resolutions after a release (object switch / destroy).
 *
 * @return {object} The state.
 */
function liveState() {
	return {
		liveHandle: null,
		liveKey: '',
		livePendingKey: '',
		liveEpoch: 0,
		liveUnwatch: null,
	}
}

/**
 * The pages the files, audit trail and relations tabs start on.
 *
 * Guard against the race where deep-link navigation primes
 * objectStore.objectItem before its sub-resource plugins (filesPlugin /
 * auditTrailsPlugin / relationsPlugin) have populated their backing state.
 * Under the original click-through nav flow these are always set by the time
 * the user opens an object's detail; the deep-link route
 * (/objects/:register/:schema/:id) skips that warm-up.
 *
 * @return {object} The pagination per tab.
 */
function initialPagination() {
	return {
		files: tabPage(objectStore.files?.page),
		auditTrails: tabPage(objectStore.auditTrails?.page),
		relations: tabPage(objectStore.used?.page),
	}
}

/**
 * What the page knows about the open record beside the record itself: whether
 * it was marked read, what the Follow toggle, the Tasks badge, the Translate
 * action and the handoff menu need.
 *
 * @return {object} The state.
 */
function recordState() {
	return {
		readMarkedFor: null,
		// What the Follow toggle needs beside the record (D-4, D-6), for followContext.id.
		followContext: { id: null, notifies: null, can: null },
		// Open flow tasks on this record, for the Tasks tab badge; null until known.
		openTaskCount: null,
		// The register's languages and the schema's translatable properties, for the Translate action.
		translation: noTranslation(),
		handoffs: noHandoffs(),
		handoffBusy: false,
		// The schema's configuration.linkedTypes as registry ids; null shows every integration.
		linkedTypes: null,
	}
}

/**
 * The Translate facts of a page that may not translate: no languages, nothing translatable.
 *
 * @return {{key: string, languages: Array, translatable: Array}} The empty facts.
 */
function noTranslation() {
	return { key: '', languages: [], translatable: [] }
}

/**
 * The handoff menu of a page that offers none.
 *
 * @return {{key: string, items: Array}} The empty menu.
 */
function noHandoffs() {
	return { key: '', items: [] }
}

/**
 * A field of the record, from its `@self` block or, for an item handed in
 * flattened, from the item itself.
 *
 * @param {object} item The record.
 * @param {string} field The field name.
 * @return {unknown} The value, or undefined.
 */
function selfField(item, field) {
	return (item['@self'] || {})[field] ?? item[field]
}

/**
 * Whether a value is an object that is not null and not an array.
 *
 * @param {unknown} value The value.
 * @return {boolean} True for a plain object.
 */
function isPlainObject(value) {
	return value !== null && typeof value === 'object' && !Array.isArray(value)
}

/**
 * The lock notice text for a lock. A lock taken without a duration has no
 * expiration, so the notice leaves out the 'until' part then.
 *
 * @param {object} lock The lock: user, process and expiration.
 * @return {string} The notice.
 */
function lockNoticeText(lock) {
	const date = lockExpiry(lock)
	return lock.process ? processLockNotice(lock, date) : plainLockNotice(lock, date)
}

/**
 * The lock notice for a lock taken for a process.
 *
 * @spec exclude presentation helper
 * @param {object} lock The lock.
 * @param {string} date The expiry text, or ''.
 * @return {string} The notice.
 */
function processLockNotice(lock, date) {
	return date
		? t(
				'openregister',
				'This object is locked by {user} for process {process} until {date}',
				{ user: lock.user, process: lock.process, date },
			)
		: t(
				'openregister',
				'This object is locked by {user} for process {process}',
				{ user: lock.user, process: lock.process },
			)
}

/**
 * The lock notice for a lock taken without a process.
 *
 * @spec exclude presentation helper
 * @param {object} lock The lock.
 * @param {string} date The expiry text, or ''.
 * @return {string} The notice.
 */
function plainLockNotice(lock, date) {
	return date
		? t('openregister', 'This object is locked by {user} until {date}', {
				user: lock.user,
				date,
			})
		: t('openregister', 'This object is locked by {user}', { user: lock.user })
}

/**
 * When a lock expires, as local text; '' without a (valid) expiration.
 *
 * @param {object} lock The lock.
 * @return {string} The date and time.
 */
function lockExpiry(lock) {
	const expires = lock.expiration ? new Date(lock.expiration) : null
	return expires && !Number.isNaN(expires.getTime())
		? expires.toLocaleString()
		: ''
}

/**
 * What a finished handoff says: queued when no app can receive it yet, else
 * handed over.
 *
 * @param {object} data The handoff answer.
 * @param {object} handoff The handoff entry.
 * @return {string} The message.
 */
function handoffDoneMessage(data, handoff) {
	if (data?.status === 'parked') {
		return t(
			'openregister',
			'Queued until an app that can receive {kind} is installed.',
			{ kind: handoff.kind },
		)
	}
	return t('openregister', 'Handed over to {provider}.', {
		provider: handoff.provider || handoff.kind,
	})
}

/**
 * What the Translate action needs: the register's languages and the schema's
 * translatable properties.
 *
 * @param {{register: string|number, schema: string|number}} ctx The record.
 * @return {Promise<{languages: Array, translatable: Array}>} The facts.
 */
async function translationFacts(ctx) {
	const [register, schema] = await Promise.all([
		translationRegister(ctx),
		translationSchema(ctx),
	])
	return {
		languages: registerLanguages(register),
		translatable: translatableProperties(schema),
	}
}

/**
 * The record's register, for the Translate action. The page has loaded it into
 * the store already, or is reading it (a deep link's list context): take it
 * from there, and ask the server only for one that is neither (another record's).
 *
 * @param {{register: string|number}} ctx The record.
 * @return {object|Promise<object>} The register.
 */
function translationRegister(ctx) {
	return (
		sameRecord(registerStore.registerItem, ctx.register)
		|| registerStore.registerRead(ctx.register)
		|| readV1('registers', ctx.register)
	)
}

/**
 * The record's schema, for the Translate action, read the way translationRegister reads the register.
 *
 * @param {{schema: string|number}} ctx The record.
 * @return {object|Promise<object>} The schema.
 */
function translationSchema(ctx) {
	return (
		sameRecord(schemaStore.schemaItem, ctx.schema)
		|| schemaStore.schemaRead(ctx.schema)
		|| readV1('schemas', ctx.schema)
	)
}

/**
 * The handoffs a record's schema declares.
 *
 * @param {{register: string|number, schema: string|number, id: string}} ctx The record.
 * @return {Promise<Array<object>>} The handoffs; none when the answer lists none.
 */
async function readHandoffs(ctx) {
	const { data } = await axios.get(generateUrl(handoffsPath(ctx)))
	return Array.isArray(data?.handoffs) ? data.handoffs : []
}

/**
 * The API path of a lock action on one record.
 *
 * @spec exclude URL builder
 * @param {{register: string|number, schema: string|number, id: string}} ctx The record.
 * @param {string} action `unlock` or `lock/break`.
 * @return {string} The path.
 */
function lockActionPath(ctx, action) {
	const parts = [ctx.register, ctx.schema, ctx.id].map(encodeURIComponent)
	return `/apps/openregister/api/v1/objects/${parts.join('/')}/${action}`
}

/**
 * The record with its lock cleared.
 *
 * @spec exclude pure record transform
 * @param {object} item The record.
 * @return {object} The unlocked copy.
 */
function unlockedItem(item) {
	return {
		...item,
		locked: null,
		'@self': { ...(item['@self'] || {}), locked: null },
	}
}

/**
 * The query that counts the open flow tasks anchored on a record.
 *
 * @spec exclude request builder
 * @param {{id: string|number}} context The record's context.
 * @return {object} The query params.
 */
function openTasksParams(context) {
	return {
		objectUuid: String(context.id),
		scope: 'all',
		isTerminal: 'false',
		limit: 1,
	}
}

/**
 * Ask the server how many open flow tasks a record has.
 *
 * @spec exclude request helper
 * @param {{id: string|number}} context The record's context.
 * @return {Promise<number|null>} The count, or null when the read failed.
 */
async function fetchOpenTaskCount(context) {
	try {
		const { data } = await axios.get(
			generateUrl('/apps/openregister/api/v1/flow-tasks'),
			{ params: openTasksParams(context) },
		)
		return Number(data?.total) || 0
	} catch {
		return null
	}
}

/**
 * Tell the user the translations could not be saved.
 *
 * @spec exclude presentation helper
 * @return {void}
 */
function showTranslationSaveError() {
	showError(
		t('openregister', 'The translations could not be saved on the object.'),
	)
}

/**
 * Tell the user a request failed.
 *
 * @spec exclude presentation helper
 * @param {object} error The thrown error.
 * @return {void}
 */
function showFailure(error) {
	showError(t('openregister', 'Failed: {error}', { error: failureMessage(error) }))
}

/**
 * The message of a failed request: the server's own, else the error's.
 *
 * @param {object} error The thrown error.
 * @return {string} The message, or ''.
 */
function failureMessage(error) {
	return error?.response?.data?.message || error?.message || ''
}

/**
 * The address of one record of the object API.
 *
 * @param {{register: string|number, schema: string|number}} ctx The register and schema.
 * @param {string} uuid The record.
 * @return {string} The URL.
 */
function objectUrl(ctx, uuid) {
	return generateUrl(
		`/apps/openregister/api/objects/${encodeURIComponent(ctx.register)}/${encodeURIComponent(ctx.schema)}/${encodeURIComponent(uuid)}`,
	)
}

/**
 * Read a register or schema through the v1 API.
 *
 * @param {string} kind `registers` or `schemas`.
 * @param {string|number} id Its id.
 * @return {Promise<object>} The answer's data.
 */
function readV1(kind, id) {
	return axios
		.get(
			generateUrl(
				`/apps/openregister/api/v1/${kind}/${encodeURIComponent(id)}`,
			),
		)
		.then(({ data }) => data)
}

/**
 * A tab's pagination: 200 per page, from the stored page or the first.
 *
 * @param {number|undefined} page The page the store holds
 * @return {{limit: number, currentPage: number}} The pagination
 */
function tabPage(page) {
	return {
		limit: 200,
		currentPage: page || 1,
	}
}

export default {
	name: 'ObjectDetails',
	components: {
		NcActions,
		NcActionButton,
		NcListItem,
		NcNoteCard,
		NcButton,
		NcCounterBubble,
		NcLoadingIcon,
		AppTabs,
		AppTab,
		CnFollowToggle,
		CnPagination,
		CnTasksTab,
		DotsHorizontal,
		EmailMarkAsUnread,
		Pencil,
		SendOutline,
		Translate,
		TrashCanOutline,
		TimelineQuestionOutline,
		Eye,
		LockOutline,
		LockOpenOutline,
		FolderOutline,
		FileOutline,
		FilePdfBox,
		ExclamationThick,
		OpenInNew,
		EmailsTab,
		EventsTab,
		ContactsTab,
		DeckTab,
		RelationsTab,
		ReferencedByTab,
		DraftsTab,
		PendingChangePanel,
		CnIntegrationWidget,
		CnObjectAccessTab,
		CnObjectMetadataWidget,
		ObjectAccessLinks,
		ObjectRelationItem,
	},

	/**
	 * Composition-API setup: expose the integration-provider registry and
	 * template helpers to the Options-API template.
	 *
	 * @spec exclude UI plumbing — registry snapshot and template helper exposure
	 * @return {object}
	 */
	setup() {
		// Reactive snapshot of every IntegrationProvider registered through
		// nc-vue's in-page registry — drained from window.OCA.OpenRegister
		// once main.js has called installIntegrationRegistry() +
		// registerBuiltinIntegrations() + registerLeafIntegrations(). Used
		// ONLY by the "Integrations" BTab's v-if guard, so the tab is hidden
		// when no provider is registered; CnIntegrationWidget reads the same
		// singleton itself to render the tab strip + per-leaf panels.
		//
		// IMPORTANT: This setup() block lives in the Options-API <script>
		// block. A previous version of this file also had a leading
		// <script setup> block — Vue's SFC compiler silently drops the
		// Options-API setup() when both co-exist, so useIntegrationRegistry()
		// never ran and integrationProviders stayed empty. The duplicate
		// block has been removed; the template-level helpers (t / objectStore
		// / navigationStore) that previously lived in <script setup> are now
		// re-exposed here so the template keeps working.
		const { integrations } = useIntegrationRegistry()
		const integrationProviders = computed(() => integrations.value || [])
		return {
			integrationProviders,
			t,
			objectStore,
			navigationStore,
		}
	},

	data() {
		return {
			currentActiveObject: undefined,
			...liveState(),
			auditTrailLoading: false,
			auditTrails: [],
			relationsLoading: false,
			activeAttachment: null,
			fileLoading: false,
			pagination: initialPagination(),
			// The tabs whose lists this page reads: a tab's list is read when it is first opened, not on mount.
			openedTabs: { files: false, relations: false, auditTrails: false },
			...recordState(),
		}
	},

	computed: {
		/**
		 * The integrations the Integrations widget may show: those the
		 * schema's linkedTypes lists, plus every one it does not govern.
		 *
		 * @spec openspec/specs/integration-calendar/spec.md
		 * @return {string[]|null}
		 */
		integrationInclude() {
			return integrationInclude(this.integrationProviders, this.linkedTypes)
		},

		/**
		 * What the Data tab prints: the record's properties without `@self`.
		 *
		 * @spec openspec/changes/object-data-tab-shows-the-data/tasks.md
		 * @return {string}
		 */
		objectDataJson() {
			return objectDataJson(objectStore.objectItem)
		},

		/**
		 * The register and schema the Translate action is judged on, as one key.
		 *
		 * @return {string} `<register>-<schema>`, or '' without a record.
		 * @spec openspec/changes/ai-translation-with-a-glossary/tasks.md
		 */
		translationKey() {
			const ctx = this.relationContext
			return ctx ? `${ctx.register}-${ctx.schema}` : ''
		},

		/**
		 * The record the handoff list belongs to: register, schema and id.
		 *
		 * @return {string}
		 * @spec openspec/specs/semantic-object-handoff/spec.md
		 */
		handoffKey() {
			const ctx = this.relationContext
			return ctx ? `${ctx.register}-${ctx.schema}-${ctx.id}` : ''
		},

		/**
		 * The handoff entries of the actions menu, for the shown record only.
		 *
		 * @return {Array<object>}
		 * @spec openspec/specs/semantic-object-handoff/spec.md
		 */
		offeredHandoffs() {
			if (this.handoffs.key === '' || this.handoffs.key !== this.handoffKey) {
				return []
			}
			return offeredHandoffs(this.handoffs.items)
		},

		/**
		 * Whether the Translate action is shown: an administrator, on a schema
		 * with a translatable property in a register with more than one language.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/ai-translation-with-a-glossary/tasks.md
		 */
		canTranslateObject() {
			return (
				this.translation.key !== ''
				&& this.translation.key === this.translationKey
				&& canTranslate({
					isAdmin: getCurrentUser()?.isAdmin === true,
					languages: this.translation.languages,
					translatable: this.translation.translatable,
				})
			)
		},

		/**
		 * The flow runs that changed this object, from its loaded audit rows.
		 *
		 * @return {Array<object>} The runs, newest first.
		 *
		 * @spec openspec/changes/archive/2026-11-30-flow-object-attribution/tasks.md#7-frontend
		 */
		flowRuns() {
			return flowRunsOf(objectStore.auditTrails?.results)
		},

		/**
		 * The Follow toggle's props from the record's `@self`, or null when
		 * the record has no address (design D-1, D-6).
		 *
		 * @spec openspec/changes/archive/2026-12-05-record-star-follow-and-unread-on-screen/tasks.md
		 * @return {object|null}
		 */
		followToggle() {
			const item = objectStore?.objectItem
			const context =
				this.followContext.id === recordAddress(item)?.id
					? this.followContext
					: {}
			return followProps(item, context)
		},

		/**
		 * The unread count per tab from the record's `@self.unreadCounts`,
		 * shown as a badge on the tab (task 2.3).
		 *
		 * @spec openspec/changes/archive/2026-12-05-record-star-follow-and-unread-on-screen/specs/object-read-state/spec.md#requirement-opening-a-records-page-marks-it-read-and-badges-its-tabs-req-ors-005
		 * @return {{[key: string]: number}}
		 */
		unreadBadges() {
			return unreadBadges(objectStore?.objectItem)
		},

		/**
		 * The lock on the open record, or null when it is not locked.
		 *
		 * The object API answers the lock in the record's `@self` block; the
		 * bare `locked` key is read too for an item handed in flattened.
		 *
		 * @return {object|null} `{ user, process, expiration, ... }`, or null
		 * @spec openspec/changes/archive/2026-11-30-capability-rows-closing-round/tasks.md
		 */
		lockInfo() {
			const item = objectStore?.objectItem
			const lock = item?.['@self']?.locked ?? item?.locked ?? null
			return isPlainObject(lock) ? lock : null
		},

		/**
		 * The lock notice text. A lock taken without a duration has no
		 * expiration, so the notice leaves out the 'until' part then.
		 *
		 * @return {string} The notice, or '' when the record is not locked.
		 * @spec openspec/changes/archive/2026-11-30-capability-rows-closing-round/tasks.md
		 */
		lockNotice() {
			return this.lockInfo ? lockNoticeText(this.lockInfo) : ''
		},

		/**
		 * Build the (register, schema, id) triple used by the entity-relations
		 * tabs (Emails, Events, Contacts, Deck, Relations). Returns null when
		 * any of the three is missing, so the tabs only render once a saved
		 * object is being viewed.
		 *
		 * @spec exclude UI plumbing — derived view state gating relation tabs
		 * @return {{register:(string|number), schema:(string|number), id:string}|null}
		 */
		relationContext() {
			const item = objectStore?.objectItem
			if (!item) {
				return null
			}

			const context = {
				register: selfField(item, 'register'),
				schema: selfField(item, 'schema'),
				id: selfField(item, 'id') ?? item.uuid,
			}
			return Object.values(context).every(Boolean) ? context : null
		},

		/**
		 * Total page count for the Files tab paginator. CnPagination does not
		 * derive this from totalItems/pageSize, unlike bootstrap-vue's
		 * BPagination which took row/per-page counts only.
		 *
		 * @spec exclude UI plumbing — derived pagination view state
		 * @return {number}
		 */
		filesTotalPages() {
			return (
				Math.ceil(
					(objectStore.files?.total || 0) / this.pagination.files.limit,
				) || 1
			)
		},

		/**
		 * Total page count for the Audit Trails tab paginator.
		 *
		 * @spec exclude UI plumbing — derived pagination view state
		 * @return {number}
		 */
		auditTrailsTotalPages() {
			return (
				Math.ceil(
					(objectStore.auditTrails?.total || 0)
						/ this.pagination.auditTrails.limit,
				) || 1
			)
		},

		/**
		 * Total page count for the Used by (relations) tab paginator.
		 *
		 * @spec exclude UI plumbing — derived pagination view state
		 * @return {number}
		 */
		relationsTotalPages() {
			return (
				Math.ceil(
					(objectStore.used?.total || 0) / this.pagination.relations.limit,
				) || 1
			)
		},
	},

	watch: {
		handoffKey: {
			/**
			 * Read the record's handoffs when another record is shown.
			 *
			 * @spec openspec/specs/semantic-object-handoff/spec.md
			 * @return {void}
			 */
			handler() {
				this.loadHandoffs()
			},

			immediate: true,
		},

		translationKey: {
			/**
			 * Read the register's languages and the schema's properties when the
			 * record changes register or schema.
			 *
			 * @spec openspec/changes/ai-translation-with-a-glossary/tasks.md
			 * @return {void}
			 */
			handler() {
				this.loadTranslationFacts()
			},

			immediate: true,
		},

		'pagination.files.currentPage': {
			/**
			 * Reload files when the files page changes.
			 *
			 * @spec exclude UI plumbing — pagination watch handler
			 * @return {void}
			 */
			handler() {
				this.getFiles()
			},
		},

		'pagination.auditTrails.currentPage': {
			/**
			 * Reload audit trails when the audit-trails page changes.
			 *
			 * @spec exclude UI plumbing — pagination watch handler
			 * @return {void}
			 */
			handler() {
				this.getAuditTrails()
			},
		},

		'pagination.relations.currentPage': {
			/**
			 * Reload relations when the relations page changes.
			 *
			 * @spec exclude UI plumbing — pagination watch handler
			 * @return {void}
			 */
			handler() {
				this.getRelations()
			},
		},
	},

	/**
	 * Lifecycle hook: load files, audit trails and relations on mount.
	 *
	 * @spec exclude UI plumbing — view-mount data fetch for display only
	 * @return {void}
	 */
	mounted() {
		if (objectStore.objectItem?.id) {
			this.currentActiveObject = objectStore.objectItem?.id
			this.loadOpenedTabs()
			this.markReadAfterRender()
			this.loadFollowContext()
			this.countOpenTasks()
		}
		this.syncLiveSubscription()
	},

	/**
	 * Lifecycle hook: reload sub-resources when the viewed object changes.
	 *
	 * @spec exclude UI plumbing — re-fetch on active-object change
	 * @return {void}
	 */
	updated() {
		if (this.currentActiveObject !== objectStore.objectItem?.id) {
			this.currentActiveObject = objectStore.objectItem?.id
			this.loadOpenedTabs()
			this.countOpenTasks()
			this.syncLiveSubscription()
			this.markReadAfterRender()
			this.loadFollowContext()
		}
	},

	/**
	 * Lifecycle hook: release the live object subscription on unmount.
	 *
	 * @spec openspec/specs/realtime-updates/spec.md
	 * @return {void}
	 */
	beforeUnmount() {
		this.releaseLiveSubscription()
	},

	methods: {
		/**
		 * The reason given for an audit row's change, when there is one.
		 *
		 * @param {object} row The audit trail row.
		 * @return {string|null} The reason.
		 * @spec openspec/specs/content-versioning/spec.md#requirement-version-metadata-must-capture-comprehensive-context
		 */
		auditReason(row) {
			return changeReasonOf(row)
		},

		/**
		 * How many fields an audit row changed, not counting its reason.
		 *
		 * @param {object} row The audit trail row.
		 * @return {number} The number of changed fields.
		 * @spec openspec/specs/content-versioning/spec.md#requirement-version-metadata-must-capture-comprehensive-context
		 */
		auditFieldCount(row) {
			return Object.keys(fieldChangesOf(row)).length
		},

		/**
		 * Whether the record shows an integration's own tab: not when the
		 * schema declares linkedTypes without it.
		 *
		 * @param {string} id The integration's registry id.
		 * @return {boolean}
		 * @spec openspec/specs/integration-calendar/spec.md
		 */
		linkedTypeShown(id) {
			return linkedTypeShown(id, this.linkedTypes)
		},

		/**
		 * Read the handoffs the record's schema declares. A failed read (or a
		 * schema that declares none) leaves the menu without handoff entries.
		 *
		 * @spec openspec/specs/semantic-object-handoff/spec.md
		 * @return {Promise<void>}
		 */
		async loadHandoffs() {
			const key = this.handoffKey
			const ctx = this.relationContext
			this.handoffs = noHandoffs()
			if (!ctx) {
				return
			}
			const items = await readHandoffs(ctx).catch(() => null)
			if (items === null) {
				this.handoffs = noHandoffs()
			} else if (this.handoffKey === key) {
				this.handoffs = { key, items }
			}
		},

		/**
		 * The menu label of one handoff entry: the receiving app's schema when
		 * one is installed, otherwise why it waits.
		 *
		 * @param {object} handoff An entry of offeredHandoffs
		 * @return {string}
		 * @spec openspec/specs/semantic-object-handoff/spec.md
		 */
		handoffLabel(handoff) {
			if (handoff.state === 'available') {
				return t('openregister', 'Hand over to {provider}', {
					provider: handoff.provider || handoff.kind,
				})
			}
			return this.waitingHandoffLabel(handoff)
		},

		/**
		 * The label of a handoff that no installed app can take yet.
		 *
		 * @param {object} handoff An entry of offeredHandoffs
		 * @spec exclude presentation helper
		 * @return {string}
		 */
		waitingHandoffLabel(handoff) {
			if (handoff.state === 'queued') {
				return t(
					'openregister',
					'Waiting for an app that can receive {kind}',
					{ kind: handoff.kind },
				)
			}
			return t('openregister', 'Queue for an app that can receive {kind}', {
				kind: handoff.kind,
			})
		},

		/**
		 * Run one handoff, then show the record again with its new relation.
		 *
		 * @param {object} handoff An entry of offeredHandoffs
		 * @spec openspec/specs/semantic-object-handoff/spec.md
		 * @return {Promise<void>}
		 */
		async executeHandoff(handoff) {
			const ctx = this.relationContext
			if (!ctx || handoff.disabled || this.handoffBusy) {
				return
			}
			this.handoffBusy = true
			try {
				await this.runHandoff(ctx, handoff)
			} finally {
				this.handoffBusy = false
			}
		},

		/**
		 * Post one handoff and say how it went: on success show the record
		 * fresh, on failure read the handoffs again.
		 *
		 * @param {{register: string|number, schema: string|number, id: string}} ctx The record.
		 * @param {object} handoff An entry of offeredHandoffs
		 * @spec openspec/specs/semantic-object-handoff/spec.md
		 * @return {Promise<void>}
		 */
		async runHandoff(ctx, handoff) {
			try {
				const { data } = await axios.post(
					generateUrl(handoffsPath(ctx, handoff.id)),
				)
				showSuccess(handoffDoneMessage(data, handoff))
				await this.reloadAfterHandoff()
			} catch (error) {
				showFailure(error)
				await this.loadHandoffs()
			}
		},

		/**
		 * Show the handed-over record fresh: its status, its relations and
		 * what it can still hand over.
		 *
		 * @spec openspec/specs/semantic-object-handoff/spec.md
		 * @return {Promise<void>}
		 */
		async reloadAfterHandoff() {
			const target = this.liveTarget()
			if (target) {
				const { data } = await axios.get(objectUrl(target.ctx, target.uuid))
				if (data && this.liveTarget()?.key === target.key) {
					objectStore.setObjectItem(data)
				}
			}
			if (this.openedTabs.relations) {
				this.getRelations()
			}
			await this.loadHandoffs()
		},

		/**
		 * Release the lock on the open record, and show it released.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-30-capability-rows-closing-round/tasks.md
		 */
		async unlockRecord() {
			const ctx = this.relationContext
			if (ctx === null) {
				return
			}

			// An administrator freeing another holder's lock breaks it, which the audit trail records.
			const action = breaksLock(this.lockInfo, getCurrentUser())
				? 'lock/break'
				: 'unlock'
			await axios.post(generateUrl(lockActionPath(ctx, action)))
			objectStore.setObjectItem(unlockedItem(objectStore.objectItem))
		},

		/**
		 * Read what the Translate action needs, for administrators only: the
		 * register's languages and the schema's translatable properties. A
		 * failed read leaves the action hidden.
		 *
		 * @spec openspec/changes/ai-translation-with-a-glossary/tasks.md
		 * @return {Promise<void>}
		 */
		async loadTranslationFacts() {
			const key = this.translationKey
			const ctx = this.relationContext
			this.translation = noTranslation()
			if (!ctx || getCurrentUser()?.isAdmin !== true) {
				return
			}
			await this.readTranslationFacts(key, ctx)
		},

		/**
		 * Read the translation facts of a record and keep them while the page
		 * still shows that record; a failed read leaves the action hidden.
		 *
		 * @param {string} key The translation key the read is for
		 * @param {object} ctx The record's register, schema and id
		 * @return {Promise<void>}
		 */
		async readTranslationFacts(key, ctx) {
			try {
				const facts = await translationFacts(ctx)
				if (this.translationKey === key) {
					this.translation = { key, ...facts }
				}
			} catch {
				// The action stays hidden; the page works without it.
				this.translation = noTranslation()
			}
		},

		/**
		 * Open the Translate dialog for this record.
		 *
		 * @spec openspec/changes/ai-translation-with-a-glossary/tasks.md
		 * @return {void}
		 */
		openTranslate() {
			const target = this.liveTarget()
			if (!target) {
				return
			}
			navigationStore.setTransferData({
				uuid: target.uuid,
				languages: this.translation.languages,
				onTranslated: (result) => this.saveTranslations(result),
			})
			navigationStore.setDialog('bulkTranslate')
		},

		/**
		 * Save the translated values on the record, as the bulk-translate
		 * contract asks the caller to, and show the saved record.
		 *
		 * @param {object} result The bulk-translate answer.
		 * @spec openspec/changes/ai-translation-with-a-glossary/tasks.md
		 * @return {Promise<void>}
		 */
		async saveTranslations(result) {
			const target = this.liveTarget()
			if (!target || !withTranslations(objectStore.objectItem, result)) {
				return
			}
			const saved = await this.saveTranslated(target, result)
			if (saved) {
				objectStore.setObjectItem(saved)
				return
			}
			showTranslationSaveError()
		},

		/**
		 * Build the translated record and save it.
		 *
		 * @param {{ctx: object, uuid: string}} target The record.
		 * @param {object} result The bulk-translate answer.
		 * @spec exclude helper of saveTranslations
		 * @return {Promise<object|null>} The saved record, or null.
		 */
		async saveTranslated(target, result) {
			const updated = await this.translatedRecord(target, result)
			return updated ? await this.saveLiveRecord(target, updated) : null
		},

		/**
		 * The record with the translated values, built on every language of the
		 * record, not the page's negotiated strings.
		 *
		 * @param {{ctx: object, uuid: string}} target The record.
		 * @param {object} result The bulk-translate answer.
		 * @return {Promise<object|null>} The record to save, or null when it cannot be built.
		 * @spec openspec/changes/ai-translation-with-a-glossary/tasks.md
		 */
		async translatedRecord(target, result) {
			const base = withAllLanguages(
				objectStore.objectItem,
				await this.allLanguagesOf(target),
				this.translation.translatable,
			)
			return base === null ? null : withTranslations(base, result)
		},

		/**
		 * Save a record of the live target's type.
		 *
		 * @param {{type: string, ctx: object}} target The record.
		 * @param {object} record What to save.
		 * @return {Promise<object|null>} The saved record, or a falsy value when it was not saved.
		 * @spec openspec/changes/ai-translation-with-a-glossary/tasks.md
		 */
		async saveLiveRecord(target, record) {
			registerLiveType(target)
			return objectStore.saveObject(target.type, record)
		},

		/**
		 * The record read again with every language of its translatable fields.
		 *
		 * @param {{ctx: {register: string|number, schema: string|number}, uuid: string}} target The record.
		 * @return {Promise<object|null>} The record, or null when it could not be read.
		 * @spec openspec/specs/register-i18n/spec.md
		 */
		async allLanguagesOf(target) {
			try {
				const response = await axios.get(
					objectUrl(target.ctx, target.uuid),
					{ params: { _translations: 'all' } },
				)
				return response?.data ?? null
			} catch {
				return null
			}
		},

		/**
		 * Mark the shown record read once its data has rendered, once per
		 * record (design D-3). A page without a record (a failed load) sends
		 * nothing.
		 *
		 * @spec openspec/changes/archive/2026-12-05-record-star-follow-and-unread-on-screen/tasks.md
		 * @return {Promise<void>}
		 */
		async markReadAfterRender() {
			const address = recordAddress(objectStore?.objectItem)
			if (address === null || this.readMarkedFor === address.id) {
				return
			}

			this.readMarkedFor = address.id
			await this.$nextTick()
			await sendReadState({ address, method: 'PUT' })
		},

		/**
		 * "Export PDF": download the record's readable fields as a PDF in the
		 * house style; a refusal is shown, not downloaded.
		 *
		 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
		 * @return {Promise<void>}
		 */
		async exportPdf() {
			const address = recordAddress(objectStore?.objectItem)
			if (address === null) {
				return
			}

			const result = await downloadRecordPdf(address)
			if (result.ok === false) {
				showError(
					t('openregister', 'Export failed: {error}', {
						error: result.message,
					}),
				)
			}
		},

		/**
		 * Learn what the Follow toggle needs that the record may not carry:
		 * whether its schema notifies followers (the D-4 tooltip), and, for a
		 * record reached from a list read without it, `@self.can` (D-6). A
		 * failure keeps the toggle's defaults: notifying, no picker.
		 *
		 * @spec openspec/changes/archive/2026-12-05-record-star-follow-and-unread-on-screen/tasks.md
		 * @return {Promise<void>}
		 */
		async loadFollowContext() {
			const item = objectStore?.objectItem
			const address = recordAddress(item)
			if (address === null || this.followContext.id === address.id) {
				return
			}

			this.followContext = { id: address.id, notifies: null, can: null }
			const [schema, can] = await this.followFacts(item, address)
			if (this.followContext.id !== address.id) {
				return
			}

			this.applyFollowFacts(address, { schema, can })
		},

		/**
		 * Keep what the schema and the record say about following.
		 *
		 * @param {object} address The record's address.
		 * @param {{schema: object, can: object|null}} facts The record's schema and `@self.can`.
		 * @spec exclude helper of loadFollowContext
		 * @return {void}
		 */
		applyFollowFacts(address, { schema, can }) {
			this.followContext = {
				id: address.id,
				notifies: schemaNotifiesWatchers(schema),
				can,
			}
			this.linkedTypes = schemaLinkedTypes(schema)
		},

		/**
		 * The record's schema and, when the record does not carry it, its `@self.can`.
		 *
		 * @param {object} item The record.
		 * @param {object} address The record's address.
		 * @return {Promise<Array>} `[schema, can]`; can is null when the record carries it.
		 * @spec openspec/changes/archive/2026-12-05-record-star-follow-and-unread-on-screen/tasks.md
		 */
		followFacts(item, address) {
			const needsCan = item['@self']?.can === undefined
			return Promise.all([
				this.recordSchema(address.schema),
				needsCan ? fetchRecordCan(address) : Promise.resolve(null),
			])
		},

		/**
		 * The record's schema: the one the schema store holds when it is that
		 * schema, else read from the API; null when it cannot be read.
		 *
		 * @spec openspec/changes/archive/2026-12-05-record-star-follow-and-unread-on-screen/tasks.md
		 * @spec openspec/changes/archive/2026-12-11-object-page-shares-its-context-reads/tasks.md
		 * @param {string} reference The record's `@self.schema`
		 * @return {Promise<object|null>}
		 */
		async recordSchema(reference) {
			if (schemaMatches(schemaStore?.schemaItem, reference)) {
				return schemaStore.schemaItem
			}

			try {
				return (
					(await this.sharedSchemaRead(reference))
					?? (await schemaStore.getSchema(reference))
				)
			} catch {
				return null
			}
		},

		/**
		 * The page's own read of this schema (the list context) when it is
		 * still in flight: the same answer without a second request.
		 *
		 * @param {string} reference The record's `@self.schema`
		 * @return {Promise<object|null>} That schema, or null when no read of it is in flight.
		 * @spec openspec/changes/archive/2026-12-11-object-page-shares-its-context-reads/tasks.md
		 */
		async sharedSchemaRead(reference) {
			const inFlight = schemaStore.schemaRead?.(reference) ?? null
			if (inFlight === null) {
				return null
			}
			const shared = await inFlight
			return schemaMatches(shared, reference) ? shared : null
		},

		/**
		 * "Mark as unread": send `DELETE .../read-state` and leave the page,
		 * so the list the user returns to shows the record unread (design D-3).
		 * When the server refuses, the user stays on the record.
		 *
		 * @spec openspec/changes/archive/2026-12-05-record-star-follow-and-unread-on-screen/tasks.md
		 * @return {Promise<void>}
		 */
		async markUnread() {
			const address = recordAddress(objectStore?.objectItem)
			if (address === null) {
				return
			}

			// On a failure the user stays on the record, which is still read.
			if ((await sendReadState({ address, method: 'DELETE' })) === false) {
				return
			}

			objectStore.setObjectItem(null)
		},

		/**
		 * Show the server's message when a Follow change failed; the toggle
		 * has flipped itself back already (design D-2).
		 *
		 * @spec openspec/changes/archive/2026-12-05-record-star-follow-and-unread-on-screen/tasks.md
		 * @param {string} message The server's message
		 * @return {void}
		 */
		onFollowError(message) {
			showError(message)
		},

		/**
		 * The record went away or access was withdrawn: reload the page (design D-2).
		 *
		 * @spec openspec/changes/archive/2026-12-05-record-star-follow-and-unread-on-screen/tasks.md
		 * @return {void}
		 */
		onRecordGone() {
			window.location.reload()
		},

		/**
		 * Count the open flow tasks on this record for the Tasks tab badge.
		 *
		 * Asks the server rather than the tab: the tab only mounts when it is
		 * opened, and which states are terminal is the server's to say. Same
		 * audience as the tab (`scope=all`), one row fetched, `total` read.
		 * A failure leaves the badge off rather than showing a wrong number.
		 *
		 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-records-page-lists-and-creates-the-flow-tasks-anchored-on-it
		 * @return {Promise<void>}
		 */
		async countOpenTasks() {
			const context = this.relationContext
			if (!context) {
				this.openTaskCount = null
				return
			}

			this.openTaskCount = await fetchOpenTaskCount(context)
		},

		/**
		 * Take the open count the Tasks tab reports once it has loaded or changed.
		 *
		 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-records-page-lists-and-creates-the-flow-tasks-anchored-on-it
		 * @param {number} count The open tasks the tab lists.
		 * @return {void}
		 */
		onTaskCount(count) {
			this.openTaskCount = Number(count) || 0
		},

		/**
		 * Subscribe to live updates for the currently opened object
		 * (adopt-live-updates-ui): or-object-{uuid} via notify_push with
		 * polling fallback. Events are refetch hints only — the
		 * liveUpdatesPlugin re-runs fetchObject(type, uuid), which lands in
		 * the package store's objects[type][uuid] cache; the watcher installed
		 * here bridges that fresh data into objectStore.objectItem so this
		 * detail view re-renders. Idempotent per (type, uuid); releases the
		 * previous subscription when another object is opened.
		 *
		 * @spec openspec/specs/realtime-updates/spec.md
		 * @return {Promise<void>}
		 */
		async syncLiveSubscription() {
			if (typeof objectStore.subscribe !== 'function') {
				return
			}
			const target = this.liveTarget()
			if (!target) {
				this.releaseLiveSubscription()
				return
			}
			if (this.isLiveFor(target.key)) {
				return
			}
			await this.resubscribeLive(target)
		},

		/**
		 * Drop the current subscription and subscribe to the target; a failed
		 * subscribe is reported.
		 *
		 * @param {object} target The live target
		 * @return {Promise<void>}
		 */
		async resubscribeLive(target) {
			this.releaseLiveSubscription()
			try {
				await this.subscribeLive(target)
			} catch (e) {
				this.liveFailed(target.key, e)
			}
		},

		/**
		 * The object to follow live: its type, uuid and subscription key, or
		 * null when no saved object is open. The push event key is
		 * or-object-{uuid}, so the uuid is preferred over a numeric id.
		 *
		 * @return {{ctx: object, uuid: string, type: string, key: string}|null} The target
		 * @spec openspec/specs/realtime-updates/spec.md
		 */
		liveTarget() {
			const ctx = this.relationContext
			const item = objectStore.objectItem
			const uuid = item?.['@self']?.uuid ?? item?.uuid ?? ctx?.id
			if (!ctx || !uuid) {
				return null
			}
			const type = `${ctx.register}-${ctx.schema}`
			return { ctx, uuid, type, key: `${type}::${uuid}` }
		},

		/**
		 * Whether this object is already followed, or a subscribe for it is in
		 * flight (re-subscribing would leak the first handle and watcher).
		 *
		 * @param {string} key The subscription key
		 * @return {boolean} Whether to leave the subscription as it is
		 * @spec openspec/specs/realtime-updates/spec.md
		 */
		isLiveFor(key) {
			return (
				Boolean(this.liveHandle && this.liveKey === key)
				|| this.livePendingKey === key
			)
		},

		/**
		 * Subscribe to the object and bridge fresh copies into the view. The
		 * type is registered here when the list view has not done so yet. A
		 * subscription released while it was awaited is dropped.
		 *
		 * @param {object} target The target from liveTarget()
		 * @return {Promise<void>}
		 * @spec openspec/specs/realtime-updates/spec.md
		 */
		async subscribeLive(target) {
			registerLiveType(target)
			const epoch = this.liveEpoch
			this.livePendingKey = target.key
			this.liveKey = target.key
			const handle = await objectStore.subscribe(target.type, target.uuid)
			this.clearLivePending(target.key)
			if (this.liveEpoch !== epoch) {
				objectStore.unsubscribe(handle)
				return
			}
			this.liveHandle = handle
			this.bridgeLiveObject(target)
		},

		/**
		 * Bridge: event, plugin refetch, objects[type][uuid] cache, then
		 * objectItem, which this template renders.
		 *
		 * @param {object} target The target from liveTarget()
		 * @spec openspec/specs/realtime-updates/spec.md
		 */
		bridgeLiveObject(target) {
			this.liveUnwatch = this.$watch(
				() => objectStore.getObject(target.type, target.uuid),
				(fresh) => {
					if (fresh && this.liveKey === target.key) {
						objectStore.setObjectItem(fresh)
					}
				},
			)
		},

		/**
		 * Forget the pending subscribe for a key, unless a newer one replaced it.
		 *
		 * @param {string} key The subscription key
		 * @spec openspec/specs/realtime-updates/spec.md
		 */
		clearLivePending(key) {
			if (this.livePendingKey === key) {
				this.livePendingKey = ''
			}
		},

		/**
		 * Reset the live state after a failed subscribe.
		 *
		 * @param {string} key The subscription key
		 * @param {Error|object} e The failure
		 * @spec openspec/specs/realtime-updates/spec.md
		 */
		liveFailed(key, e) {
			this.clearLivePending(key)
			this.liveHandle = null
			this.liveKey = ''
			console.warn(
				'[ObjectDetails] live subscription failed:',
				e?.message ?? e,
			)
		},

		/**
		 * Release the current live object subscription and its cache watcher,
		 * and invalidate any in-flight subscribe (its resolution unsubscribes
		 * itself via the epoch check).
		 *
		 * @spec openspec/specs/realtime-updates/spec.md
		 * @return {void}
		 */
		releaseLiveSubscription() {
			this.liveEpoch += 1
			this.livePendingKey = ''
			if (this.liveUnwatch) {
				this.liveUnwatch()
				this.liveUnwatch = null
			}
			if (this.liveHandle && typeof objectStore.unsubscribe === 'function') {
				objectStore.unsubscribe(this.liveHandle)
			}
			this.liveHandle = null
			this.liveKey = ''
		},

		/**
		 * Read a tab's list the first time the tab is opened (Files, Audit
		 * trails; Uses and Used by share one read). The page opens on Data, so a
		 * record shown without opening them sends none of these reads.
		 *
		 * @spec openspec/specs/object-interactions/spec.md
		 * @param {string} tab 'files', 'relations' or 'auditTrails'
		 * @return {void}
		 */
		openTab(tab) {
			if (this.openedTabs[tab] === true) {
				return
			}
			this.openedTabs[tab] = true
			this.loadTab(tab)
		},

		/**
		 * Read one tab's list.
		 *
		 * @spec openspec/specs/object-interactions/spec.md
		 * @param {string} tab 'files', 'relations' or 'auditTrails'
		 * @return {void}
		 */
		loadTab(tab) {
			if (tab === 'files') {
				this.getFiles()
			} else if (tab === 'auditTrails') {
				this.getAuditTrails()
			} else {
				this.getRelations()
			}
		},

		/**
		 * Read the lists of the tabs opened so far for the record on show.
		 *
		 * @spec openspec/specs/object-interactions/spec.md
		 * @return {void}
		 */
		loadOpenedTabs() {
			for (const tab of Object.keys(this.openedTabs)) {
				if (this.openedTabs[tab] === true) {
					this.loadTab(tab)
				}
			}
		},

		// Race-safe sub-resource fetches. Deep-link navigation primes
		// objectStore.objectItem from the REST API before the plugins
		// that own these actions (filesPlugin / auditTrailsPlugin /
		// relationsPlugin) have installed them. Calling a method that
		// doesn't exist on the store throws TypeError mid-mount and
		// aborts the whole render — guard each call.
		/**
		 * Fetch the object's attached files for display (race-safe).
		 *
		 * @spec exclude UI plumbing — delegates to the object store fetch
		 * @return {void}
		 */
		getFiles() {
			// filesPlugin installs `fetchFiles` as the action and `getFiles` as a
			// GETTER, so the old `typeof getFiles` guard skipped every fetch and
			// the Files tab always read "no attachment" (as getRelations below).
			if (
				!objectStore.objectItem?.id
				|| typeof objectStore.fetchFiles !== 'function'
			) {
				return
			}
			this.fileLoading = true

			objectStore
				.fetchFiles(objectStore.currentType, objectStore.objectItem.id, {
					_limit: this.pagination.files.limit,
					_page: this.pagination.files.currentPage,
				})
				.finally(() => {
					this.fileLoading = false
				})
		},

		/**
		 * Fetch the object's audit trails for display (race-safe).
		 *
		 * auditTrailsPlugin installs `fetchAuditTrails` as the action and
		 * `getAuditTrails` as a GETTER (as filesPlugin above), so the old
		 * `typeof getAuditTrails` guard skipped every fetch and the Audit
		 * trails tab always read "No audit trails found".
		 *
		 * @spec openspec/specs/object-interactions/spec.md
		 * @return {void}
		 */
		getAuditTrails() {
			if (
				!objectStore.objectItem?.id
				|| typeof objectStore.fetchAuditTrails !== 'function'
			) {
				return
			}
			this.auditTrailLoading = true

			this.fetchAuditTrailPage()
				.then((results) => {
					this.auditTrails = results
				})
				.finally(() => {
					this.auditTrailLoading = false
				})
		},

		/**
		 * Fetch the current audit trail page of the object.
		 *
		 * `_limit` / `_page`, as the other sub-resource reads of this page.
		 *
		 * @spec openspec/specs/object-interactions/spec.md
		 * @return {Promise<Array>} The page's rows (the store keeps the page)
		 */
		fetchAuditTrailPage() {
			return objectStore.fetchAuditTrails(
				objectStore.currentType,
				objectStore.objectItem.id,
				{
					_limit: this.pagination.auditTrails.limit,
					_page: this.pagination.auditTrails.currentPage,
				},
			)
		},

		/**
		 * Fetch the object's relations for display (race-safe).
		 *
		 * @spec exclude UI plumbing — delegates to the object store fetch
		 * @return {void}
		 */
		getRelations() {
			// `objectStore.getRelations` never existed: relationsPlugin installs
			// `fetchUses` / `fetchUsed` as the actions and `getUses` / `getUsed`
			// as GETTERS, so the old guard's typeof test was false on every
			// render and both tabs were dark from the day they were written.
			const objectId = objectStore.objectItem?.id
			if (!objectId || typeof objectStore.fetchUsed !== 'function') {
				return
			}

			this.relationsLoading = true
			this.fetchRelations(objectId).finally(() => {
				this.relationsLoading = false
			})
		},

		/**
		 * Fetch the relations page in both directions: the objects that use
		 * this one, and the ones it uses where the store can fetch those.
		 *
		 * `_limit` / `_offset`, not `limit` / `page`: RelationHandler reads the
		 * underscored names and silently paginates at its own defaults for
		 * anything else.
		 *
		 * @param {string} objectId The object id
		 * @return {Promise<Array>} Settles when both have loaded
		 */
		fetchRelations(objectId) {
			const type = objectStore.currentType
			const limit = this.pagination.relations.limit
			const offset = (this.pagination.relations.currentPage - 1) * limit
			const incoming = objectStore.fetchUsed(type, objectId, {
				_limit: limit,
				_offset: offset,
			})
			const outgoing = this.fetchOutgoingRelations(objectId)
			return Promise.all([incoming, outgoing])
		},

		/**
		 * Fetch the objects this one uses, or nothing when the store cannot.
		 *
		 * @param {string} objectId The object id
		 * @return {Promise<Array>} The request
		 */
		fetchOutgoingRelations(objectId) {
			if (typeof objectStore.fetchUses !== 'function') {
				return Promise.resolve([])
			}
			return objectStore.fetchUses(objectStore.currentType, objectId, {
				_limit: this.pagination.relations.limit,
			})
		},

		/**
		 * A stable key for one relation row.
		 *
		 * @param {object} relation - The relation row
		 * @param {number|string} index - Its position in the list
		 * @spec exclude UI plumbing — list key derivation
		 * @return {string}
		 */
		relationKey(relation, index) {
			return String(
				relation?.['@self']?.id || relation?.id || relation?.uuid || index,
			)
		},

		/**
		 * What to call the object at the other end of a relation.
		 *
		 * @param {object} relation - The relation row
		 * @spec exclude UI plumbing — display-name derivation
		 * @return {string}
		 */
		relationTitle(relation) {
			const self = relation?.['@self'] || {}
			const names = [
				self.name,
				self.title,
				relation?.title,
				relation?.name,
				self.id,
				relation?.id,
			]
			return String(names.find(Boolean) || '')
		},

		/**
		 * What the link reads as from this side.
		 *
		 * The backend already picked the right half of the label pair for the
		 * direction and put it on `displayLabel`, so this never chooses between
		 * `label` and `inverseLabel` — choosing here is how the reverse panel
		 * ends up showing the near label.
		 *
		 * @param {object} relation - The relation row
		 * @spec openspec/specs/referential-integrity/spec.md
		 * @return {string}
		 */
		relationLabel(relation) {
			return String(
				relation?.relation?.displayLabel
					|| relation?.['@self']?.uri
					|| relation?.uri
					|| '',
			)
		},

		// Page-size handlers. Each mirrors the other paginated views'
		// onPageSizeChanged: set the new limit, reset to page 1, refetch. The
		// refetch normally rides the `pagination.<tab>.currentPage` watcher, so
		// it is only issued directly when the page is already 1 and that
		// watcher would not fire — issuing it unconditionally would double-fetch.
		/**
		 * Apply a new page size to the Files tab.
		 *
		 * @param {number} pageSize - The new page size
		 * @spec exclude UI plumbing — pagination page-size-change handler
		 * @return {void}
		 */
		onFilesPageSizeChanged(pageSize) {
			this.pagination.files.limit = pageSize
			if (this.pagination.files.currentPage !== 1) {
				this.pagination.files.currentPage = 1
				return
			}
			this.getFiles()
		},

		/**
		 * Apply a new page size to the Audit Trails tab.
		 *
		 * @param {number} pageSize - The new page size
		 * @spec exclude UI plumbing — pagination page-size-change handler
		 * @return {void}
		 */
		onAuditTrailsPageSizeChanged(pageSize) {
			this.pagination.auditTrails.limit = pageSize
			if (this.pagination.auditTrails.currentPage !== 1) {
				this.pagination.auditTrails.currentPage = 1
				return
			}
			this.getAuditTrails()
		},

		/**
		 * Apply a new page size to the Used by (relations) tab.
		 *
		 * @param {number} pageSize - The new page size
		 * @spec exclude UI plumbing — pagination page-size-change handler
		 * @return {void}
		 */
		onRelationsPageSizeChanged(pageSize) {
			this.pagination.relations.limit = pageSize
			if (this.pagination.relations.currentPage !== 1) {
				this.pagination.relations.currentPage = 1
				return
			}
			this.getRelations()
		},

		openFolder: nextcloudFiles.openFolder,
		openFile: nextcloudFiles.openFile,
		formatFileSize: nextcloudFiles.formatFileSize,
	},
}
</script>

<style>
.head {
	display: flex;
	justify-content: space-between;
}

h4 {
	font-weight: bold;
}

.h1 {
	display: block !important;
	font-size: 2em !important;
	margin-block-start: 0.67em !important;
	margin-block-end: 0.67em !important;
	margin-inline-start: 0px !important;
	margin-inline-end: 0px !important;
	font-weight: bold !important;
	unicode-bidi: isolate !important;
}

.grid {
	display: grid;
	gap: 24px;
	grid-template-columns: 1fr 1fr;
	margin-block-start: var(--OR-margin-50);
	margin-block-end: var(--OR-margin-50);
}

.gridContent {
	display: flex;
	gap: 25px;
}
</style>

<style scoped>
/* The unread badge beside a tab's label (record-star-follow-and-unread-on-screen 2.3). */
.tab-unread {
	display: inline-flex;
	margin-inline-start: 6px;
	vertical-align: middle;
}

.objectFlowRuns {
	margin-bottom: 16px;
}

.objectFlowRuns ul {
	list-style: none;
	padding: 0;
}

.objectFlowRuns li {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	padding: 4px 0;
}

.objectFlowRuns__nodes,
.objectFlowRuns__when {
	color: var(--color-text-maxcontrast);
}

.fileLabelsContainer {
	display: inline-flex;
	gap: 3px;
}

.fileLabel {
	padding: 0 8px;
	border-radius: var(--border-radius-pill);
	background-color: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
	font-size: 0.85em;
}

.fileDigest {
	margin-inline-start: 8px;
	font-family: var(--font-face-monospace, monospace);
	color: var(--color-text-maxcontrast);
}
</style>
