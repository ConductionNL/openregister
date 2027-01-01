<script setup>
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import {
	navigationStore,
	objectStore,
	registerStore,
	schemaStore,
} from '../../store/store.js'
</script>

<template>
	<div>
		<CnDialog
			v-if="navigationStore.modal === 'viewObject'"
			:name="getModalTitle()"
			size="large"
			@update:open="handleDialogClose">
			<div class="formContainer viewObjectDialog">
				<!-- Register/Schema Selection (for new objects with multiple options) -->
				<div v-if="showRegisterSchemaSelection" class="selection-step">
					<div class="selection-container">
						<h3>
							{{ t('openregister', 'Select register and schema') }}
						</h3>
						<p class="selection-hint">
							{{
								t(
									'openregister',
									'Please select which register and schema to use for the new object',
								)
							}}
						</p>

						<div class="selection-fields">
							<div
								v-if="availableRegisters.length > 1"
								class="field-group">
								<label for="register-select">{{
									t('openregister', 'Register')
								}}</label>
								<NcSelect
									id="register-select"
									v-model="selectedRegisterForNewObject"
									:inputLabel="t('openregister', 'Register')"
									:options="availableRegisters"
									label="title"
									trackBy="id"
									:placeholder="
										t('openregister', 'Choose a register')
									"
									:clearable="false" />
							</div>

							<div
								v-if="availableSchemas.length > 1"
								class="field-group">
								<label for="schema-select">{{
									t('openregister', 'Schema')
								}}</label>
								<NcSelect
									id="schema-select"
									v-model="selectedSchemaForNewObject"
									:inputLabel="t('openregister', 'Schema')"
									:options="availableSchemas"
									label="title"
									trackBy="id"
									:placeholder="
										t('openregister', 'Choose a schema')
									"
									:clearable="false" />
							</div>

							<NcButton
								variant="primary"
								:disabled="!canProceedToProperties"
								@click="confirmRegisterSchemaSelection">
								<template #icon>
									<ArrowRight :size="20" />
								</template>
								{{ t('openregister', 'Continue to properties') }}
							</NcButton>
						</div>
					</div>
				</div>

				<!-- Display Object -->
				<div v-else>
					<RecordTemplatePicker
						v-if="isNewObject"
						:register="currentRegister?.id || null"
						:schema="currentSchema"
						@apply="applyRecordTemplate" />
					<div class="tabContainer">
						<AppTabs v-model="activeTab" contentClass="mt-3" justified>
							<AppTab :title="t('openregister', 'Properties')" active>
								<div class="viewTableContainer">
									<table class="viewTable">
										<thead>
											<tr class="viewTableRow">
												<th
													scope="col"
													class="tableColumnConstrained">
													{{
														t('openregister', 'Property')
													}}
												</th>
												<th
													scope="col"
													class="tableColumnExpanded">
													{{ t('openregister', 'Value') }}
												</th>
											</tr>
										</thead>
										<tbody>
											<tr
												v-for="[
													key,
													value,
												] in objectProperties"
												:key="key"
												class="viewTableRow"
												:class="{
													'selected-row':
														selectedProperty === key,
													'edited-row':
														formData[key] !== undefined,
													'non-editable-row':
														!isPropertyEditable(
															key,
															propertyValue(
																key,
																value,
															),
														),
													...getPropertyValidationClass(
														key,
														value,
													),
												}"
												@click="handleRowClick(key, $event)">
												<td
													class="tableColumnConstrained prop-cell">
													<div class="prop-cell-content">
														<AlertCircle
															v-if="
																getPropertyValidationClass(
																	key,
																	value,
																)
																=== 'property-invalid'
															"
															:title="
																getPropertyErrorMessage(
																	key,
																	value,
																)
															"
															class="validation-icon error-icon"
															:size="16" />
														<Alert
															v-else-if="
																getPropertyValidationClass(
																	key,
																	value,
																)
																=== 'property-warning'
															"
															:title="
																getPropertyWarningMessage(
																	key,
																	value,
																)
															"
															class="validation-icon warning-icon"
															:size="16" />
														<Plus
															v-else-if="
																getPropertyValidationClass(
																	key,
																	value,
																) === 'property-new'
															"
															:title="
																getPropertyNewMessage(
																	key,
																)
															"
															class="validation-icon new-icon"
															:size="16" />
														<LockOutline
															v-else-if="
																!isPropertyEditable(
																	key,
																	propertyValue(
																		key,
																		value,
																	),
																)
															"
															:title="
																getEditabilityWarning(
																	key,
																	propertyValue(
																		key,
																		value,
																	),
																)
															"
															class="validation-icon lock-icon"
															:size="16" />
														<span
															:title="
																getPropertyTooltip(
																	key,
																)
															">
															{{
																getPropertyDisplayName(
																	key,
																)
															}}
														</span>
													</div>
												</td>
												<td
													class="tableColumnExpanded value-cell">
													<div
														v-if="
															selectedProperty === key
															&& isPropertyEditable(
																key,
																propertyValue(
																	key,
																	value,
																),
															)
														"
														class="value-input-container"
														@click.stop>
														<!-- Boolean properties -->
														<NcCheckboxRadioSwitch
															v-if="
																getPropertyInputComponent(
																	key,
																)
																=== 'NcCheckboxRadioSwitch'
															"
															:modelValue="
																propertyValue(
																	key,
																	value,
																)
															"
															type="switch"
															@update:modelValue="
																updatePropertyValue(
																	key,
																	$event,
																)
															">
															{{
																getPropertyDisplayName(
																	key,
																)
															}}
														</NcCheckboxRadioSwitch>

														<!-- Date/Time properties -->
														<NcDateTimePickerNative
															v-else-if="
																getPropertyInputComponent(
																	key,
																)
																=== 'NcDateTimePickerNative'
															"
															:modelValue="
																stringToDate(
																	propertyValue(
																		key,
																		value,
																	),
																	currentSchema
																		.properties[
																		key
																	].format,
																) || undefined
															"
															:type="
																getPropertyInputType(
																	key,
																)
															"
															:label="
																getPropertyDisplayName(
																	key,
																)
															"
															@update:modelValue="
																updatePropertyValue(
																	key,
																	$event,
																)
															" />

														<!-- Enum and oneOf properties: a choice list of the declared values (REQ-RFCE-001) -->
														<NcSelect
															v-else-if="
																getPropertyInputComponent(
																	key,
																) === 'NcSelect'
															"
															:modelValue="
																enumOptionFor(
																	key,
																	propertyValue(
																		key,
																		value,
																	),
																)
															"
															:options="
																enumOptionsFor(key)
															"
															label="label"
															:inputLabel="
																getPropertyDisplayName(
																	key,
																)
															"
															@update:modelValue="
																updatePropertyValue(
																	key,
																	$event
																		? $event.value
																		: null,
																)
															" />

														<!-- File properties: a file picker (REQ-RFCE-001) -->
														<input
															v-else-if="
																getPropertyInputComponent(
																	key,
																) === 'file'
															"
															type="file"
															class="property-file-input"
															:aria-label="
																getPropertyDisplayName(
																	key,
																)
															"
															@change="
																onPropertyFilePicked(
																	key,
																	$event,
																)
															" />

														<!-- Geometry properties: a map that writes GeoJSON (geometry-on-a-map 3.2) -->
														<GeometryEditor
															v-else-if="
																getPropertyInputComponent(
																	key,
																)
																=== 'GeometryEditor'
															"
															:value="
																geometryValueFor(
																	propertyValue(
																		key,
																		value,
																	),
																)
															"
															:geoType="
																currentSchema
																	?.properties?.[
																	key
																]?.format
																|| currentSchema
																	?.properties?.[
																	key
																]?.type
															"
															:label="
																getPropertyDisplayName(
																	key,
																)
															"
															@input="
																updatePropertyValue(
																	key,
																	$event,
																)
															" />

														<!-- Translatable properties: one input per register language (REQ-RFCE-001) -->
														<TranslationFieldEditor
															v-else-if="
																getPropertyInputComponent(
																	key,
																)
																=== 'TranslationFieldEditor'
															"
															:value="
																translationValueFor(
																	propertyValue(
																		key,
																		value,
																	),
																)
															"
															:languages="
																registerLanguages
															"
															:label="
																getPropertyDisplayName(
																	key,
																)
															"
															@input="
																updatePropertyValue(
																	key,
																	$event,
																)
															" />

														<!-- Text/Number properties -->
														<NcTextField
															v-else
															ref="propertyValueInput"
															:modelValue="
																String(
																	formData[key]
																		!== undefined
																		? formData[
																				key
																			]
																		: value
																				|| '',
																)
															"
															:type="
																getPropertyInputType(
																	key,
																)
															"
															:aria-label="
																getPropertyDisplayName(
																	key,
																)
															"
															:placeholder="
																getPropertyDisplayName(
																	key,
																)
															"
															:min="
																getPropertyMinimum(
																	key,
																)
															"
															:max="
																getPropertyMaximum(
																	key,
																)
															"
															:step="
																getPropertyStep(key)
															"
															@update:modelValue="
																updatePropertyValue(
																	key,
																	$event,
																)
															" />
													</div>
													<div v-else>
														<pre
															v-if="
																typeof propertyValue(
																	key,
																	value,
																) === 'object'
																&& propertyValue(
																	key,
																	value,
																) !== null
															"
															:title="`JSON object${editedSuffix(key)}`"
															class="json-value"
															>{{
																formatValue(
																	propertyValue(
																		key,
																		value,
																	),
																)
															}}</pre>
														<span
															v-else-if="
																displaysAsDate(
																	propertyValue(
																		key,
																		value,
																	),
																	currentSchema
																		?.properties?.[
																		key
																	],
																)
															"
															:title="`Date: ${new Date(propertyValue(key, value)).toISOString()}${editedSuffix(key)}`"
															>{{
																new Date(
																	propertyValue(
																		key,
																		value,
																	),
																).toLocaleString()
															}}</span
														>
														<span
															v-else
															:title="
																currentSchema
																	?.properties?.[
																	key
																]?.description
																|| `Property: ${key}${editedSuffix(key)}`
															"
															>{{
																getDisplayValue(
																	key,
																	value,
																)
															}}</span
														>
													</div>
												</td>
											</tr>
										</tbody>
									</table>
								</div>
							</AppTab>
							<AppTab
								v-if="!isNewObject"
								:title="t('openregister', 'Metadata')">
								<div class="viewTableContainer">
									<table class="viewTable">
										<thead>
											<tr class="viewTableRow">
												<th
													scope="col"
													class="tableColumnConstrained">
													{{
														t('openregister', 'Metadata')
													}}
												</th>
												<th
													scope="col"
													class="tableColumnExpanded">
													{{ t('openregister', 'Value') }}
												</th>
												<th
													scope="col"
													class="tableColumnActions">
													{{
														t('openregister', 'Actions')
													}}
												</th>
											</tr>
										</thead>
										<tbody>
											<tr
												v-for="[
													key,
													value,
													hasAction,
												] in metadataProperties"
												:key="key"
												class="viewTableRow">
												<td class="tableColumnConstrained">
													{{ key }}
												</td>
												<td class="tableColumnExpanded">
													{{ value }}
												</td>
												<td class="tableColumnActions">
													<NcButton
														v-if="
															hasAction && key === 'ID'
														"
														class="copy-button"
														size="small"
														@click="
															copyToClipboard(
																objectStore
																	.objectItem.id,
															)
														">
														<template #icon>
															<Check
																v-if="isCopied"
																:size="16" />
															<ContentCopy
																v-else
																:size="16" />
														</template>
														{{
															isCopied
																? t(
																		'openregister',
																		'Copied',
																	)
																: t(
																		'openregister',
																		'Copy',
																	)
														}}
													</NcButton>
												</td>
											</tr>
										</tbody>
									</table>
								</div>
							</AppTab>
							<AppTab :title="t('openregister', 'Data')">
								<NcNoteCard
									v-if="success"
									type="success"
									class="note-card">
									<p>
										{{
											t(
												'openregister',
												'Object successfully modified',
											)
										}}
									</p>
								</NcNoteCard>
								<div class="json-editor">
									<div
										:class="`codeMirrorContainer ${getTheme()}`">
										<CodeMirror
											v-model="jsonData"
											:basic="true"
											placeholder='{ "key": "value" }'
											:dark="getTheme() === 'dark'"
											:linter="jsonParseLinter()"
											:lang="json()"
											:extensions="[json()]"
											:tabSize="2"
											style="height: 400px" />
										<NcButton
											class="format-json-button"
											variant="secondary"
											size="small"
											@click="formatJSON">
											{{ t('openregister', 'Format JSON') }}
										</NcButton>
									</div>
									<span
										v-if="!isValidJson(jsonData)"
										class="error-message">
										{{
											t('openregister', 'Invalid JSON format')
										}}
									</span>
								</div>
							</AppTab>
							<AppTab
								v-if="!isNewObject"
								:title="t('openregister', 'Uses')">
								<RelatedObjectsTable
									:objects="objectStore.uses.results"
									emptyText="No uses found for this object"
									@view="viewRelatedObject" />
							</AppTab>
							<AppTab
								v-if="!isNewObject"
								:title="t('openregister', 'Used by')">
								<RelatedObjectsTable
									:objects="objectStore.used.results"
									emptyText="No objects are using this object"
									@view="viewRelatedObject" />
							</AppTab>
							<AppTab
								v-if="!isNewObject"
								:title="t('openregister', 'Contracts')">
								<RelatedObjectsTable
									:objects="objectStore.contracts"
									emptyText="No contracts found for this object"
									@view="viewRelatedObject" />
							</AppTab>
							<AppTab
								v-if="!isNewObject"
								:title="t('openregister', 'Files')">
								<div
									v-if="paginatedFiles.length > 0"
									class="viewTableContainer">
									<table class="viewTable">
										<thead>
											<tr class="viewTableRow">
												<th class="tableColumnCheckbox">
													<NcCheckboxRadioSwitch
														:modelValue="
															allFilesSelected
														"
														:indeterminate="
															someFilesSelected
														"
														:aria-label="
															t(
																'openregister',
																'Select all',
															)
														"
														@update:modelValue="
															toggleSelectAllFiles
														" />
												</th>
												<th
													scope="col"
													class="tableColumnExpanded">
													{{ t('openregister', 'Name') }}
												</th>
												<th
													scope="col"
													class="tableColumnConstrained">
													{{ t('openregister', 'Size') }}
												</th>
												<th
													scope="col"
													class="tableColumnConstrained">
													{{ t('openregister', 'Type') }}
												</th>
												<th
													scope="col"
													class="tableColumnConstrained">
													{{ t('openregister', 'Labels') }}
												</th>
												<th
													scope="col"
													class="tableColumnActions">
													<NcActions
														:forceName="true"
														:disabled="
															selectedAttachments.length
															=== 0
														"
														:title="
															selectedAttachments.length
															=== 0
																? t(
																		'openregister',
																		'Select one or more files to use mass actions',
																	)
																: t(
																		'openregister',
																		'{count} selected',
																		{
																			count: selectedAttachments.length,
																		},
																	)
														"
														:menuName="
															t(
																'openregister',
																'Mass actions ({count})',
																{
																	count: selectedAttachments.length,
																},
															)
														">
														<template #icon>
															<FormatListChecks
																:size="20" />
														</template>
														<NcActionButton
															:disabled="
																fileIdsLoading.length
																	> 0
																|| selectedAttachments.length
																	=== 0
															"
															@click="
																deleteSelectedFiles
															">
															<template #icon>
																<NcLoadingIcon
																	v-if="
																		fileIdsLoading.length
																		> 0
																	"
																	:size="20" />
																<Delete
																	v-else
																	:size="20" />
															</template>
															{{
																t(
																	'openregister',
																	'Delete selected ({count})',
																	{
																		count: selectedAttachments.length,
																	},
																)
															}}
														</NcActionButton>
													</NcActions>
												</th>
											</tr>
										</thead>
										<tbody>
											<tr
												v-for="(
													attachment, i
												) in paginatedFiles"
												:key="`${attachment.id}${i}`"
												:class="{
													active:
														activeAttachment
														=== attachment.id,
												}"
												class="viewTableRow"
												@click="
													() => {
														if (
															activeAttachment
															=== attachment.id
														)
															activeAttachment = null
														else
															activeAttachment =
																attachment.id
													}
												">
												<td class="tableColumnCheckbox">
													<NcCheckboxRadioSwitch
														:modelValue="
															selectedAttachments.includes(
																attachment.id,
															)
														"
														:aria-labelledby="`attachment-row-title-${attachment.id}`"
														@update:modelValue="
															(checked) =>
																toggleFileSelection(
																	attachment.id,
																	checked,
																)
														" />
												</td>
												<td
													:id="`attachment-row-title-${attachment.id}`"
													class="tableColumnExpanded table-row-title">
													<!-- Show warning icon if file is not shared -->
													<ExclamationThick
														v-if="
															!attachment.accessUrl
															&& !attachment.downloadUrl
														"
														:title="
															t(
																'openregister',
																'Not shared',
															)
														"
														class="warningIcon"
														:size="20" />
													<!-- Show published icon if file is shared -->
													<FileOutline
														v-else
														class="publishedIcon"
														:size="20" />
													{{
														truncateFileName(
															attachment.name
																?? attachment?.title,
														)
													}}
												</td>
												<td class="tableColumnConstrained">
													{{
														formatFileSize(
															attachment?.size,
														)
													}}
												</td>
												<td class="tableColumnConstrained">
													{{
														attachment?.type
														|| t(
															'openregister',
															'No type',
														)
													}}
												</td>
												<td class="tableColumnConstrained">
													<div
														v-if="
															editingLabelsFileId
															!== attachment.id
														"
														class="fileLabelsContainer">
														<span
															v-for="label of attachment.labels"
															:key="label"
															class="fileLabel">
															{{ label }}
														</span>
													</div>
													<div
														v-else
														class="fileLabelsEditContainer">
														<NcSelect
															v-model="editingLabels"
															:options="
																availableLabels
															"
															:taggable="true"
															:multiple="true"
															:disabled="labelsLoading"
															:inputLabel="
																t(
																	'openregister',
																	'Labels',
																)
															" />
														<div
															class="fileLabelsEditActions">
															<NcButton
																:disabled="
																	labelsLoading
																"
																variant="primary"
																:aria-label="
																	t(
																		'openregister',
																		'Save labels',
																	)
																"
																@click="
																	saveFileLabels(
																		attachment,
																	)
																">
																<template #icon>
																	<NcLoadingIcon
																		v-if="
																			labelsLoading
																		"
																		:size="20" />
																	<Check
																		v-else
																		:size="20" />
																</template>
															</NcButton>
															<NcButton
																:disabled="
																	labelsLoading
																"
																:aria-label="
																	t(
																		'openregister',
																		'Cancel',
																	)
																"
																@click="
																	cancelFileLabels()
																">
																<template #icon>
																	<Cancel
																		:size="20" />
																</template>
															</NcButton>
														</div>
													</div>
												</td>
												<td class="tableColumnActions">
													<NcActions>
														<NcActionButton
															@click="
																openFile(attachment)
															">
															<template #icon>
																<OpenInNew
																	:size="20" />
															</template>
															{{
																t(
																	'openregister',
																	'View',
																)
															}}
														</NcActionButton>
														<NcActionButton
															@click="
																editFileLabels(
																	attachment,
																)
															">
															<template #icon>
																<Tag :size="20" />
															</template>
															{{
																t(
																	'openregister',
																	'Labels',
																)
															}}
														</NcActionButton>
														<NcActionButton
															:disabled="
																fileIdsLoading.includes(
																	attachment.id,
																)
															"
															@click="
																deleteFile(
																	attachment,
																)
															">
															<template #icon>
																<NcLoadingIcon
																	v-if="
																		fileIdsLoading.includes(
																			attachment.id,
																		)
																	"
																	:size="20" />
																<Delete
																	v-else
																	:size="20" />
															</template>
															{{
																t(
																	'openregister',
																	'Delete',
																)
															}}
														</NcActionButton>
													</NcActions>
												</td>
											</tr>
										</tbody>
									</table>
								</div>
								<NcEmptyContent
									v-else
									:name="t('openregister', 'No files attached')"
									:description="
										isNewObject
											? t(
													'openregister',
													'Save the object first to attach files',
												)
											: t(
													'openregister',
													'No files have been attached to this object',
												)
									">
									<template #icon>
										<FileOutline :size="64" />
									</template>
								</NcEmptyContent>

								<!-- Files Pagination -->
								<PaginationComponent
									v-if="
										objectStore.files?.results?.length
										> filesPerPage
									"
									:currentPage="filesCurrentPage"
									:totalPages="filesTotalPages"
									:totalItems="
										objectStore.files?.results?.length || 0
									"
									:currentPageSize="filesPerPage"
									:minItemsToShow="5"
									@pageChanged="onFilesPageChanged"
									@pageSizeChanged="onFilesPageSizeChanged" />
							</AppTab>
							<template v-if="!isNewObject && relationContext">
								<AppTab
									v-for="tab in relationTabs"
									:key="tab.title"
									:title="tab.title">
									<component
										:is="tab.component"
										:register="relationContext.register"
										:schema="relationContext.schema"
										:objectId="relationContext.id" />
								</AppTab>
							</template>
						</AppTabs>
						<NcNoteCard
							v-if="error"
							type="error"
							class="note-card"
							data-testid="view-object-save-error">
							<p>{{ error }}</p>
						</NcNoteCard>
					</div>
				</div>
			</div>

			<template #actions>
				<CloseCancelButton
					:label="t('openregister', 'Close')"
					@click="closeModal" />
				<NcButton
					v-if="!isNewObject"
					@click="
						() => {
							navigationStore.setModal('uploadFiles')
							objectStore.setObjectItem(objectStore.objectItem)
						}
					">
					<template #icon>
						<Upload :size="20" />
					</template>
					{{ t('openregister', 'Add file') }}
				</NcButton>
				<NcButton v-if="!isNewObject" @click="viewAuditTrails">
					<template #icon>
						<TextBoxOutline :size="20" />
					</template>
					{{ t('openregister', 'Audit trails') }}
				</NcButton>
				<NcButton variant="primary" :disabled="isSaving" @click="saveObject">
					<template #icon>
						<NcLoadingIcon v-if="isSaving" :size="20" />
						<ContentSave v-else :size="20" />
					</template>
					{{
						isSaving
							? isNewObject
								? t('openregister', 'Creating…')
								: t('openregister', 'Saving…')
							: isNewObject
								? t('openregister', 'Create')
								: t('openregister', 'Save')
					}}
				</NcButton>
			</template>
		</CnDialog>
	</div>
</template>

<script>
import { json, jsonParseLinter } from '@codemirror/lang-json'
import { CnDialog } from '@conduction/nextcloud-vue'
import { getRequestToken } from '@nextcloud/auth'
import { showWarning } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import {
	NcActionButton,
	NcActions,
	NcButton,
	NcCheckboxRadioSwitch,
	NcDateTimePickerNative,
	NcEmptyContent,
	NcLoadingIcon,
	NcNoteCard,
	NcSelect,
	NcTextField,
} from '@nextcloud/vue'
import CodeMirror from 'vue-codemirror6'
import Alert from 'vue-material-design-icons/Alert.vue'
import AlertCircle from 'vue-material-design-icons/AlertCircle.vue'
import ArrowRight from 'vue-material-design-icons/ArrowRight.vue'
import Cancel from 'vue-material-design-icons/Cancel.vue'
import Check from 'vue-material-design-icons/Check.vue'
import ContentCopy from 'vue-material-design-icons/ContentCopy.vue'
import ContentSave from 'vue-material-design-icons/ContentSave.vue'
import Delete from 'vue-material-design-icons/Delete.vue'
import ExclamationThick from 'vue-material-design-icons/ExclamationThick.vue'
import FileOutline from 'vue-material-design-icons/FileOutline.vue'
import FormatListChecks from 'vue-material-design-icons/FormatListChecks.vue'
import LockOutline from 'vue-material-design-icons/LockOutline.vue'
import OpenInNew from 'vue-material-design-icons/OpenInNew.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import Tag from 'vue-material-design-icons/Tag.vue'
import TextBoxOutline from 'vue-material-design-icons/TextBoxOutline.vue'
import Upload from 'vue-material-design-icons/Upload.vue'
import GeometryEditor from '../../components/geo/GeometryEditor.vue'
import TranslationFieldEditor from '../../components/i18n/TranslationFieldEditor.vue'
import ContactsTab from '../../components/object-relations/ContactsTab.vue'
import DeckTab from '../../components/object-relations/DeckTab.vue'
import EmailsTab from '../../components/object-relations/EmailsTab.vue'
import EventsTab from '../../components/object-relations/EventsTab.vue'
import RelatedObjectsTable from '../../components/object-relations/RelatedObjectsTable.vue'
import RelationsTab from '../../components/object-relations/RelationsTab.vue'
import RecordTemplatePicker from '../../components/object/RecordTemplatePicker.vue'
import PaginationComponent from '../../components/PaginationComponent.vue'
import CloseCancelButton from '../../components/shared/CloseCancelButton.vue'
import AppTab from '../../components/tabs/AppTab.vue'
import AppTabs from '../../components/tabs/AppTabs.vue'
import { uploadSizeLabel } from '../../services/byteSize.js'
import { stringToDate } from '../../services/dateUtils.js'
import { updateFileLabels } from '../../services/fileMetadata.js'
import { parseGeometryText } from '../../services/geo/geometryValue.js'
import { getTheme } from '../../services/getTheme.js'
import {
	editorFor,
	enumOptions,
	readFileAsDataUri,
} from '../../services/propertyEditor.js'
import {
	convertInputValue,
	defaultValueFor,
	displaysAsDate,
	inputTypeFor,
	isValidDate,
	isValidPropertyValue,
} from '../../services/propertyValues.js'
import {
	attachmentState,
	dialogState,
	editorState,
	filesPage,
	newObjectSelection,
	propertySaveState,
	viewObjectTabs,
} from './viewObjectState.js'

/**
 * A metadata value, or 'Not set' when it is empty.
 *
 * @param {string|number} value The value
 * @return {string|number} The value or 'Not set'
 */
function orNotSet(value) {
	return value || t('openregister', 'Not set')
}

/**
 * A metadata timestamp in local time, or 'Not set' when it is empty.
 *
 * @param {string} value The timestamp
 * @return {string} The local time or 'Not set'
 */
function localTimeOrNotSet(value) {
	return value ? new Date(value).toLocaleString() : 'Not set'
}

/**
 * The validation state of a record's metadata.
 *
 * @param {object} self The record's metadata
 * @return {string} 'Valid', 'Invalid' or 'Not validated'
 */
function validationText(self) {
	// An object-source (virtual) row has no @self block (#2722).
	if (!self || self.validation === null) {
		return 'Not validated'
	}
	return self.validation ? 'Valid' : 'Invalid'
}

const BLANK_VALUES = {
	string: () => '',
	number: () => 0,
	integer: () => 0,
	boolean: () => false,
	array: () => [],
	object: () => ({}),
}

/**
 * The blank value a new record gets for a property of this type, or null.
 *
 * @param {object} property The schema property.
 * @return {unknown}
 */
function blankValueFor(property) {
	// A geometry not drawn yet is null, not `{}`: the server refuses an empty
	// object as an invalid geometry (geo-metadata-kaart, REQ-GEOMAP-001).
	if (editorFor(property) === 'geometry') {
		return null
	}
	return Object.hasOwn(BLANK_VALUES, property.type)
		? BLANK_VALUES[property.type]()
		: null
}

/**
 * The rows of a new object: each property of its schema, if any, with its
 * default value.
 *
 * @param {object|undefined} schema The current schema.
 * @return {Array<Array>} The rows, as [key, value].
 */
function newObjectRows(schema) {
	const schemaProperties = schema?.properties
	if (!schemaProperties) {
		return []
	}
	return schemaDefaultRows(schemaProperties)
}

/**
 * Each schema property with its default value.
 *
 * @param {object} schemaProperties The schema's properties.
 * @return {Array<Array>} The rows, as [key, value].
 */
function schemaDefaultRows(schemaProperties) {
	return Object.entries(schemaProperties).map(([key, schemaProperty]) => [
		key,
		defaultValueFor(schemaProperty),
	])
}

/**
 * The rows of the schema properties a stored object does not hold yet, with
 * their default values.
 *
 * @param {object} objectData The stored object.
 * @param {object} schemaProperties The schema's properties.
 * @return {Array<Array>} The rows, as [key, value].
 */
function missingSchemaRows(objectData, schemaProperties) {
	return Object.entries(schemaProperties)
		.filter(([key]) => !Object.hasOwn(objectData, key))
		.map(([key, schemaProperty]) => [key, defaultValueFor(schemaProperty)])
}

/**
 * The `@self` metadata of a blank object in a register and schema.
 *
 * @param {number|string} register The register id, or ''.
 * @param {number|string} schema The schema id, or ''.
 * @return {object} The metadata.
 */
function blankSelf(register, schema) {
	return {
		id: '',
		uuid: '',
		uri: '',
		register,
		schema,
		...blankBookkeeping(),
	}
}

/**
 * The bookkeeping metadata of a blank object: no relations, files, folder,
 * dates, lock or owner yet.
 *
 * @return {object} The metadata.
 */
function blankBookkeeping() {
	return {
		relations: '',
		files: '',
		folder: '',
		updated: '',
		created: '',
		locked: null,
		owner: '',
	}
}

/**
 * The value a blank object starts with for a property: its default, else the
 * blank value of its type.
 *
 * @param {object} property The schema property.
 * @return {unknown} The value.
 */
function initialValueFor(property) {
	return property.default !== undefined
		? property.default
		: blankValueFor(property)
}

/**
 * Clear what the modal showed: the edits, titles, tab, attachments, outcome
 * and copy state.
 *
 * @param {object} modal The modal.
 * @return {void}
 */
function clearFormState(modal) {
	modal.isUpdated = false
	modal.registerTitle = ''
	modal.schemaTitle = ''
	modal.activeTab = 0
	modal.selectedAttachments = []
	modal.activeAttachment = null
	modal.success = null
	modal.error = null
	modal.isCopied = false
}

/**
 * Forget the register and schema chosen for a new object, and the choices
 * the store offered.
 *
 * @param {object} modal The modal.
 * @return {void}
 */
function clearNewObjectScope(modal) {
	// Clear register/schema selection state
	modal.selectedRegisterForNewObject = null
	modal.selectedSchemaForNewObject = null
	modal.registerSchemaSelectionConfirmed = false
	objectStore.availableRegistersForNewObject = null
	objectStore.availableSchemasForNewObject = null
}

/**
 * Stop the pending property change notifications.
 *
 * @param {object} modal The modal.
 * @return {void}
 */
function clearPropertyChangeTimers(modal) {
	// Clear debounce timers
	Object.values(modal.propertyChangeDebounceTimers).forEach((timer) => {
		if (timer) clearTimeout(timer)
	})
	modal.propertyChangeDebounceTimers = {}
	modal.pendingNotifications = {}
}

/**
 * The id of a reference that is either an object with an id or the id itself.
 *
 * @param {unknown} reference The reference.
 * @return {unknown}
 */
function idOf(reference) {
	return typeof reference === 'object' && reference !== null
		? reference.id
		: reference
}

/**
 * The register, schema and object ids of a record, whether its `@self` holds
 * them as ids or as embedded objects; the object id falls back to the
 * record's own id.
 *
 * @param {object} item The record.
 * @return {{registerId: unknown, schemaId: unknown, objectId: unknown}} The ids.
 */
function recordIdsOf(item) {
	return {
		registerId: idOf(item['@self']?.register),
		schemaId: idOf(item['@self']?.schema),
		objectId: item['@self']?.id || item?.id,
	}
}

/**
 * Whether a record's register, schema and object ids are all set.
 *
 * @param {{registerId: unknown, schemaId: unknown, objectId: unknown}} ids The ids.
 * @return {boolean} True when every id is set.
 */
function hasRecordIds({ registerId, schemaId, objectId }) {
	return Boolean(registerId && schemaId && objectId)
}

/**
 * The keys of the properties a schema marks translatable.
 *
 * @param {object|null} schema The schema.
 * @return {string[]} The keys.
 */
function translatableKeys(schema) {
	return Object.entries(schema?.properties || {})
		.filter(([, property]) => property?.translatable === true)
		.map(([key]) => key)
}

/**
 * The `{lang: value}` maps among a record's values for some keys; any other
 * value (a string, a list, nothing) is left out.
 *
 * @param {object|null} all The record with every language.
 * @param {string[]} keys The keys to read.
 * @return {object} Per key, its translation map.
 */
function translationMaps(all, keys) {
	return Object.fromEntries(
		keys
			.map((key) => [key, all?.[key]])
			.filter(
				([, value]) =>
					value && typeof value === 'object' && !Array.isArray(value),
			),
	)
}

/**
 * The JSON answer of a GET to the app's own API.
 *
 * @param {string} url The URL.
 * @return {Promise<unknown>} The parsed body, or undefined when the request was refused.
 */
async function fetchJson(url) {
	const response = await fetch(url, {
		headers: {
			Accept: 'application/json',
			requesttoken: getRequestToken() || '',
		},
	})
	return response.ok ? response.json() : undefined
}

/**
 * Whether a record holds a key of its own; false without a record.
 *
 * @param {object|null} item The record.
 * @param {string} key The key.
 * @return {boolean} True when the record holds the key.
 */
function holdsKey(item, key) {
	return Boolean(item) && Object.hasOwn(item, key)
}

/**
 * The register, schema and id the relation tabs scope to: the record's own,
 * the register and schema falling back to the selected ones.
 *
 * @param {object} self The record's metadata.
 * @return {{register: unknown, schema: unknown, id: unknown}} The context.
 */
function relationContextOf(self) {
	return {
		register: self.register ?? registerStore.registerItem?.id,
		schema: self.schema ?? schemaStore.schemaItem?.id,
		id: self.id || self.uuid,
	}
}

/**
 * The name a saved record is shown by: its metadata name, its own name or its id.
 *
 * @param {object} item The record.
 * @return {string} The name.
 */
function recordDisplayName(item) {
	return item['@self']?.name || item.name || item.id
}

/**
 * The name a schema is shown by: its title, its name or 'Unknown schema'.
 *
 * @param {object|null} schema The schema.
 * @return {string} The name.
 */
function schemaDisplayName(schema) {
	return schema?.title || schema?.name || t('openregister', 'Unknown schema')
}

/**
 * Whether an immutable property already holds a value, and so may no longer
 * change.
 *
 * @param {object|undefined} property The schema property.
 * @param {unknown} value Its current value.
 * @return {boolean} True for an immutable property with a value.
 */
function isFilledImmutable(property, value) {
	return (
		Boolean(property?.immutable)
		&& value !== null
		&& value !== undefined
		&& value !== ''
	)
}

/**
 * The properties a schema inherits from its allOf parents, later parents
 * overriding earlier ones.
 *
 * @param {Array} allOf The parent references: ids, uuids or objects with an id
 * @param {Array<object>} schemas The known schemas
 * @return {object} The inherited properties
 */
function inheritedProperties(allOf, schemas) {
	const inherited = {}
	for (const ref of allOf) {
		const parent = schemaById(schemas, typeof ref === 'object' ? ref.id : ref)
		if (parent?.properties) {
			Object.assign(inherited, parent.properties)
		}
	}
	return inherited
}

/**
 * The schema with an id or uuid, compared loosely so '3' finds 3.
 *
 * @param {Array<object>} schemas The known schemas
 * @param {string|number} id The id or uuid
 * @return {object|undefined} The schema
 */
function schemaById(schemas, id) {
	return schemas.find(
		(s) => s.id === id || s.uuid === id || String(s.id) === String(id),
	)
}

/**
 * The form fields of a schema's properties; a property without a definition
 * is a string.
 *
 * @param {object|null} schema The schema
 * @return {object} The fields
 */
function schemaFields(schema) {
	const fields = {}
	if (schema && schema.properties) {
		for (const [key, value] of Object.entries(schema.properties)) {
			fields[key] = value || { type: 'string' }
		}
	}
	return fields
}

const NOT_FIELDS = ['@self', 'id']

/**
 * Add a field for each object property that has none yet, typed by its value.
 *
 * @param {object} fields The fields so far; extended in place
 * @param {object|null} item The object
 */
function addObjectFields(fields, item) {
	for (const [key, value] of Object.entries(item || {})) {
		if (!NOT_FIELDS.includes(key) && !fields[key]) {
			fields[key] = {
				type: valueType(value),
				title: key,
				description: `Property: ${key}`,
			}
		}
	}
}

/** The JSON schema type of each `typeof` result that has one of its own. */
const VALUE_TYPES = { boolean: 'boolean', number: 'number', object: 'object' }

/**
 * The JSON schema type a value looks like; anything else is a string.
 *
 * @param {unknown} value The value
 * @return {string} The type
 */
function valueType(value) {
	if (Array.isArray(value)) {
		return 'array'
	}
	return value === null ? 'string' : (VALUE_TYPES[typeof value] ?? 'string')
}

/**
 * The metadata rows read from an object's `@self` block.
 *
 * @param {object|undefined} self The object's `@self` block
 * @return {Array<Array>} The [key, value, hasAction] rows
 */
function selfMetadataRows(self) {
	return [
		['Version', orNotSet(self?.version), false],
		['Created', localTimeOrNotSet(self?.created), false],
		['Updated', localTimeOrNotSet(self?.updated), false],
		['Validation', validationText(self), false],
		['Owner', orNotSet(self?.owner), false],
		['Application', orNotSet(self?.application), false],
		['Organisation', orNotSet(self?.organisation), false],
	]
}

/**
 * Whether a schema uses composition but has no properties yet, so the list
 * endpoint returned it un-resolved.
 *
 * @param {object|null} schema The schema
 * @return {boolean} Whether to fetch the resolved schema
 */
function isUnresolved(schema) {
	if (!schema?.id) {
		return false
	}
	const composed = ['allOf', 'oneOf', 'anyOf'].some(
		(key) => (schema[key]?.length || 0) > 0,
	)
	return composed && Object.keys(schema.properties || {}).length === 0
}

/**
 * Fetch the resolved schema into the store.
 *
 * @param {object} schema The un-resolved schema
 * @return {Promise<boolean>} Whether the fetch succeeded
 */
async function fetchResolvedSchema(schema) {
	try {
		await schemaStore.getSchema(schema.id, { setItem: true })
		return true
	} catch {
		return false
	}
}

/**
 * Whether a value is missing or empty.
 *
 * @param {unknown} value The value
 * @return {boolean} Whether it is blank
 */
function isBlank(value) {
	return value === null || value === undefined || value === ''
}

/**
 * The actual type of a value as a schema names it.
 *
 * @param {unknown} value The value
 * @return {string} The type
 */
function actualType(value) {
	return Array.isArray(value) ? 'array' : typeof value
}

/**
 * The checks of a property value, in order; each returns its message or null.
 */
const PROPERTY_PROBLEMS = [
	(c) =>
		isBlank(c.value) && c.required
			? `Required property '${c.key}' is missing or empty`
			: null,
	(c) =>
		c.property.type !== actualType(c.value)
			? `Property '${c.key}' should be ${c.property.type} but is ${actualType(c.value)}`
			: null,
	(c) =>
		c.property.format === 'date-time' && !c.isValidDate(c.value)
			? `Property '${c.key}' should be a valid date-time format`
			: null,
	(c) =>
		c.property.const && c.value !== c.property.const
			? `Property '${c.key}' should be '${c.property.const}' but is '${c.value}'`
			: null,
]

/**
 * The message of the first property problem a check shows.
 *
 * @param {object} check The key, value, property and required flag being checked.
 * @return {string|null} The message, or null when no problem applies.
 */
function firstPropertyProblem(check) {
	for (const problem of PROPERTY_PROBLEMS) {
		const message = problem(check)
		if (message) return message
	}
	return null
}

/**
 * A value as JSON, or as plain text when it cannot be serialised.
 *
 * @param {object} value The value
 * @return {string} The text
 */
function jsonOrString(value) {
	try {
		return JSON.stringify(value)
	} catch {
		return String(value)
	}
}

/**
 * Whether a click landed on an inline control rather than on the row.
 *
 * @param {Element} target The clicked element
 * @return {boolean} Whether it is a control
 */
function isInlineControl(target) {
	return (
		target.tagName === 'INPUT'
		|| target.tagName === 'BUTTON'
		|| Boolean(target.closest('.value-input-container'))
	)
}

const INLINE_TYPES = ['string', 'number', 'integer', 'boolean']

/**
 * The object-relation tabs, in order: each shows its component for the open
 * object's register, schema and id.
 */
const RELATION_TABS = [
	{ title: t('openregister', 'Emails'), component: 'EmailsTab' },
	{ title: t('openregister', 'Events'), component: 'EventsTab' },
	{ title: t('openregister', 'Contacts'), component: 'ContactsTab' },
	{ title: t('openregister', 'Deck'), component: 'DeckTab' },
	{ title: t('openregister', 'Relations'), component: 'RelationsTab' },
]

/**
 * How a property change toast looks.
 */
const CHANGE_TOAST_STYLE = `
				position: fixed;
				top: 20px;
				right: 20px;
				background: var(--color-success);
				color: white;
				padding: 12px 16px;
				border-radius: 6px;
				box-shadow: 0 2px 8px rgba(0,0,0,0.2);
				z-index: 10000;
				font-size: 14px;
				max-width: 300px;
			`

/**
 * Take an element out of the page, if it is still in it.
 *
 * @param {HTMLElement} element The element
 * @return {void}
 */
function removeElement(element) {
	if (element.parentNode) {
		element.parentNode.removeChild(element)
	}
}

/**
 * The input component per editor kind (propertyEditor.js); text for any other.
 */
const INPUT_COMPONENTS = {
	switch: 'NcCheckboxRadioSwitch',
	date: 'NcDateTimePickerNative',
	select: 'NcSelect',
	file: 'file',
	translation: 'TranslationFieldEditor',
	geometry: 'GeometryEditor',
}

/**
 * Whether a value is a plain object (not null, not an array).
 *
 * @param {unknown} value The value
 * @return {boolean} True for a plain object
 */
function isPlainObject(value) {
	return Boolean(value) && typeof value === 'object' && !Array.isArray(value)
}

/**
 * Whether a value is empty: null, undefined or the empty string.
 *
 * @param {unknown} value The value
 * @return {boolean} True when empty
 */
function isEmptyValue(value) {
	return value === null || value === undefined || value === ''
}

export default {
	name: 'ViewObject',
	components: {
		RecordTemplatePicker,
		CnDialog,
		NcButton,
		NcNoteCard,
		NcTextField,
		NcCheckboxRadioSwitch,
		NcLoadingIcon,
		NcDateTimePickerNative,
		NcActions,
		NcActionButton,
		NcEmptyContent,
		NcSelect,
		GeometryEditor,
		TranslationFieldEditor,
		CodeMirror,
		AppTabs,
		AppTab,
		CloseCancelButton,
		Cancel,
		FileOutline,
		OpenInNew,
		Delete,
		Upload,
		LockOutline,
		ContentCopy,
		Check,
		ContentSave,
		TextBoxOutline,
		Tag,
		FormatListChecks,
		Alert,
		AlertCircle,
		Plus,
		ExclamationThick,
		ArrowRight,
		PaginationComponent,
		EmailsTab,
		EventsTab,
		ContactsTab,
		DeckTab,
		RelatedObjectsTable,
		RelationsTab,
	},

	data() {
		return {
			...dialogState(),
			...editorState(),
			tabOptions: viewObjectTabs(),
			...attachmentState(),
			// Register/Schema selection for new objects with multiple options
			...newObjectSelection(),
			...filesPage(),
			...propertySaveState(),
		}
	},

	computed: {
		/**
		 * @return {Array<{title: string, component: string}>} The relation tabs
		 * @spec exclude static tab list
		 */
		relationTabs() {
			return RELATION_TABS
		},

		// Check if we need to show register/schema selection
		/**
		 * @spec exclude computed gate for register/schema selection step
		 */
		showRegisterSchemaSelection() {
			return (
				this.isNewObject
				&& !this.registerSchemaSelectionConfirmed
				&& (this.availableRegisters.length > 1
					|| this.availableSchemas.length > 1)
			)
		},

		// Available registers for selection
		/**
		 * @spec exclude computed display helper exposing store registers
		 */
		availableRegisters() {
			return objectStore.availableRegistersForNewObject || []
		},

		// Available schemas for selection
		/**
		 * @spec exclude computed display helper exposing store schemas
		 */
		availableSchemas() {
			return objectStore.availableSchemasForNewObject || []
		},

		// Can proceed to properties if selections are made
		/**
		 * @spec exclude computed form-validation gate
		 */
		canProceedToProperties() {
			const hasRegister =
				this.availableRegisters.length === 1
				|| this.selectedRegisterForNewObject
			const hasSchema =
				this.availableSchemas.length === 1 || this.selectedSchemaForNewObject
			return hasRegister && hasSchema
		},

		/**
		 * @spec exclude computed display helper building property rows from schema
		 */
		objectProperties() {
			// For new objects, show schema properties with default values
			if (!objectStore?.objectItem) {
				return newObjectRows(this.currentSchema)
			}

			const objectData = objectStore.objectItem
			const schemaProperties = this.currentSchema?.properties || {}

			// Start with properties that exist in the object
			const existingProperties = Object.entries(objectData).filter(
				([key]) => key !== '@self' && key !== 'id',
			)

			// Add schema properties that don't exist in the object yet
			const missingSchemaProperties = missingSchemaRows(
				objectData,
				schemaProperties,
			)

			// Combine existing properties and missing schema properties
			return [...existingProperties, ...missingSchemaProperties]
		},

		/**
		 * @spec exclude computed JSON display helper
		 */
		editorContent() {
			return JSON.stringify(objectStore.objectItem, null, 2)
		},

		/**
		 * @spec exclude computed accessor for active register from store
		 */
		currentRegister() {
			return registerStore.registerItem
		},

		/**
		 * The register's languages, which give a translatable field one input each.
		 *
		 * @spec openspec/specs/objects-crud/spec.md#requirement-req-rfce-001-the-record-form-gives-each-declared-field-its-own-editor
		 * @return {Array<string>}
		 */
		registerLanguages() {
			const languages = this.currentRegister?.languages
			return Array.isArray(languages) ? languages : []
		},

		/**
		 * @spec exclude computed accessor merging inherited schema properties for display
		 */
		currentSchema() {
			const schema = schemaStore.schemaItem
			const allOf = schema?.allOf || []
			if (!allOf.length) {
				return schema
			}
			// Merge inherited properties from allOf parent schemas so extended schemas
			// expose the full property set (own + inherited) in the form dialog.
			const inherited = inheritedProperties(
				schema.allOf,
				schemaStore.schemaList,
			)
			return {
				...schema,
				properties: { ...inherited, ...(schema.properties || {}) },
			}
		},

		/**
		 * @spec exclude computed aggregate loading flag for file actions
		 */
		loading() {
			return this.fileIdsLoading.length > 0
		},

		/**
		 * @spec exclude computed pagination slice of files
		 */
		paginatedFiles() {
			const files = objectStore.files?.results || []
			const start = (this.filesCurrentPage - 1) * this.filesPerPage
			const end = start + this.filesPerPage
			return files.slice(start, end)
		},

		/**
		 * @spec exclude computed total page count for files pagination
		 */
		filesTotalPages() {
			const totalFiles = objectStore.files?.results?.length || 0
			return Math.ceil(totalFiles / this.filesPerPage)
		},

		/**
		 * @spec exclude computed select-all state for current files page
		 */
		allFilesSelected() {
			return (
				this.paginatedFiles.length > 0
				&& this.paginatedFiles.every((file) =>
					this.selectedAttachments.includes(file.id),
				)
			)
		},

		/**
		 * @spec exclude computed indeterminate-selection state for files
		 */
		someFilesSelected() {
			return this.selectedAttachments.length > 0 && !this.allFilesSelected
		},

		/**
		 * @spec exclude computed display helper merging schema + object fields
		 */
		formFields() {
			// Schema properties first, then object properties the schema lacks.
			const fields = schemaFields(this.currentSchema)
			addObjectFields(fields, objectStore.objectItem)
			return fields
		},

		/**
		 * @spec exclude computed display helper building metadata rows
		 */
		metadataProperties() {
			// Return array of [key, value, hasAction] for metadata display
			// Use formData instead of objectStore.objectItem to reflect real-time changes
			const obj = this.formData || objectStore?.objectItem
			if (!obj) return []

			return [
				['ID', orNotSet(obj.id), true],
				['Register', orNotSet(this.registerTitle), false],
				['Schema', orNotSet(this.schemaTitle), false],
				...selfMetadataRows(obj['@self']),
			]
		},

		isNewObject() {
			return !objectStore?.objectItem || !objectStore?.objectItem['@self']?.id
		},

		/**
		 * Build the (register, schema, id) triple used by the entity-relations
		 * tabs (Emails, Events, Contacts, Deck, Relations). Returns null when
		 * any of the three is missing, so the tabs only render once a saved
		 * object is being viewed.
		 *
		 * @return {{register:(string|number), schema:(string|number), id:string}|null}
		 * @spec exclude computed context object for relation tabs
		 */
		relationContext() {
			const self = objectStore?.objectItem?.['@self']
			if (!self) {
				return null
			}
			const context = relationContextOf(self)
			return Object.values(context).every(Boolean) ? context : null
		},
	},

	watch: {
		objectStore: {
			/**
			 * @param {object} newValue
			 * @spec exclude watcher re-initializing data on store change
			 */
			handler(newValue) {
				if (newValue) {
					this.initializeData()
				}
			},

			deep: true,
		},

		// Watch for schema changes to re-initialize data
		currentSchema: {
			/**
			 * @param {object|null} newSchema
			 * @spec exclude watcher re-resolving schema and re-initializing data
			 */
			async handler(newSchema) {
				// The schema list endpoint returns un-resolved schemas — for schemas
				// using composition (allOf/oneOf/anyOf) `properties` is empty until
				// the detail endpoint merges in the parent's properties. When the
				// active schema looks un-resolved, refetch via the detail endpoint
				// and let the watcher fire again with merged properties. If that
				// fetch fails, the un-resolved schema is used.
				if (
					isUnresolved(newSchema)
					&& (await fetchResolvedSchema(newSchema))
				) {
					return
				}
				this.refreshForSchema(newSchema)
			},

			immediate: true,
		},

		// Watch for register changes to re-initialize data
		currentRegister: {
			/**
			 * @param {object|null} newRegister
			 * @spec exclude watcher re-initializing data on register change
			 */
			handler(newRegister) {
				if (newRegister && this.isNewObject) {
					// Re-initialize data when register becomes available for new objects
					this.initializeData()
				}
			},

			immediate: true,
		},

		jsonData: {
			/**
			 * @param {string} newValue
			 * @spec exclude watcher syncing form from JSON editor
			 */
			handler(newValue) {
				if (!this.isInternalUpdate && this.isValidJson(newValue)) {
					this.updateFormFromJson()
				}
			},
		},

		formData: {
			/**
			 * @param {object} _newValue
			 * @spec exclude watcher syncing JSON editor from form
			 */
			handler(_newValue) {
				if (!this.isInternalUpdate) {
					this.updateJsonFromForm()
				}
			},

			deep: true,
		},
	},

	/**
	 * @spec exclude Vue lifecycle hook initializing modal data
	 */
	async mounted() {
		// Refetch the active schema by id so the store holds the resolved version
		// (with allOf/oneOf/anyOf composition merged in by the backend). The schema
		// list endpoint returns raw schemas with empty properties for extended
		// schemas — the detail endpoint resolves composition.
		if (schemaStore.schemaItem?.id) {
			try {
				await schemaStore.getSchema(schemaStore.schemaItem.id, {
					setItem: true,
				})
			} catch {
				// Fall through to use the un-resolved schema if the detail fetch fails
			}
		}

		// Initialize data when modal opens
		this.initializeData()
		this.loadTitles()

		// The render effect exists from here on, so $forceUpdate() is safe.
		this.isMounted = true
	},

	/**
	 * @spec exclude Vue lifecycle hook re-loading data on update
	 */
	updated() {
		if (!this.isUpdated && navigationStore.modal === 'viewObject') {
			this.isUpdated = true
			this.loadTitles()
			this.initializeData()
		}
	},

	methods: {
		/**
		 * Open a related object (a use, a user or a contract) in this modal.
		 *
		 * @param {object} object The related object
		 * @return {void}
		 * @spec exclude navigation from a related-object row, UI plumbing
		 */
		viewRelatedObject(object) {
			objectStore.setObjectItem(object)
			navigationStore.setModal('viewObject')
		},

		/**
		 * The value a property row shows: the edited one when the form holds
		 * one, else the stored one.
		 *
		 * @param {string} key The property
		 * @param {unknown} value Its stored value
		 * @return {unknown} The value to show
		 * @spec exclude property-table display helper
		 */
		propertyValue(key, value) {
			return this.formData[key] !== undefined ? this.formData[key] : value
		},

		/**
		 * The tooltip suffix that marks a property row as edited.
		 *
		 * @param {string} key The property
		 * @return {string} ' (edited)' for an edited property, else ''
		 * @spec exclude property-table display helper
		 */
		editedSuffix(key) {
			return this.formData[key] !== undefined ? ' (edited)' : ''
		},

		/**
		 * The register and schema ids of the open object, whether its `@self`
		 * holds them as ids or as embedded objects.
		 *
		 * @return {{registerId: (string|number), schemaId: (string|number)}} The ids
		 * @spec exclude id extraction shared by the file operations
		 */
		_getRegisterSchemaIds() {
			const rawRegister = objectStore.objectItem['@self']?.register
			const rawSchema = objectStore.objectItem['@self']?.schema
			const registerId =
				typeof rawRegister === 'object' && rawRegister !== null
					? rawRegister.id
					: rawRegister
			const schemaId =
				typeof rawSchema === 'object' && rawSchema !== null
					? rawSchema.id
					: rawSchema
			return { registerId, schemaId }
		},

		/**
		 * Returns { type, objectId } needed for all file store operations.
		 * Handles both string IDs and embedded register/schema objects.
		 *
		 * @spec openspec/specs/entity-management-modals/spec.md
		 */
		_getFileParams() {
			const { registerId, schemaId } = this._getRegisterSchemaIds()
			const objectId =
				objectStore.objectItem['@self']?.id || objectStore.objectItem?.id
			const type = `${registerId}-${schemaId}`
			if (!objectStore.objectTypes?.includes(type)) {
				objectStore.registerObjectType(type, schemaId, registerId)
			}
			return { type, objectId }
		},

		/**
		 * @spec exclude modal step transition handler for register/schema selection
		 */
		confirmRegisterSchemaSelection() {
			// Set the selected register and schema in the store
			const selectedRegister =
				this.selectedRegisterForNewObject || this.availableRegisters[0]
			const selectedSchema =
				this.selectedSchemaForNewObject || this.availableSchemas[0]

			registerStore.setRegisterItem(selectedRegister)
			schemaStore.setSchemaItem(selectedSchema)

			// Confirm selection so we show the properties
			this.registerSchemaSelectionConfirmed = true

			// Initialize data with the selected schema
			this.initializeData()
		},

		/**
		 * @spec exclude computed display helper for modal title
		 */
		getModalTitle() {
			if (!objectStore?.objectItem || !objectStore.objectItem['@self']?.id) {
				return 'Add Object'
			}

			return `${recordDisplayName(objectStore.objectItem)} (${schemaDisplayName(this.currentSchema)})`
		},

		/**
		 * @spec exclude form-state loader resolving register/schema titles for display
		 */
		async loadTitles() {
			// Only load titles if we have an existing object with @self data
			if (!objectStore.objectItem || !objectStore.objectItem['@self']) {
				this.registerTitle = t('openregister', 'Not set')
				this.schemaTitle = t('openregister', 'Not set')
				return
			}

			const register = await registerStore.getRegister(
				objectStore.objectItem['@self'].register,
			)
			const schema = await schemaStore.getSchema(
				objectStore.objectItem['@self'].schema,
			)

			this.registerTitle = register?.title || t('openregister', 'Not set')
			this.schemaTitle = schema?.title || t('openregister', 'Not set')
		},

		/**
		 * @spec exclude modal close + form-state reset handler
		 */
		closeModal() {
			// Clear state first
			clearFormState(this)
			clearNewObjectScope(this)
			clearPropertyChangeTimers(this)

			// Clear any timeouts
			clearTimeout(this.closeModalTimeout)

			// Close modal and dialog
			navigationStore.setModal(null)
			navigationStore.setDialog(null)
		},

		/**
		 * @param {boolean} isOpen
		 * @spec exclude modal open/close UI handler
		 */
		handleDialogClose(isOpen) {
			if (!isOpen) {
				this.closeModal()
			}
		},

		/**
		 * Open a file in the Nextcloud Files app
		 *
		 * @param {object} file - The file object to open
		 * @spec exclude opens file in Nextcloud Files app (UI navigation)
		 */
		openFile(file) {
			const dirPath = file.path.substring(0, file.path.lastIndexOf('/'))
			const cleanPath = dirPath.replace(/^\/admin\/files\//, '/')
			const filesAppUrl = `/index.php/apps/files/files/${file.id}?dir=${encodeURIComponent(cleanPath)}&openfile=true`
			window.open(filesAppUrl, '_blank')
		},

		formatFileSize: uploadSizeLabel,

		/**
		 * Truncate file name to prevent dialog alignment issues
		 *
		 * @param {string} fileName - The file name to truncate
		 * @return {string} The truncated file name (22 chars + ... if longer than 25)
		 * @spec exclude display helper truncating file name
		 */
		truncateFileName(fileName) {
			if (!fileName) return ''
			if (fileName.length <= 25) return fileName
			return fileName.substring(0, 22) + '...'
		},

		/**
		 * @param {unknown} value
		 * @spec exclude client-side date validation helper
		 */
		isValidDate(value) {
			return isValidDate(value)
		},

		/**
		 * @param {unknown} value The value to show.
		 * @param {object} [property] The schema property.
		 * @spec exclude display helper choosing the date rendering
		 */
		displaysAsDate(value, property) {
			return displaysAsDate(value, property)
		},

		/**
		 * @param {unknown} val
		 * @spec exclude display helper formatting value as JSON
		 */
		formatValue(val) {
			return JSON.stringify(val, null, 2)
		},

		getTheme,
		/**
		 * @param {string} text
		 * @spec exclude clipboard UI helper
		 */
		async copyToClipboard(text) {
			try {
				await navigator.clipboard.writeText(text)
				this.isCopied = true
				setTimeout(() => {
					this.isCopied = false
				}, 2000)
			} catch (err) {
				console.error('Failed to copy text:', err)
			}
		},

		/**
		 * @spec exclude form-state initializer seeding formData/jsonData
		 */
		initializeData() {
			const initialData = objectStore.objectItem
				? { ...objectStore.objectItem }
				: this.blankObjectData()
			this.formData = initialData
			this.jsonData = JSON.stringify(initialData, null, 2)
			if (objectStore.objectItem) {
				this.fetchObjectFiles(objectStore.objectItem)
				this.loadAllTranslations(objectStore.objectItem)
			}
		},

		/**
		 * Put every language of the record's translatable fields in the form.
		 * The record as the page holds it carries one negotiated string per
		 * translatable field (the reader's language, or its fallback), which
		 * the editor reads as the default language's value: an English reader
		 * saw the English text in the NL row, and saving wrote it over the
		 * Dutch. The record is read again with `_translations=all` and each
		 * translatable field takes its `{lang: value}` map, unless the user
		 * already changed it.
		 *
		 * @param {object} item The record.
		 * @return {Promise<void>}
		 * @spec openspec/specs/register-i18n/spec.md#scenario-edit-translations-via-language-tabs
		 */
		async loadAllTranslations(item) {
			const target = this.translationTarget(item)
			if (!target) {
				return
			}
			const before = this.formData
			const original = { ...before }
			try {
				const all = await fetchJson(target.url)
				if (all === undefined || this.formData !== before) return
				const keys = this.unchangedKeys(target.keys, original)
				this.applyTranslations(all, keys)
			} catch {
				// Keep the record as the page holds it.
			}
		},

		/**
		 * The keys whose form value still equals the original one.
		 *
		 * @param {string[]} keys The keys to look at.
		 * @param {object} original The form as it was.
		 * @return {string[]} The unchanged keys.
		 * @spec exclude helper of loadAllTranslations
		 */
		unchangedKeys(keys, original) {
			return keys.filter((key) => this.formData[key] === original[key])
		},

		/**
		 * What loadAllTranslations() fetches for a record: the URL of the
		 * record with every language and its translatable keys, or null when
		 * the record lacks an id, the schema translates nothing or the
		 * register has a single language.
		 *
		 * @param {object} item The record.
		 * @return {{url: string, keys: string[]}|null} The target.
		 * @spec exclude helper of loadAllTranslations
		 */
		translationTarget(item) {
			const ids = recordIdsOf(item)
			const keys = translatableKeys(this.currentSchema)
			if (!this.canTranslate(ids, keys)) {
				return null
			}
			return { url: this.translationsUrl(ids), keys }
		},

		/**
		 * Whether a record can be read with every language.
		 *
		 * @param {object} ids The record's ids.
		 * @param {string[]} keys The translatable keys.
		 * @return {boolean} True when it can.
		 * @spec exclude helper of translationTarget
		 */
		canTranslate(ids, keys) {
			return (
				hasRecordIds(ids)
				&& keys.length > 0
				&& this.registerLanguages.length >= 2
			)
		},

		/**
		 * The URL of a record with every language.
		 *
		 * @param {object} ids The record's ids.
		 * @return {string} The URL.
		 * @spec exclude helper of translationTarget
		 */
		translationsUrl(ids) {
			const { registerId, schemaId, objectId } = ids
			return generateUrl(
				`/apps/openregister/api/objects/${registerId}/${schemaId}/${objectId}?_translations=all`,
			)
		},

		/**
		 * Put the loaded translation maps of some keys in the form and the JSON.
		 *
		 * @param {object|null} all The record with every language.
		 * @param {string[]} keys The keys the user has not changed.
		 * @return {void}
		 * @spec exclude helper of loadAllTranslations
		 */
		applyTranslations(all, keys) {
			const next = { ...this.formData, ...translationMaps(all, keys) }
			this.formData = next
			this.jsonData = JSON.stringify(next, null, 2)
		},

		/**
		 * Start the new record from a template: a blank record with the
		 * template's values that still fit the schema. The record is saved
		 * through the normal save, so validation and RBAC apply as always.
		 *
		 * @param {object} applied The applied template.
		 * @param {object} applied.values The values that still fit.
		 * @return {void}
		 * @spec openspec/specs/record-templates/spec.md
		 */
		applyRecordTemplate({ values }) {
			this.formData = { ...this.blankObjectData(), ...(values || {}) }
		},

		/**
		 * The form data of a new record: blank metadata and, per schema
		 * property, its default or a blank value of its type.
		 *
		 * @return {object}
		 * @spec exclude form-state helper seeding a new record
		 */
		blankObjectData() {
			const initialData = {
				'@self': blankSelf(
					this.currentRegister?.id || '',
					this.currentSchema?.id || '',
				),
			}
			for (const [key, property] of Object.entries(
				this.currentSchema?.properties || {},
			)) {
				initialData[key] = initialValueFor(property)
			}
			return initialData
		},

		/**
		 * Fetch the files of an existing record under its register-schema type.
		 *
		 * @param {object} item The record.
		 * @spec exclude store plumbing fetching a record's files
		 */
		fetchObjectFiles(item) {
			const ids = recordIdsOf(item)
			if (!hasRecordIds(ids)) {
				return
			}
			const { registerId, schemaId, objectId } = ids
			const type = `${registerId}-${schemaId}`
			if (!objectStore.objectTypes?.includes(type)) {
				objectStore.registerObjectType(type, schemaId, registerId)
			}
			objectStore.fetchFiles(type, objectId)
		},

		/**
		 * @spec exclude modal submit handler delegating to objectStore.saveObject
		 */
		async saveObject() {
			if (!this.currentRegister || !this.currentSchema) {
				this.error = t('openregister', 'Register and schema are required')
				return
			}
			await this.storeAndMarkSaved()
		},

		/**
		 * Store the form and mark it saved, or show why it failed.
		 *
		 * @return {Promise<void>}
		 * @spec exclude modal submit handler delegating to objectStore.saveObject
		 */
		async storeAndMarkSaved() {
			this.isSaving = true
			this.error = null

			try {
				this.markSaved(await this.storeObject(this.objectPayload()))
			} catch (e) {
				this.error = e.message || t('openregister', 'Failed to save object')
				this.success = false
			} finally {
				this.isSaving = false
			}
		},

		/**
		 * Show whether the save returned an object. After a save the form is
		 * re-initialised from the saved object and the notice clears after 2
		 * seconds.
		 *
		 * @spec exclude modal submit handler delegating to objectStore.saveObject
		 * @param {object|null} data The saved object
		 * @return {void}
		 */
		markSaved(data) {
			this.success = !!data
			if (this.success) {
				this.initializeData()
				setTimeout(() => {
					this.success = null
				}, 2000)
			}
		},

		/**
		 * The object to save: the parsed JSON on the JSON tab, the form data
		 * otherwise.
		 *
		 * @spec exclude modal submit handler delegating to objectStore.saveObject
		 * @return {object} The object to save
		 * @throws {Error} When the JSON is empty or does not parse
		 */
		objectPayload() {
			if (this.activeTab !== 1) {
				return this.formData
			}
			if (!this.jsonData.trim()) {
				throw new Error('JSON data cannot be empty')
			}
			try {
				return JSON.parse(this.jsonData)
			} catch (e) {
				throw new Error('Invalid JSON format: ' + e.message, { cause: e })
			}
		},

		/**
		 * Save the object under the current register and schema, select the
		 * saved object and refresh the lists that show it.
		 *
		 * @spec exclude modal submit handler delegating to objectStore.saveObject
		 * @param {object} dataToSave The object to save
		 * @return {Promise<object|null>} The saved object
		 */
		async storeObject(dataToSave) {
			const type = `${this.currentRegister.id}-${this.currentSchema.id}`
			this.registerStoreType(type)
			const data = await objectStore.saveObject(type, dataToSave)
			if (!data) {
				throw new Error(this.saveFailureMessage(type))
			}
			objectStore.setObjectItem(data)
			await this.refreshSavedObjectLists()
			return data
		},

		/**
		 * Register the current register and schema as an object type.
		 *
		 * @param {string} type The object type key.
		 * @return {void}
		 * @spec exclude helper of storeObject
		 */
		registerStoreType(type) {
			objectStore.registerObjectType(
				type,
				this.currentSchema.id,
				this.currentRegister.id,
			)
		},

		/**
		 * The reason a save was refused. The store answers a refused save with
		 * null and keeps the server's reason (naming the property) until its
		 * next request.
		 *
		 * @param {string} type The object type key.
		 * @return {string} The message.
		 * @spec exclude helper of storeObject
		 */
		saveFailureMessage(type) {
			return (
				objectStore.errors?.[type]?.message
				|| t('openregister', 'Failed to save object')
			)
		},

		/**
		 * Refresh the object list of the current register and schema and the
		 * search collection after a save.
		 *
		 * @return {Promise<void>}
		 * @spec exclude modal submit handler delegating to objectStore.saveObject
		 */
		async refreshSavedObjectLists() {
			await objectStore.refreshObjectList({
				register: this.currentRegister.id,
				schema: this.currentSchema.id,
			})
			objectStore.refetchSearchCollection()
		},

		/**
		 * @spec exclude form/JSON sync helper (JSON editor to form)
		 */
		updateFormFromJson() {
			if (this.isInternalUpdate) return

			try {
				this.isInternalUpdate = true
				const parsed = JSON.parse(this.jsonData)
				this.formData = parsed
			} catch {
				this.error = t('openregister', 'Invalid JSON format')
			} finally {
				this.$nextTick(() => {
					this.isInternalUpdate = false
				})
			}
		},

		/**
		 * @spec exclude form/JSON sync helper (form to JSON editor)
		 */
		updateJsonFromForm() {
			if (this.isInternalUpdate) return

			try {
				this.isInternalUpdate = true
				this.jsonData = JSON.stringify(this.formData, null, 2)
			} catch (e) {
				console.error('Error updating JSON:', e)
			} finally {
				this.$nextTick(() => {
					this.isInternalUpdate = false
				})
			}
		},

		/**
		 * @param {string} str
		 * @spec exclude client-side JSON validation helper
		 */
		isValidJson(str) {
			if (!str || !str.trim()) {
				return false
			}
			try {
				JSON.parse(str)
				return true
			} catch {
				return false
			}
		},

		/**
		 * @spec exclude JSON formatting UI helper
		 */
		formatJSON() {
			try {
				if (this.jsonData) {
					const parsed = JSON.parse(this.jsonData)
					this.jsonData = JSON.stringify(parsed, null, 2)
				}
			} catch {
				// Keep invalid JSON as-is
			}
		},

		setFieldValue(key, value) {
			this.formData[key] = value
		},

		/**
		 * @param {string} key
		 * @param {{index: number, value: unknown}} item The position and the new value
		 * @spec exclude form-state helper updating an array item
		 */
		updateArrayItem(key, { index, value }) {
			if (!this.formData[key]) {
				this.formData[key] = []
			}
			this.formData[key][index] = value
		},

		/**
		 * @param {unknown} v
		 * @spec exclude display/payload coercion helper for null values
		 */
		toDisplay(v) {
			return v === null ? '' : v
		},

		/**
		 * @param {unknown} v
		 * @spec exclude display/payload coercion helper for empty values
		 */
		toPayload(v) {
			return v === '' ? null : v
		},

		/**
		 * @param {string} key
		 * @spec exclude form-state helper adding an array item
		 */
		addArrayItem(key) {
			if (!this.formData[key] || !Array.isArray(this.formData[key])) {
				this.formData[key] = []
			}
			this.formData[key].push('')
		},

		/**
		 * @param {string} key
		 * @param {number} i
		 * @spec exclude form-state helper removing an array item
		 */
		removeArrayItem(key, i) {
			if (this.formData[key] && Array.isArray(this.formData[key])) {
				this.formData[key].splice(i, 1)
			}
		},

		/**
		 * @param {string} key
		 * @param {string} val
		 * @spec exclude form-state helper updating an object-typed field
		 */
		updateObjectField(key, val) {
			this.objectEditors[key] = val
			try {
				this.formData[key] = JSON.parse(val)
			} catch (e) {
				console.error('Invalid JSON format:', e)
			}
		},

		/**
		 * @param {boolean} checked
		 * @spec exclude file-selection UI toggle (select all)
		 */
		toggleSelectAllFiles(checked) {
			if (checked) {
				// Add all current page files to selection
				this.paginatedFiles.forEach((file) => {
					if (!this.selectedAttachments.includes(file.id)) {
						this.selectedAttachments.push(file.id)
					}
				})
			} else {
				// Remove all current page files from selection
				const currentPageIds = this.paginatedFiles.map((file) => file.id)
				this.selectedAttachments = this.selectedAttachments.filter(
					(id) => !currentPageIds.includes(id),
				)
			}
		},

		/**
		 * @param {string|number} fileId
		 * @param {boolean} checked
		 * @spec exclude file-selection UI toggle (single file)
		 */
		toggleFileSelection(fileId, checked) {
			if (checked) {
				if (!this.selectedAttachments.includes(fileId)) {
					this.selectedAttachments.push(fileId)
				}
			} else {
				this.selectedAttachments = this.selectedAttachments.filter(
					(id) => id !== fileId,
				)
			}
		},

		/**
		 * @param {number} page
		 * @spec exclude files pagination UI handler
		 */
		onFilesPageChanged(page) {
			this.filesCurrentPage = page
		},

		/**
		 * @param {number} pageSize
		 * @spec exclude files page-size UI handler
		 */
		onFilesPageSizeChanged(pageSize) {
			this.filesPerPage = pageSize
			this.filesCurrentPage = 1
		},

		/**
		 * @spec exclude router navigation UI handler to audit trails
		 */
		viewAuditTrails() {
			// Close the current modal and navigate to audit trails
			this.closeModal()
			this.$router.push('/audit-trails')
		},

		// Apply a batch action across the selected files. Prefers the
		// shared-store batchFiles action (one POST to /files/batch); falls
		// back to N sequential single-file calls when the runtime store
		// doesn't expose batchFiles yet (older @conduction/nextcloud-vue).
		/**
		 * @param {string} action
		 * @param {Function} perFileFallback
		 * @spec exclude file batch-action dispatch helper delegating to objectStore.batchFiles
		 */
		async _runBatchAction(action, perFileFallback) {
			if (this.selectedAttachments.length === 0) return
			const { type, objectId } = this._getFileParams()
			const fileIds = [...this.selectedAttachments]

			if (typeof objectStore.batchFiles === 'function') {
				await objectStore.batchFiles(type, objectId, action, fileIds)
				return
			}

			// Legacy fallback: loop the per-file action.
			for (const fileId of fileIds) {
				await perFileFallback(type, objectId, fileId)
			}
		},

		/**
		 * @spec exclude bulk file-delete handler delegating to objectStore
		 */
		async deleteSelectedFiles() {
			if (this.selectedAttachments.length === 0) return

			try {
				this.fileIdsLoading = [...this.selectedAttachments]
				await this._runBatchAction('delete', (type, objectId, fileId) =>
					objectStore.deleteFile(type, objectId, fileId),
				)
				this.selectedAttachments = []
			} catch (error) {
				// eslint-disable-next-line no-console
				console.error('Failed to delete selected files:', error)
			} finally {
				this.fileIdsLoading = []
			}
		},

		/**
		 * @param {object} file
		 * @spec exclude single file-delete handler delegating to objectStore.deleteFile
		 */
		async deleteFile(file) {
			try {
				this.fileIdsLoading.push(file.id)
				const { type, objectId } = this._getFileParams()
				await objectStore.deleteFile(type, objectId, file.id)
			} catch (error) {
				// eslint-disable-next-line no-console
				console.error('Failed to delete file:', error)
			} finally {
				this.fileIdsLoading = this.fileIdsLoading.filter(
					(id) => id !== file.id,
				)
			}
		},

		/**
		 * @param {object} file
		 * @spec exclude form-state handler entering file-label edit mode
		 */
		async editFileLabels(file) {
			this.editingLabelsFileId = file.id
			this.editingLabels = [...(file.labels || [])]
			const tags = await objectStore.fetchTags()
			this.availableLabels = Array.isArray(tags)
				? tags
				: objectStore.getTags || []
		},

		/**
		 * @spec exclude form-state handler cancelling file-label edit
		 */
		cancelFileLabels() {
			this.editingLabelsFileId = null
			this.editingLabels = []
		},

		// Persist label changes via the dedicated /files/{fileId}/labels
		// endpoint with optimistic UI: the in-memory attachment.labels
		// flips to the new value as soon as the user clicks save, and
		// reverts on error so the UI never lies if the request fails.
		// API call shape is implemented in services/fileMetadata.js so it
		// can be unit-tested without mounting this modal.
		/**
		 * @param {object} file
		 * @spec exclude file-label save handler delegating to services/fileMetadata
		 */
		async saveFileLabels(file) {
			// Snapshot the current value so we can revert on failure.
			const previousLabels = Array.isArray(file.labels) ? [...file.labels] : []
			const nextLabels = [...this.editingLabels]

			// Optimistic update — flip the in-memory file row immediately.
			file.labels = nextLabels
			this.labelsLoading = true

			try {
				await this.persistFileLabels(file.id, nextLabels)
				this.cancelFileLabels()
			} catch (error) {
				// Revert the optimistic update so the UI matches the server.
				file.labels = previousLabels
				// eslint-disable-next-line no-console
				console.error('Failed to save file labels:', error)
			} finally {
				this.labelsLoading = false
			}
		},

		/**
		 * Store a file's labels, then re-fetch the files to pick up
		 * server-side normalisation (dedup, tag resolution) and any other
		 * field that changes as a side effect of the label update.
		 *
		 * @param {number|string} fileId The file
		 * @param {string[]} labels Its new labels
		 * @return {Promise<void>}
		 * @spec exclude file-label save handler delegating to services/fileMetadata
		 */
		async persistFileLabels(fileId, labels) {
			const { type, objectId } = this._getFileParams()
			const { registerId, schemaId } = this._getRegisterSchemaIds()
			await updateFileLabels({
				registerId,
				schemaId,
				objectId,
				fileId,
				labels,
			})
			await objectStore.fetchFiles(type, objectId)
		},

		/**
		 * @param {string} key
		 * @param {unknown} value
		 * @spec exclude computed CSS-class helper for property validation state
		 */
		getPropertyValidationClass(key, value) {
			// Skip @self as it's metadata
			if (key === '@self') {
				return ''
			}
			const schemaProperty = this.currentSchema?.properties?.[key]
			if (!schemaProperty) {
				// Property exists in object but not in schema - warning (yellow)
				return 'property-warning'
			}
			if (!holdsKey(objectStore.objectItem, key)) {
				// Property exists in schema but not in object yet - neutral (no special class)
				return 'property-new'
			}
			// In both schema and object: valid (green) or invalid (red)
			return this.isValidPropertyValue(key, value)
				? 'property-valid'
				: 'property-invalid'
		},

		/**
		 * @param {string} key The property, which the current schema defines
		 * @param {unknown} value
		 * @spec exclude client-side property-value validation helper
		 */
		isValidPropertyValue(key, value) {
			const schemaProperty = this.currentSchema.properties[key]
			const isRequired =
				this.currentSchema?.required?.includes(key)
				|| schemaProperty.required
			return isValidPropertyValue(value, {
				property: schemaProperty,
				isRequired,
			})
		},

		/**
		 * @param {string} key
		 * @param {unknown} value
		 * @spec exclude display helper building property error message
		 */
		getPropertyErrorMessage(key, value) {
			const property = this.currentSchema?.properties?.[key]
			if (!property) {
				return `Property '${key}' is not defined in the current schema. This property exists in the object but is not part of the schema definition.`
			}
			return (
				firstPropertyProblem(this.propertyCheck(key, value))
				|| `Property '${key}' has an invalid value`
			)
		},

		/**
		 * The input of the property problem check.
		 *
		 * @param {string} key The property key.
		 * @param {unknown} value The value.
		 * @return {object} The check input.
		 * @spec exclude helper of getPropertyErrorMessage
		 */
		propertyCheck(key, value) {
			const property = this.currentSchema?.properties?.[key]
			return {
				key,
				value,
				property,
				required: this.isRequiredProperty(key, property),
				isValidDate: (v) => this.isValidDate(v),
			}
		},

		/**
		 * Whether a property must have a value: the schema lists it as
		 * required, or the property says so itself.
		 *
		 * @param {string} key The property
		 * @param {object} property Its schema definition
		 * @return {boolean} True when required
		 */
		isRequiredProperty(key, property) {
			return this.currentSchema?.required?.includes(key) || property.required
		},

		getPropertyWarningMessage(key, _value) {
			return `Property '${key}' exists in the object but is not defined in the current schema. This might happen when property names are changed in the schema.`
		},

		getPropertyNewMessage(key) {
			return `Property '${key}' is defined in the schema but doesn't have a value yet. Click to add a value.`
		},

		/**
		 * Convert any value to a string suitable for NcTextField
		 *
		 * @param {*} value - The value to convert
		 * @return {string} The string representation
		 * @spec exclude display helper coercing value to string
		 */
		getStringValue(value) {
			if (value === null || value === undefined) {
				return ''
			}
			return typeof value === 'object' ? jsonOrString(value) : String(value)
		},

		/**
		 * @param {string} key
		 * @param {MouseEvent} event
		 * @spec exclude table-row click UI handler for inline edit
		 */
		handleRowClick(key, event) {
			// Don't select when clicking an input or button, or reselect the selected row.
			if (isInlineControl(event.target) || this.selectedProperty === key) {
				return
			}
			const value =
				this.formData[key] !== undefined
					? this.formData[key]
					: this.objectProperties.find(([k]) => k === key)?.[1]
			if (!this.isPropertyEditable(key, value)) {
				this.warnNotEditable(key, value)
				return
			}
			this.editInline(key)
		},

		/**
		 * Show why a property cannot be edited, when there is a reason.
		 *
		 * @param {string} key The property
		 * @param {*} value Its value
		 * @spec exclude UI plumbing — editability warning toast
		 */
		warnNotEditable(key, value) {
			const warning = this.getEditabilityWarning(key, value)
			if (warning) {
				showWarning(warning)
			}
		},

		/**
		 * Start editing a property inline when its type allows it (same as
		 * EditObject.vue); free-form properties outside the schema always can.
		 * A `geo:*` property is an object, but has its own editor (the
		 * geometry editor), so it is edited inline too.
		 *
		 * @param {string} key The property
		 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-001-a-geometry-is-validated-on-save
		 */
		editInline(key) {
			const schemaProperty = this.currentSchema?.properties?.[key]
			if (
				!schemaProperty
				|| INLINE_TYPES.includes(schemaProperty.type)
				|| editorFor(schemaProperty, this.registerLanguages) === 'geometry'
			) {
				this.selectProperty(key)
				return
			}
			showWarning(
				`Property '${this.getPropertyDisplayName(key)}' has type '${schemaProperty.type}' which is not supported for inline editing. Use the Data tab for complex types.`,
			)
		},

		/**
		 * @param {string} key
		 * @spec exclude form-state handler selecting/focusing a property for edit
		 */
		selectProperty(key) {
			this.selectedProperty = key

			// Focus the input field after Vue updates the DOM
			this.$nextTick(() => {
				if (
					this.$refs.propertyValueInput
					&& this.$refs.propertyValueInput[0]
				) {
					const input =
						this.$refs.propertyValueInput[0].$el.querySelector('input')
					if (input) {
						input.focus()
						input.select()
					}
				}
			})
		},

		/**
		 * @param {string} key
		 * @param {unknown} newValue
		 * @spec exclude form-state handler updating a property value with type coercion
		 */
		updatePropertyValue(key, newValue) {
			// Get the old value for comparison
			const oldValue = this.shownValueOf(key)

			// Convert value based on schema property type
			const schemaProperty = this.currentSchema?.properties?.[key]
			const convertedValue = convertInputValue(newValue, schemaProperty)

			// Update the form data using Vue 3 reactivity
			this.formData = { ...this.formData, [key]: convertedValue }

			// Show notification if value actually changed (debounced)
			if (oldValue !== convertedValue) {
				// Store pending notification info
				this.pendingNotifications[key] = {
					oldValue,
					newValue: convertedValue,
				}
				this.debounceChangeNotice(key)
			}
		},

		/**
		 * A property's value as the form shows it: the edited value, else the
		 * value of its row.
		 *
		 * @param {string} key The property
		 * @return {unknown} The value
		 */
		shownValueOf(key) {
			return this.formData[key] !== undefined
				? this.formData[key]
				: this.objectProperties.find(([k]) => k === key)?.[1]
		},

		/**
		 * Show a property's pending change notice 500 ms after its last change.
		 *
		 * @param {string} key The property
		 * @return {void}
		 */
		debounceChangeNotice(key) {
			// Clear existing debounce timer for this property
			if (this.propertyChangeDebounceTimers[key]) {
				clearTimeout(this.propertyChangeDebounceTimers[key])
			}

			// Set new debounce timer (500ms delay)
			this.propertyChangeDebounceTimers[key] = setTimeout(
				() => this.showPendingChange(key),
				500,
			)
		},

		/**
		 * Re-initialize a new object's data once its schema is there, and let Vue
		 * re-evaluate computed properties. That is only legal once the render
		 * effect exists — see the `isMounted` note in data().
		 *
		 * @param {object|null} newSchema The schema now selected
		 * @return {void}
		 */
		refreshForSchema(newSchema) {
			if (newSchema && this.isNewObject) {
				this.initializeData()
			}
			if (this.isMounted) {
				this.$forceUpdate()
			}
		},

		/**
		 * Show a property's pending change notice, and forget it and its timer.
		 *
		 * @param {string} key The property
		 * @return {void}
		 */
		showPendingChange(key) {
			const notification = this.pendingNotifications[key]
			if (notification) {
				this.showPropertyChangeNotification(key, notification)
				delete this.pendingNotifications[key]
			}
			delete this.propertyChangeDebounceTimers[key]
		},

		/**
		 * Remove all existing toast notifications
		 *
		 * @spec exclude toast cleanup UI helper
		 */
		clearAllToasts() {
			const toasts = document.querySelectorAll(
				'.property-change-toast, .property-warning-toast',
			)
			toasts.forEach((toast) => {
				if (toast.parentNode) {
					toast.parentNode.removeChild(toast)
				}
			})
		},

		/**
		 * @param {string} key
		 * @param {{oldValue: unknown, newValue: unknown}} change The value before and after
		 * @spec exclude toast notification UI helper for property changes
		 */
		showPropertyChangeNotification(key, { oldValue, newValue }) {
			// Clear any existing toasts before showing a new one
			this.clearAllToasts()

			// Create a simple notification - you could replace this with a proper toast library
			const notification = document.createElement('div')
			notification.className = 'property-change-toast'
			notification.style.cssText = CHANGE_TOAST_STYLE
			notification.textContent = `Property '${key}' changed from '${oldValue}' to '${newValue}'`

			document.body.appendChild(notification)

			// Remove notification after 3 seconds
			setTimeout(() => removeElement(notification), 3000)
		},

		/**
		 * @param {string} key
		 * @spec exclude display helper checking string-typed property
		 */
		isStringProperty(key) {
			const schemaProperty = this.currentSchema?.properties?.[key]
			return schemaProperty?.type === 'string'
		},

		/**
		 * Whether the object's own `@self.readOnlyProperties` lists this property:
		 * the reader may see it but its authorization rule does not let them
		 * change it. A hint the form follows; the server still refuses the write.
		 * A new record has no stored `@self`, so nothing is read-only there.
		 *
		 * @param {string} key The property
		 * @return {boolean} True when the reader may not change it
		 * @spec openspec/specs/row-field-level-security/spec.md#requirement-the-client-knows-which-fields-it-may-not-change
		 */
		isReadOnlyForReader(key) {
			const readOnly = objectStore?.objectItem?.['@self']?.readOnlyProperties
			return Array.isArray(readOnly) && readOnly.includes(key)
		},

		/**
		 * @param {string} key The property
		 * @param {unknown} value Its current value, for the immutable check
		 * @spec exclude display helper checking property editability (read-only for the reader, const, immutable)
		 */
		isPropertyEditable(key, value) {
			// The server says this reader may see the field but not change it.
			if (this.isReadOnlyForReader(key)) return false

			const schemaProperty = this.currentSchema?.properties?.[key]

			// If no schema property, allow editing (it's a free-form property)
			if (!schemaProperty) return true

			// A const property, or an immutable one that already has a value, cannot be edited
			return (
				schemaProperty.const === undefined
				&& !isFilledImmutable(schemaProperty, value)
			)
		},

		/**
		 * @param {string} key The property
		 * @param {unknown} value Its current value, named in the immutable warning
		 * @spec exclude display helper building editability warning text
		 */
		getEditabilityWarning(key, value) {
			if (this.isReadOnlyForReader(key)) {
				return t('openregister', 'Read only')
			}

			const schemaProperty = this.currentSchema?.properties?.[key]

			if (schemaProperty?.const !== undefined) {
				return `This property is constant and must always be '${schemaProperty.const}'. Const properties cannot be modified to maintain data integrity.`
			}

			if (isFilledImmutable(schemaProperty, value)) {
				return `This property is immutable and cannot be changed once it has a value. Current value: '${value}'. Immutable properties preserve data consistency.`
			}

			return null
		},

		/**
		 * @param {string} value
		 * @param {string} format
		 * @spec exclude display helper delegating to dateUtils.stringToDate
		 */
		stringToDate(value, format) {
			return stringToDate(value, format)
		},

		/**
		 * @param {string} key
		 * @spec exclude display helper mapping schema type to input type
		 */
		getPropertyInputType(key) {
			return inputTypeFor(this.currentSchema?.properties?.[key])
		},

		/**
		 * A stored geometry as an object for the geometry editor: a value kept
		 * as JSON text is read, anything else that is no object is none.
		 *
		 * @param {object|string|null} value The stored value.
		 * @return {object|null}
		 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-001-a-geometry-is-validated-on-save
		 */
		geometryValueFor(value) {
			if (typeof value === 'string') {
				return parseGeometryText(value).value
			}
			return value && typeof value === 'object' && !Array.isArray(value)
				? value
				: null
		},

		/**
		 * @param {string} key
		 * @spec exclude display helper mapping schema type to input component
		 */
		getPropertyInputComponent(key) {
			// One rule for the record form and the list's cells, in
			// propertyEditor.js (REQ-RFCE-001).
			const editor = editorFor(
				this.currentSchema?.properties?.[key],
				this.registerLanguages,
			)
			return INPUT_COMPONENTS[editor] || 'NcTextField'
		},

		/**
		 * The choices a property declares, for its select.
		 *
		 * @param {string} key The property.
		 * @return {Array<{value: *, label: string}>}
		 * @spec openspec/specs/objects-crud/spec.md#requirement-req-rfce-001-the-record-form-gives-each-declared-field-its-own-editor
		 */
		enumOptionsFor(key) {
			return enumOptions(this.currentSchema?.properties?.[key])
		},

		/**
		 * The option that holds the current value, or null.
		 *
		 * @param {string} key The property.
		 * @param {*} current The current value.
		 * @return {object|null}
		 * @spec exclude display helper: the select's current option
		 */
		enumOptionFor(key, current) {
			return (
				this.enumOptionsFor(key).find((option) => option.value === current)
				|| null
			)
		},

		/**
		 * A translatable value as the `{lang: value}` map the editor takes. A
		 * plain string is the default language's value.
		 *
		 * @param {*} current The current value.
		 * @return {object}
		 * @spec exclude display helper: shape a stored value for the translation editor
		 */
		translationValueFor(current) {
			if (isPlainObject(current)) return current
			const first = this.registerLanguages[0]
			if (isEmptyValue(current) || !first) return {}
			return { [first]: String(current) }
		},

		/**
		 * Read a chosen file and store it as the data URI the save path accepts.
		 *
		 * @param {string} key The property.
		 * @param {Event} event The change event of the file input.
		 * @return {Promise<void>}
		 * @spec openspec/specs/objects-crud/spec.md#requirement-req-rfce-001-the-record-form-gives-each-declared-field-its-own-editor
		 */
		async onPropertyFilePicked(key, event) {
			const file = event?.target?.files?.[0]
			if (!file) return
			this.updatePropertyValue(key, await readFileAsDataUri(file))
		},

		/**
		 * Get the display name for a property (title if available, otherwise key)
		 *
		 * @param {string} key - The property key
		 * @return {string} The display name
		 * @spec exclude display helper for property display name
		 */
		getPropertyDisplayName(key) {
			const schemaProperty = this.currentSchema?.properties?.[key]
			return schemaProperty?.title || key
		},

		/**
		 * Get the tooltip text for a property
		 *
		 * @param {string} key - The property key
		 * @return {string} The tooltip text
		 * @spec exclude display helper for property tooltip text
		 */
		getPropertyTooltip(key) {
			const schemaProperty = this.currentSchema?.properties?.[key]

			if (schemaProperty?.description) {
				// If we have both title and description, show both
				if (schemaProperty.title && schemaProperty.title !== key) {
					return `${schemaProperty.title}: ${schemaProperty.description}`
				}
				// If only description or title same as key, just show description
				return schemaProperty.description
			}

			// Fallback to property key info
			return `Property: ${key}`
		},

		/**
		 * Get the minimum value for a property
		 *
		 * @param {string} key - The property key
		 * @return {number|undefined} The minimum value
		 * @spec exclude display helper exposing schema minimum
		 */
		getPropertyMinimum(key) {
			const schemaProperty = this.currentSchema?.properties?.[key]
			return schemaProperty?.minimum
		},

		/**
		 * Get the maximum value for a property
		 *
		 * @param {string} key - The property key
		 * @return {number|undefined} The maximum value
		 * @spec exclude display helper exposing schema maximum
		 */
		getPropertyMaximum(key) {
			const schemaProperty = this.currentSchema?.properties?.[key]
			return schemaProperty?.maximum
		},

		/**
		 * Get the step value for a property
		 *
		 * @param {string} key - The property key
		 * @return {string|undefined} The step value
		 * @spec exclude display helper exposing input step
		 */
		getPropertyStep(key) {
			const schemaProperty = this.currentSchema?.properties?.[key]
			if (schemaProperty?.type === 'integer') {
				return '1'
			}
			if (schemaProperty?.type === 'number') {
				return 'any'
			}
			return undefined
		},

		/**
		 * @param {string} key
		 * @param {unknown} value
		 * @spec exclude display helper resolving value to show for a property
		 */
		getDisplayValue(key, value) {
			const schemaProperty = this.currentSchema?.properties?.[key]

			// If property is const, always show the const value
			if (schemaProperty?.const !== undefined) {
				return schemaProperty.const
			}

			// An edited value in formData wins. Otherwise the value itself, which
			// for a schema property the object lacks yet is the default
			// objectProperties set for it.
			return this.formData[key] !== undefined ? this.formData[key] : value
		},
	},
}
</script>

<style scoped>
/* Register/Schema Selection Step */
.selection-step {
	padding: 24px;
	min-height: 300px;
}

.selection-container {
	max-width: 600px;
	margin: 0 auto;
}

.selection-container h3 {
	margin-bottom: 12px;
	font-size: 20px;
	font-weight: 600;
}

.selection-hint {
	margin-bottom: 24px;
	color: var(--color-text-maxcontrast);
	font-size: 14px;
}

.selection-fields {
	display: flex;
	flex-direction: column;
	gap: 20px;
}

.selection-fields .field-group {
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.selection-fields .field-group label {
	font-weight: 600;
	font-size: 14px;
}

/* Property table row border colors matching validation states; the other
   row and icon rules live in the SCSS block below. */
.viewTableRow.property-valid {
	border-left: 4px solid var(--color-success);
}
</style>

<style scoped lang="scss">
@use '../../styles/modals.scss' as *;
/* ViewObject-specific overrides only */
.tableColumnActions {
	width: 100px;
	text-align: center;
}

/* Inline editing styles */
.viewTableRow {
	cursor: pointer;
	transition: background-color 0.2s ease;
}

.viewTableRow:hover {
	background-color: var(--color-background-hover);
}

.viewTableRow.selected-row {
	background-color: var(--color-primary-light);
}

.viewTableRow.edited-row {
	background-color: var(--color-success-light);
	border-left: 3px solid var(--color-success);
}

.viewTableRow.edited-row.selected-row {
	background-color: var(--color-primary-light);
	border-left: 3px solid var(--color-success);
}

.viewTableRow.property-invalid {
	background-color: var(--color-error-light);
	border-left: 4px solid var(--color-error);
}

.viewTableRow.property-warning {
	background-color: var(--color-warning-light);
	border-left: 4px solid var(--color-warning);
}

.viewTableRow.property-new {
	background-color: var(--color-primary-element-light);
	border-left: 4px solid var(--color-primary-element);
}

.prop-cell-content {
	display: flex;
	align-items: center;
	gap: 8px;
}

.validation-icon {
	flex-shrink: 0;
}

.error-icon {
	color: var(--color-error);
}

.warning-icon {
	color: var(--color-warning);
}

.lock-icon {
	color: var(--color-text-lighter);
}

.new-icon {
	color: var(--color-primary-element);
}

/* Icon colors for file status */
.warningIcon {
	color: var(--color-warning);
}

.publishedIcon {
	color: var(--color-success);
}

.viewTableRow.non-editable-row {
	background-color: var(--color-background-dark);
	cursor: not-allowed;
	opacity: 0.7;
}

.viewTableRow.non-editable-row:hover {
	background-color: var(--color-background-dark);
}

.value-cell {
	position: relative;
}

.value-input-container {
	padding: 0;
	margin: 0;
	width: 100%;
}

.value-input-container .text-field {
	margin: 0;
	padding: 0;
}

.json-value {
	max-height: 200px;
	overflow-y: auto;
	white-space: pre-wrap;
	font-family: monospace;
	font-size: 12px;
	background: var(--color-background-dark);
	padding: 8px;
	border-radius: 4px;
	margin: 0;
}

/* CodeMirror selection styles - matching EditObject modal */
.codeMirrorContainer {
	margin-block-start: 6px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	position: relative;
}

.codeMirrorContainer :deep(.cm-editor) {
	height: 100%;
	outline: none !important;
}

.codeMirrorContainer :deep(.cm-scroller) {
	overflow: auto;
}

.codeMirrorContainer :deep(.cm-content) {
	border-radius: 0 !important;
	border: none !important;
}

.codeMirrorContainer.light > .vue-codemirror {
	border: 1px dotted silver;
}

.codeMirrorContainer.dark > .vue-codemirror {
	border: 1px dotted grey;
}

@include code-mirror-theme;

@media (prefers-reduced-motion: reduce) {
	.viewTableRow {
		transition: none;
	}
}
</style>
