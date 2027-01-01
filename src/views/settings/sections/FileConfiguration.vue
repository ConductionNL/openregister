<template>
	<SettingsSection
		id="section-text-extraction"
		:name="t('openregister', 'Text extraction')"
		:description="
			t(
				'openregister',
				'Configure extraction pipelines for files, objects and detected entities',
			)
		"
		:loading="settingsStore.loadingFileSettings"
		:loadingMessage="t('openregister', 'Loading text extraction settings…')">
		<template #actions>
			<!-- File Actions Menu -->
			<NcActions
				:aria-label="t('openregister', 'File actions menu')"
				:menuName="t('openregister', 'Actions')">
				<template #icon>
					<DotsVertical :size="20" />
				</template>

				<!-- Discover Files -->
				<NcActionButton :disabled="isProcessing" @click="discoverFiles">
					<template #icon>
						<span class="action-icon-wrapper">
							<NcLoadingIcon v-if="discoveringFiles" :size="20" />
							<MagnifyIcon v-else :size="20" />
						</span>
					</template>
					{{ t('openregister', 'Discover files') }}
				</NcActionButton>

				<!-- Extract Pending Files -->
				<NcActionButton
					:disabled="isProcessing"
					@click="extractAllPendingFiles">
					<template #icon>
						<span class="action-icon-wrapper">
							<NcLoadingIcon v-if="extractingFiles" :size="20" />
							<FileDocumentIcon v-else :size="20" />
						</span>
					</template>
					{{ t('openregister', 'Extract pending files') }}
				</NcActionButton>

				<!-- Retry Failed Extractions -->
				<NcActionButton
					:disabled="isProcessing"
					@click="reprocessFailedFiles">
					<template #icon>
						<span class="action-icon-wrapper">
							<NcLoadingIcon v-if="retryingFiles" :size="20" />
							<RefreshIcon v-else :size="20" />
						</span>
					</template>
					{{ t('openregister', 'Retry failed extractions') }}
				</NcActionButton>
			</NcActions>
		</template>

		<!-- Whether uploads are scanned for malware, and the fix when they cannot be -->
		<MalwareScanStatus />

		<!-- Where the bytes of managed files live (read-only) -->
		<DocumentStoreStatus />

		<!-- Section Description -->
		<div class="section-description-full">
			<p class="main-description">
				{{
					t(
						'openregister',
						'Text extraction turns uploaded files, object attachments and captured communications into searchable text that AI features can process.',
					)
				}}
				{{
					t(
						'openregister',
						'Choose LLPhant (local PHP processing, best for simple files) or Dolphin AI (ByteDance API, best for complex documents, OCR, tables and formulas).',
					)
				}}
				{{
					t(
						'openregister',
						'Extracted text is split into chunks for embeddings and semantic search.',
					)
				}}
			</p>
			<p class="main-description info-note">
				<strong>📝 {{ t('openregister', 'Note:') }}</strong>
				{{
					t(
						'openregister',
						'Text extraction is required before LLM vectorization: upload, text extraction, chunking, then embedding. Without it, content cannot be vectorized for semantic search.',
					)
				}}
			</p>
		</div>

		<!-- Text Extraction Settings -->
		<SettingsCard
			:title="t('openregister', 'Text extraction')"
			icon="📄"
			:collapsible="true"
			:defaultCollapsed="true">
			<div class="settings-group compact">
				<div class="setting-item">
					<label for="extraction-scope">{{
						t('openregister', 'Extract text from')
					}}</label>
					<LabeledSelect
						v-model="fileSettings.extractionScope"
						inputId="extraction-scope"
						:inputLabel="t('openregister', 'Extraction scope')"
						:options="extractionScopes"
						@update:modelValue="saveSettings" />
					<p class="setting-description">
						{{
							t(
								'openregister',
								'Choose which files should have text extracted for search and AI features.',
							)
						}}
					</p>
				</div>

				<div class="setting-item">
					<label for="text-extractor">{{
						t('openregister', 'Text extractor')
					}}</label>
					<LabeledSelect
						v-model="fileSettings.textExtractor"
						inputId="text-extractor"
						:inputLabel="t('openregister', 'Text extraction engine')"
						:disabled="fileSettings.extractionScope.id === 'none'"
						:options="textExtractors"
						withIcon
						@update:modelValue="saveSettings" />
					<p class="setting-description">
						{{
							t(
								'openregister',
								'Choose the text extraction engine for processing documents.',
							)
						}}
					</p>
				</div>

				<!-- Dolphin API Configuration (only shown when Dolphin is selected) -->
				<div
					v-if="fileSettings.textExtractor.id === 'dolphin'"
					class="setting-item api-config">
					<div class="api-fields">
						<SettingsTextField
							id="dolphin-endpoint"
							v-model="fileSettings.dolphinApiEndpoint"
							:label="t('openregister', 'Dolphin API endpoint')"
							:hint="
								t('openregister', 'URL of your Dolphin API instance')
							"
							placeholder="https://api.your-dolphin-instance.com"
							@update:modelValue="saveSettings">
							<template #icon>
								<InformationIcon :size="20" />
							</template>
						</SettingsTextField>

						<SettingsTextField
							id="dolphin-key"
							v-model="fileSettings.dolphinApiKey"
							:label="t('openregister', 'Dolphin API key')"
							:hint="
								t(
									'openregister',
									'Your Dolphin API authentication key',
								)
							"
							type="password"
							:placeholder="t('openregister', 'Enter your API key')"
							@update:modelValue="saveSettings">
							<template #icon>
								<KeyIcon :size="20" />
							</template>
						</SettingsTextField>

						<NcButton variant="secondary" @click="testDolphinConnection">
							<template #icon>
								<ConnectionTestIcon
									:result="dolphinConnectionTested" />
							</template>
							{{ t('openregister', 'Test connection') }}
						</NcButton>
					</div>
				</div>

				<div class="setting-item">
					<label for="extraction-mode">{{
						t('openregister', 'Extraction mode')
					}}</label>
					<LabeledSelect
						v-model="fileSettings.extractionMode"
						inputId="extraction-mode"
						:inputLabel="t('openregister', 'Extraction mode')"
						:disabled="fileSettings.extractionScope.id === 'none'"
						:options="extractionModes"
						@update:modelValue="saveSettings" />
					<p class="setting-description">
						{{
							t(
								'openregister',
								'Control when extraction happens relative to file upload.',
							)
						}}
					</p>
				</div>
			</div>

			<!-- Processing Limits -->
			<div class="processing-limits-section">
				<h5>⚙️ {{ t('openregister', 'Processing limits') }}</h5>

				<!-- First row: File size, chunking strategy, batch size -->
				<div class="settings-group">
					<div class="setting-item">
						<label for="max-file-size">{{
							t('openregister', 'Text extraction ceiling (MB)')
						}}</label>
						<input
							id="max-file-size"
							v-model.number="fileSettings.maxFileSize"
							type="number"
							min="1"
							max="500"
							@change="saveSettings" />
						<p class="setting-description">
							{{
								t(
									'openregister',
									'Files larger than this are not opened for text extraction (1-500 MB); they stay findable by name and metadata',
								)
							}}
						</p>
					</div>

					<div class="setting-item">
						<label for="chunking-strategy">{{
							t('openregister', 'Chunking strategy')
						}}</label>
						<select
							id="chunking-strategy"
							v-model="fileSettings.chunkingStrategy"
							@change="saveSettings">
							<option value="RECURSIVE_CHARACTER">
								{{ t('openregister', 'Recursive character split') }}
							</option>
							<option value="CHARACTER">
								{{ t('openregister', 'Character split') }}
							</option>
							<option value="TOKEN">
								{{ t('openregister', 'Token split') }}
							</option>
							<option value="SENTENCE">
								{{ t('openregister', 'Sentence split') }}
							</option>
						</select>
						<p class="setting-description">
							{{
								t(
									'openregister',
									'How to split text into chunks for processing',
								)
							}}
						</p>
					</div>

					<div class="setting-item">
						<label for="batch-size">{{
							t('openregister', 'Batch processing size')
						}}</label>
						<input
							id="batch-size"
							v-model.number="fileSettings.batchSize"
							type="number"
							min="1"
							max="100"
							@change="saveSettings" />
						<p class="setting-description">
							{{
								t(
									'openregister',
									'Number of files to process in parallel background jobs',
								)
							}}
						</p>
					</div>
				</div>

				<!-- Second row: Chunk size and overlap -->
				<div class="settings-group" style="margin-top: 16px">
					<div class="setting-item">
						<label for="chunk-size">{{
							t('openregister', 'Chunk size (characters)')
						}}</label>
						<input
							id="chunk-size"
							v-model.number="fileSettings.chunkSize"
							type="number"
							min="100"
							max="10000"
							@change="saveSettings" />
						<p class="setting-description">
							{{
								t(
									'openregister',
									'Size of text chunks for processing and embeddings (100-10000 characters)',
								)
							}}
						</p>
					</div>

					<div class="setting-item">
						<label for="chunk-overlap">{{
							t('openregister', 'Chunk overlap (characters)')
						}}</label>
						<input
							id="chunk-overlap"
							v-model.number="fileSettings.chunkOverlap"
							type="number"
							min="0"
							max="1000"
							@change="saveSettings" />
						<p class="setting-description">
							{{
								t(
									'openregister',
									'Overlap between consecutive chunks to maintain context (0-1000 characters)',
								)
							}}
						</p>
					</div>

					<div class="setting-item">
						<label>{{ t('openregister', 'Search integration') }}</label>
						<NcCheckboxRadioSwitch
							v-model="fileSettings.includeInSearch"
							type="switch"
							@update:modelValue="saveSettings">
							{{ t('openregister', 'Include in search results') }}
						</NcCheckboxRadioSwitch>
						<p class="setting-description">
							{{
								t(
									'openregister',
									"Files appear in Nextcloud's global search",
								)
							}}
						</p>
					</div>
				</div>
			</div>
		</SettingsCard>

		<!-- Object Text Extraction Settings -->
		<SettingsCard
			:title="t('openregister', 'Object text extraction')"
			icon="📦"
			:collapsible="true"
			:defaultCollapsed="true">
			<div class="settings-group compact">
				<div class="setting-item">
					<label for="object-extraction-mode">{{
						t('openregister', 'Extraction mode')
					}}</label>
					<LabeledSelect
						v-model="objectSettings.extractionMode"
						inputId="object-extraction-mode"
						:inputLabel="t('openregister', 'Object extraction mode')"
						:options="extractionModes"
						@update:modelValue="saveObjectSettings" />
					<p class="setting-description">
						{{
							t(
								'openregister',
								'Control when text extraction happens for OpenRegister objects. Objects contain structured data that is converted to searchable text chunks.',
							)
						}}
					</p>
				</div>
			</div>
		</SettingsCard>

		<!-- Entity Recognition Settings -->
		<SettingsCard
			:title="t('openregister', 'Entity recognition')"
			icon="🔍"
			:collapsible="true"
			:defaultCollapsed="true">
			<div class="settings-group compact">
				<!-- Enable/Disable Toggle -->
				<div class="setting-item">
					<NcCheckboxRadioSwitch
						v-model="fileSettings.entityRecognitionEnabled"
						type="switch"
						@update:modelValue="saveSettings">
						{{ t('openregister', 'Enable entity recognition') }}
					</NcCheckboxRadioSwitch>
					<p class="setting-description">
						{{
							t(
								'openregister',
								'Detect personal data (names, emails, phone numbers, IBAN, BSN) in extracted text for GDPR compliance.',
							)
						}}
					</p>
				</div>

				<!-- Review gate: anonymised output waits for a person's check -->
				<div class="setting-item">
					<NcCheckboxRadioSwitch
						:modelValue="fileSettings.requireReview === true"
						:disabled="fileSettings.requireReview === null"
						type="switch"
						data-testid="require-review-switch"
						@update:modelValue="setRequireReview">
						{{
							t(
								'openregister',
								'Require a review before anonymised output is written',
							)
						}}
					</NcCheckboxRadioSwitch>
					<p class="setting-description" data-testid="require-review-note">
						{{
							t(
								'openregister',
								'When on, an anonymised copy is only made once every detection is decided and the document is marked as checked. Unattended pipelines, such as the Woo pipeline of OpenCatalogi, then wait for officers to decide.',
							)
						}}
					</p>
				</div>

				<!-- Mask form per detected type (REQ-PIS-010) -->
				<div class="setting-item">
					<label>{{ t('openregister', 'Mask form per type') }}</label>
					<MaskFormSettings
						:value="fileSettings.maskForms"
						:disabled="fileSettings.maskForms === null"
						@change="setMaskForms" />
				</div>

				<!-- Method Selector -->
				<div
					v-if="fileSettings.entityRecognitionEnabled"
					class="setting-item">
					<label for="entity-recognition-method">{{
						t('openregister', 'Detection method')
					}}</label>
					<LabeledSelect
						v-model="fileSettings.entityRecognitionMethod"
						inputId="entity-recognition-method"
						:inputLabel="t('openregister', 'Entity recognition method')"
						:options="entityRecognitionMethods"
						withIcon
						@update:modelValue="saveSettings" />
					<p class="setting-description">
						{{
							t(
								'openregister',
								'Choose how entities are detected. Regex is fast and local; external services provide better accuracy for names and context.',
							)
						}}
					</p>
				</div>

				<!-- Jurisdiction pattern sets, merged into every method's results -->
				<div
					v-if="fileSettings.entityRecognitionEnabled"
					class="setting-item">
					<label for="entity-pattern-sets">{{
						t('openregister', 'Country-specific identifiers')
					}}</label>
					<LabeledSelect
						:modelValue="selectedPatternSets"
						inputId="entity-pattern-sets"
						:inputLabel="
							t('openregister', 'Country-specific identifiers')
						"
						:options="entityPatternSetOptions"
						:multiple="true"
						:closeOnSelect="false"
						@update:modelValue="savePatternSets" />
					<p class="setting-description">
						{{
							t(
								'openregister',
								"Detected with every detection method. The default follows the server's default phone region.",
							)
						}}
					</p>
				</div>

				<!-- Backend availability (single source of truth: GET backend-state) -->
				<div
					v-if="fileSettings.entityRecognitionEnabled && backendState"
					class="setting-item">
					<label>{{ t('openregister', 'Detection backends') }}</label>
					<p class="setting-description backend-summary" role="status">
						{{
							t('openregister', 'Active method: {active}', {
								active: activeMethodLabel,
							})
						}}
						<span class="backend-summary-sep">·</span>
						{{
							t('openregister', 'Effective: {effective}', {
								effective: effectiveMethodLabel,
							})
						}}
						<span
							v-if="effectiveDiffersFromActive"
							class="backend-badge is-unavailable">
							{{ t('openregister', 'falling back') }}
						</span>
					</p>
					<ul class="backend-status-list">
						<li
							v-for="backend in backendStatusItems"
							:key="backend.name"
							class="backend-status-item"
							:class="{
								'is-active':
									backend.name === backendState.activeMethod,
							}">
							<span class="backend-name">{{ backend.label }}</span>
							<span
								v-if="backend.name === backendState.activeMethod"
								class="backend-badge active">
								{{ t('openregister', 'Active') }}
							</span>
							<span
								v-if="backend.recommended"
								class="backend-badge recommended">
								{{ t('openregister', 'Recommended') }}
							</span>
							<span
								class="backend-badge"
								:class="
									backend.available
										? 'is-available'
										: 'is-unavailable'
								">
								{{ backendStateLabel(backend) }}
							</span>
							<span
								v-if="
									backend.available && backend.latencyMs !== null
								"
								class="backend-latency">
								<!-- eslint-disable-next-line vue/no-bare-strings-in-template -- the SI unit symbol, not prose -->
								{{ backend.latencyMs }} ms
							</span>
							<span
								v-if="backendTestResults[backend.name]"
								class="backend-test-result"
								:class="backendTestResults[backend.name]"
								role="status">
								<CheckIcon
									v-if="
										backendTestResults[backend.name]
										=== 'success'
									"
									:size="18" />
								<AlertCircleIcon v-else :size="18" />
								<span class="backend-test-text">
									{{
										backendTestResults[backend.name]
										=== 'success'
											? t('openregister', 'Reachable')
											: t('openregister', 'Unreachable')
									}}
								</span>
							</span>
							<NcButton
								variant="tertiary"
								:disabled="testingBackendMethod === backend.name"
								:aria-label="
									t(
										'openregister',
										'Test connection for {backend}',
										{ backend: backend.label },
									)
								"
								@click="testBackend(backend.name)">
								<template #icon>
									<ConnectionTestIcon
										:result="backendTestResults[backend.name]"
										:testing="
											testingBackendMethod === backend.name
										"
										testingFirst />
								</template>
								{{ t('openregister', 'Test connection') }}
							</NcButton>
						</li>
					</ul>
					<OpenAnonymiserHint
						v-if="openAnonymiserHint"
						:hint="openAnonymiserHint"
						:installLink="openAnonymiserInstallLink" />

					<!-- What each backend is measured to find, and does with the text (anonymisation-discloses-itself) -->
					<div
						v-for="row in disclosureRows"
						:key="'disclosure-' + row.name"
						class="backend-disclosure"
						:data-testid="'backend-disclosure-' + row.name">
						<h4 class="backend-disclosure-title">
							{{ row.label }}
						</h4>
						<template v-if="row.accuracy.state === 'measured'">
							<p class="setting-description">
								{{
									t(
										'openregister',
										'Measured on {corpus} version {version} with {detector}, {date}',
										{
											corpus: row.accuracy.corpus,
											version: row.accuracy.corpusVersion,
											detector: row.accuracy.detector,
											date: row.accuracy.measuredAt,
										},
									)
								}}
							</p>
							<table class="backend-accuracy">
								<thead>
									<tr>
										<th scope="col">
											{{ t('openregister', 'Entity type') }}
										</th>
										<th scope="col">
											{{ t('openregister', 'Precision') }}
										</th>
										<th scope="col">
											{{ t('openregister', 'Recall') }}
										</th>
										<th scope="col">
											{{ t('openregister', 'Examples') }}
										</th>
									</tr>
								</thead>
								<tbody>
									<tr
										v-for="figure in row.accuracy.types"
										:key="figure.type">
										<td>{{ figure.type }}</td>
										<td>{{ figure.precision }}</td>
										<td>{{ figure.recall }}</td>
										<td>{{ figure.support }}</td>
									</tr>
								</tbody>
							</table>
						</template>
						<p
							v-else
							class="setting-description"
							:data-testid="'not-measured-' + row.name">
							{{
								t('openregister', '{detector} is not measured.', {
									detector: row.accuracy.detector,
								})
							}}
						</p>

						<div class="backend-statement">
							<label :for="'training-use-' + row.name">{{
								t('openregister', 'Training use')
							}}</label>
							<select
								:id="'training-use-' + row.name"
								:value="statementDraft(row).trainingUse"
								:disabled="!row.editable"
								@change="
									setStatementDraft(
										row,
										'trainingUse',
										$event.target.value,
									)
								">
								<option
									v-for="use in trainingUses"
									:key="use"
									:value="use">
									{{ trainingUseLabel(use) }}
								</option>
							</select>
							<label :for="'retention-' + row.name">{{
								t('openregister', 'Retention')
							}}</label>
							<input
								:id="'retention-' + row.name"
								type="text"
								:value="statementDraft(row).retention"
								:disabled="!row.editable"
								:aria-describedby="'retention-hint-' + row.name"
								@input="
									setStatementDraft(
										row,
										'retention',
										$event.target.value,
									)
								" />
							<NcButton
								v-if="row.editable"
								variant="secondary"
								:disabled="savingStatement === row.name"
								@click="saveStatement(row)">
								{{ t('openregister', 'Save statement') }}
							</NcButton>
						</div>
						<p
							:id="'retention-hint-' + row.name"
							class="setting-description">
							{{
								row.editable
									? t(
											'openregister',
											'Retention is none, unknown or an ISO 8601 duration such as P30D.',
										)
									: t(
											'openregister',
											'Stated by the product: the text is not used for training and not kept.',
										)
							}}
						</p>
						<p
							v-if="statementErrors[row.name]"
							class="backend-statement-error"
							role="alert">
							{{ statementErrors[row.name] }}
						</p>
					</div>
				</div>

				<!-- Presidio API Configuration -->
				<div
					v-if="
						fileSettings.entityRecognitionEnabled && showPresidioConfig
					"
					class="setting-item api-config">
					<div class="api-fields">
						<SettingsTextField
							id="presidio-endpoint"
							v-model="fileSettings.presidioApiEndpoint"
							:label="t('openregister', 'Presidio API endpoint')"
							:hint="
								t(
									'openregister',
									'URL of your Presidio Analyzer instance',
								)
							"
							placeholder="http://openregister-presidio-analyzer:3000"
							@update:modelValue="saveSettings">
							<template #icon>
								<InformationIcon :size="20" />
							</template>
						</SettingsTextField>

						<NcButton
							variant="secondary"
							@click="testPresidioConnection">
							<template #icon>
								<ConnectionTestIcon
									:result="presidioConnectionTested"
									:testing="testingPresidio" />
							</template>
							{{ t('openregister', 'Test connection') }}
						</NcButton>
					</div>
				</div>

				<!-- OpenAnonymiser source: built-in ExApp (AppAPI) vs external endpoint -->
				<div
					v-if="
						fileSettings.entityRecognitionEnabled
						&& showOpenAnonymiserConfig
					"
					class="setting-item api-config">
					<fieldset class="openanonymiser-source">
						<legend>
							{{ t('openregister', 'OpenAnonymiser source') }}
						</legend>

						<!-- Internal: detected ExApp via AppAPI -->
						<NcCheckboxRadioSwitch
							:modelValue="fileSettings.openAnonymiserSource"
							type="radio"
							value="internal"
							name="openanonymiser-source"
							@update:modelValue="setOpenAnonymiserSource">
							{{
								t(
									'openregister',
									'Use the built-in OpenAnonymiser (recommended)',
								)
							}}
						</NcCheckboxRadioSwitch>

						<div
							v-if="fileSettings.openAnonymiserSource === 'internal'"
							class="source-detail">
							<p class="field-hint">
								{{
									t(
										'openregister',
										'Calls the installed OpenAnonymiser ExApp directly through AppAPI, no endpoint needed.',
									)
								}}
							</p>
							<OpenAnonymiserHint
								v-if="openAnonymiserHint"
								:hint="openAnonymiserHint"
								:installLink="openAnonymiserInstallLink" />
							<NcButton
								variant="secondary"
								:disabled="testingBackendMethod === 'openanonymiser'"
								@click="testBackend('openanonymiser')">
								<template #icon>
									<ConnectionTestIcon
										:result="backendTestResults.openanonymiser"
										:testing="
											testingBackendMethod === 'openanonymiser'
										"
										testingFirst />
								</template>
								{{ t('openregister', 'Test connection') }}
							</NcButton>
						</div>

						<!-- External: operator-entered endpoint -->
						<NcCheckboxRadioSwitch
							:modelValue="fileSettings.openAnonymiserSource"
							type="radio"
							value="external"
							name="openanonymiser-source"
							@update:modelValue="setOpenAnonymiserSource">
							{{
								t(
									'openregister',
									'Use an external OpenAnonymiser endpoint',
								)
							}}
						</NcCheckboxRadioSwitch>

						<div
							v-if="fileSettings.openAnonymiserSource === 'external'"
							class="source-detail api-fields">
							<SettingsTextField
								id="openanonymiser-endpoint"
								v-model="fileSettings.openAnonymiserApiEndpoint"
								:label="
									t('openregister', 'OpenAnonymiser API endpoint')
								"
								:hint="
									t(
										'openregister',
										'URL to an external OpenAnonymiser instance (Dutch-focused PII detection)',
									)
								"
								placeholder="http://openregister-openanonymiser:8080"
								@update:modelValue="saveSettings">
								<template #icon>
									<InformationIcon :size="20" />
								</template>
							</SettingsTextField>

							<SettingsTextField
								id="openanonymiser-username"
								v-model="fileSettings.openAnonymiserUsername"
								:label="
									t('openregister', 'OpenAnonymiser user name')
								"
								:hint="
									t(
										'openregister',
										'Leave empty when the endpoint does not ask for a login.',
									)
								"
								autocomplete="off"
								@update:modelValue="saveSettings" />

							<SettingsTextField
								id="openanonymiser-password"
								v-model="openAnonymiserPassword"
								:label="t('openregister', 'OpenAnonymiser password')"
								:hint="
									t(
										'openregister',
										'Stored as a secret and never shown again. Type a new one to replace it.',
									)
								"
								type="password"
								autocomplete="new-password"
								:placeholder="
									fileSettings.openAnonymiserPasswordSet
										? t('openregister', 'A password is stored')
										: ''
								"
								@update:modelValue="
									openAnonymiserPasswordChanged = true
								"
								@blur="saveOpenAnonymiserPassword">
								<template #icon>
									<KeyIcon :size="20" />
								</template>
							</SettingsTextField>

							<NcButton
								variant="secondary"
								@click="testOpenAnonymiserConnection">
								<template #icon>
									<ConnectionTestIcon
										:result="openAnonymiserConnectionTested"
										:testing="testingOpenAnonymiser" />
								</template>
								{{ t('openregister', 'Test connection') }}
							</NcButton>
						</div>
					</fieldset>
				</div>
			</div>
		</SettingsCard>

		<!-- Anonymisation pipeline: every content-altering step and its state (REQ-ADI-006) -->
		<SettingsCard
			:title="t('openregister', 'Anonymisation pipeline')"
			icon="🛡️"
			:collapsible="true"
			:defaultCollapsed="true">
			<div class="settings-group compact">
				<AnonymisationPipelineList :refreshKey="backendState" />
			</div>
		</SettingsCard>

		<!-- Supported File Types -->
		<SettingsCard
			:title="t('openregister', 'Supported file types')"
			icon="📎"
			:collapsible="true"
			:defaultCollapsed="true">
			<!-- Compatibility info based on selected extractor -->
			<div
				v-if="fileSettings.textExtractor.id === 'llphant'"
				class="compatibility-note info-note">
				<InformationIcon :size="20" />
				<div>
					{{
						t(
							'openregister',
							'LLPhant supports most document formats, including PDF, DOCX, XLSX, TXT, MD, HTML, JSON, XML and CSV.',
						)
					}}
					<br /><strong>{{ t('openregister', 'Note:') }}</strong>
					{{
						t(
							'openregister',
							'Image files (JPG, PNG, GIF, WebP) need Dolphin AI for OCR text extraction.',
						)
					}}
				</div>
			</div>
			<div
				v-else-if="fileSettings.textExtractor.id === 'dolphin'"
				class="compatibility-note success-note">
				<CheckIcon :size="20" />
				<div>
					{{
						t(
							'openregister',
							'Dolphin AI supports all file types, with advanced parsing for tables, formulas and complex layouts.',
						)
					}}
					<strong>{{
						t(
							'openregister',
							'It includes OCR for scanned documents and images (JPG, PNG, GIF, WebP).',
						)
					}}</strong>
				</div>
			</div>

			<div class="settings-group">
				<div class="file-types-grid">
					<NcCheckboxRadioSwitch
						v-for="fileType in fileTypes"
						:key="fileType.extension"
						v-model="fileType.enabled"
						type="checkbox"
						@update:modelValue="saveSettings">
						<span class="file-type-label">
							{{ fileType.icon }} {{ fileType.label }}
							<span class="file-type-extension"
								>(.{{ fileType.extension }})</span
							>
							<span
								v-if="fileType.llphantSupport === 'none'"
								class="support-indicator dolphin-required"
								:title="
									t(
										'openregister',
										'Requires Dolphin AI for OCR text extraction',
									)
								">
								{{ t('openregister', '(Dolphin required)') }}
							</span>
							<span
								v-else-if="
									fileType.dolphinOcr
									&& fileSettings.textExtractor.id === 'dolphin'
								"
								class="support-indicator ocr"
								:title="t('openregister', 'Dolphin OCR enabled')">
								<!-- eslint-disable vue/no-bare-strings-in-template -- an acronym, the same in every language -->
								📷 OCR
								<!-- eslint-enable vue/no-bare-strings-in-template -->
							</span>
						</span>
					</NcCheckboxRadioSwitch>
				</div>
			</div>
		</SettingsCard>

		<!-- Extraction Statistics -->
		<div class="stats-section">
			<h3 class="stats-title">
				📊 {{ t('openregister', 'Extraction statistics') }}
			</h3>
			<div class="stats-grid stats-grid-8">
				<div class="stat-card">
					<div class="stat-value">
						{{ extractionStats.totalFiles || 0 }}
					</div>
					<div class="stat-label">
						{{ t('openregister', 'Total files') }}
					</div>
				</div>
				<div class="stat-card">
					<div class="stat-value">
						{{ extractionStats.untrackedFiles || 0 }}
					</div>
					<div class="stat-label">
						{{ t('openregister', 'Untracked') }}
					</div>
				</div>
				<div class="stat-card">
					<div class="stat-value">
						{{ extractionStats.pendingFiles || 0 }}
					</div>
					<div class="stat-label">{{ t('openregister', 'Pending') }}</div>
				</div>
				<div class="stat-card highlight success">
					<div class="stat-value">
						{{ extractionStats.processedFiles || 0 }}
					</div>
					<div class="stat-label">
						{{ t('openregister', 'Processed') }}
					</div>
				</div>
				<div class="stat-card highlight error">
					<div class="stat-value">
						{{ extractionStats.failedFiles || 0 }}
					</div>
					<div class="stat-label">{{ t('openregister', 'Failed') }}</div>
				</div>
				<div class="stat-card highlight">
					<div class="stat-value">
						{{ extractionStats.totalChunks || 0 }}
					</div>
					<div class="stat-label">{{ t('openregister', 'Chunks') }}</div>
				</div>
				<div class="stat-card info">
					<div class="stat-value">
						{{ extractionStats.totalObjects || 0 }}
					</div>
					<div class="stat-label">{{ t('openregister', 'Objects') }}</div>
				</div>
				<div class="stat-card info">
					<div class="stat-value">
						{{ extractionStats.totalEntities || 0 }}
					</div>
					<div class="stat-label">{{ t('openregister', 'Entities') }}</div>
				</div>
			</div>
		</div>

		<!-- Save Status -->
		<div v-if="saveMessage" class="save-message" :class="saveMessageType">
			{{ saveMessage }}
		</div>
	</SettingsSection>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import {
	NcActionButton,
	NcActions,
	NcButton,
	NcCheckboxRadioSwitch,
	NcLoadingIcon,
} from '@nextcloud/vue'
import { mapStores } from 'pinia'
import AlertCircleIcon from 'vue-material-design-icons/AlertCircle.vue'
import CheckIcon from 'vue-material-design-icons/Check.vue'
import DotsVertical from 'vue-material-design-icons/DotsVertical.vue'
import FileDocumentIcon from 'vue-material-design-icons/FileDocument.vue'
import InformationIcon from 'vue-material-design-icons/Information.vue'
import KeyIcon from 'vue-material-design-icons/Key.vue'
import MagnifyIcon from 'vue-material-design-icons/Magnify.vue'
import RefreshIcon from 'vue-material-design-icons/Refresh.vue'
import SettingsCard from '../../../components/shared/SettingsCard.vue'
import SettingsSection from '../../../components/shared/SettingsSection.vue'
import AnonymisationPipelineList from './AnonymisationPipelineList.vue'
import ConnectionTestIcon from './ConnectionTestIcon.vue'
import DocumentStoreStatus from './DocumentStoreStatus.vue'
import LabeledSelect from './LabeledSelect.vue'
import MalwareScanStatus from './MalwareScanStatus.vue'
import MaskFormSettings from './MaskFormSettings.vue'
import OpenAnonymiserHint from './OpenAnonymiserHint.vue'
import SettingsTextField from './SettingsTextField.vue'
import { freshState } from '../../../services/initialState.js'
import { useSettingsStore } from '../../../store/settings.js'
import {
	disclosureRows,
	isRetention,
	statementsPayload,
	TRAINING_USES,
} from './anonymisationDisclosure.js'
import { saveMessageMethods } from './saveMessage.js'

// The index of the extraction mode used when the stored one is unknown.
const DEFAULT_EXTRACTION_MODE_INDEX = 1

/**
 * Resolve the stored extraction mode (an id or an object) to a selectable mode.
 *
 * @param {object|null} settings The object settings from the store.
 * @param {Array} modes The selectable extraction modes.
 * @return {object|null} The mode to select, or null when none is stored.
 */
function resolveExtractionMode(settings, modes) {
	const stored = settings?.objectExtractionMode
	if (!stored) {
		return null
	}
	const modeId = typeof stored === 'string' ? stored : stored.id
	return modes.find((m) => m.id === modeId) || modes[DEFAULT_EXTRACTION_MODE_INDEX]
}

/**
 * Copy the stored file settings into the form state.
 *
 * @param {object} vm The component.
 * @param {object} settings The stored file settings.
 */
function applyFileSettings(vm, settings) {
	applySelectedOptions(vm, settings)
	applyPlainSettings(vm.fileSettings, settings)
	applyEnabledFileTypes(vm.fileTypes, settings)
	applyPatternSets(vm.fileSettings, settings)
	applyRequireReview(vm.fileSettings, settings)
}

/**
 * The password to send: only when it was typed, so a save keeps the stored one otherwise.
 *
 * @param {object} vm The component.
 * @return {object} The password field, or an empty object.
 */
function passwordField(vm) {
	return vm.openAnonymiserPasswordChanged
		? { openAnonymiserPassword: vm.openAnonymiserPassword }
		: {}
}

/**
 * The error shown under a disclosure row whose retention is not valid.
 *
 * @return {string} The translated error.
 */
function retentionError() {
	return t(
		'openregister',
		'Retention is none, unknown or an ISO 8601 duration such as P30D.',
	)
}

/**
 * The error shown under a disclosure row that could not be saved.
 *
 * @return {string} The translated error.
 */
function saveError() {
	return t('openregister', 'The statement could not be saved.')
}

/**
 * Say how a connection test went.
 *
 * @param {string} service The service name shown in the message.
 * @param {object} response The store's test response.
 * @return {{message: string, type: string}} The message and its type.
 */
function connectionOutcome(service, response) {
	return response.success
		? { message: `${service} connection successful!`, type: 'success' }
		: { message: `Connection failed: ${response.error}`, type: 'error' }
}

/**
 * Say how a backend probe went.
 *
 * @param {object|null} probe The probe result.
 * @return {{message: string, type: string}} The message and its type.
 */
function probeOutcome(probe) {
	if (probe && probe.reachable) {
		return {
			message: t('openregister', 'Connection successful'),
			type: 'success',
		}
	}
	return {
		message: t('openregister', 'Connection failed: {error}', {
			error: probe?.error || 'unknown',
		}),
		type: 'error',
	}
}

/**
 * Build the feedback for a bulk file action.
 *
 * @param {string} text The text when nothing failed.
 * @param {number} failed How many items failed.
 * @param {string} failedSuffix What follows the failed count.
 * @return {{message: string, type: string}} The message and its type.
 */
function bulkActionFeedback(text, failed, failedSuffix) {
	return {
		message: failed > 0 ? `${text}, ${failed} ${failedSuffix}` : text,
		type: failed > 0 ? 'error' : 'success',
	}
}

/**
 * File configuration settings component for managing file upload and text extraction.
 * Allows users to control when and how text extraction occurs.
 */
// The hint shown for each OpenAnonymiser probe error code.
const OPEN_ANONYMISER_HINTS = new Map([
	[
		'appapi_missing',
		() =>
			t(
				'openregister',
				'AppAPI is not installed. Install AppAPI and the OpenAnonymiser ExApp to enable Dutch-focused PII detection.',
			),
	],
	[
		'exapp_not_installed',
		() =>
			t(
				'openregister',
				'The OpenAnonymiser ExApp is not installed. Install it to enable Dutch-focused PII detection.',
			),
	],
	[
		'exapp_disabled',
		() =>
			t(
				'openregister',
				'The OpenAnonymiser ExApp is installed but disabled. Enable it to use it for entity recognition.',
			),
	],
])

// The display name of each entity recognition backend, by its id.
const BACKEND_LABELS = {
	regex: 'Regex',
	presidio: 'Presidio',
	openanonymiser: 'OpenAnonymiser',
	llm: 'LLM',
	hybrid: 'Hybrid',
}

// The jurisdiction pattern sets the server knows (JurisdictionPatternSets::SETS),
// by code, with the label each shows.
const PATTERN_SET_LABELS = {
	nl: () => t('openregister', 'Netherlands: licence plates and BSN'),
}

// The select fields of the file settings: the option list each picks from,
// the option it falls back to when the stored id is not in the list, and
// whether such an id is kept for the backend state to resolve. The recognition
// method keeps it: a never-chosen `auto` (or a method no longer offered) is
// resolved by resolveRecognitionMethod once the backend state is read, to the
// detected ExApp when there is one. Falling back to Regex here hid that.
const SELECT_SETTINGS = [
	['extractionScope', 'extractionScopes', 3, false],
	['textExtractor', 'textExtractors', 0, false],
	['extractionMode', 'extractionModes', 0, false],
	['entityRecognitionMethod', 'entityRecognitionMethods', 0, true],
]

// Bytes per MB: the ceiling is stored in bytes and shown in MB.
const MEBIBYTE = 1048576

/**
 * The text extraction ceiling in MB, from the stored `textExtraction.maxBytes`,
 * else the legacy `maxFileSizeMB`, else 100.
 *
 * @param {object} settings The stored file settings.
 * @return {number} The ceiling in MB
 * @spec openspec/specs/file-actions/spec.md
 */
function ceilingMegabytes(settings) {
	const maxBytes = Number(settings?.textExtraction?.maxBytes)
	if (maxBytes > 0) {
		return Math.round((maxBytes / MEBIBYTE) * 100) / 100
	}
	const legacy = Number(settings?.maxFileSizeMB)
	return legacy > 0 ? legacy : 100
}

/**
 * The text extraction settings to save: the ceiling in bytes.
 *
 * @param {number} megabytes The ceiling the form holds, in MB; anything but a positive number saves 100.
 * @return {object} The `textExtraction` settings
 * @spec openspec/specs/file-actions/spec.md
 */
function ceilingField(megabytes) {
	const value = Number(megabytes)
	return { maxBytes: Math.round((value > 0 ? value : 100) * MEBIBYTE) }
}

// The plain file settings and the value each takes when the stored one is empty.
const PLAIN_SETTING_DEFAULTS = [
	['chunkSize', 1000],
	['chunkOverlap', 200],
	['chunkingStrategy', 'RECURSIVE_CHARACTER'],
	['batchSize', 10],
	['dolphinApiEndpoint', ''],
	['dolphinApiKey', ''],
	['entityRecognitionEnabled', false],
	['presidioApiEndpoint', ''],
	['openAnonymiserApiEndpoint', ''],
	['openAnonymiserSource', 'internal'],
	['openAnonymiserUsername', ''],
]

/**
 * The option a stored select value (an id, or an option object) stands for.
 *
 * @param {Array<object>} options The options.
 * @param {string|object} value The stored value.
 * @return {object|undefined} The option, if the list has it.
 */
function optionFor(options, value) {
	const id = storedId(value)
	return options.find((option) => option.id === id)
}

/**
 * The id a stored select value carries: the value itself, or its `id`.
 *
 * @param {string|object} value The stored value.
 * @return {string|undefined} The id.
 */
function storedId(value) {
	return typeof value === 'string' ? value : value.id
}

/**
 * Turn the stored select values into the options the selects show.
 *
 * @param {object} vm The file configuration section.
 * @param {object} settings The stored file settings.
 * @return {void}
 */
function applySelectedOptions(vm, settings) {
	for (const [field, list, fallback, keepUnknown] of SELECT_SETTINGS) {
		const value = settings[field]
		if (!value) {
			continue
		}
		// An unlisted value shows as the fallback; where unknown ids are kept,
		// still carrying the stored id until resolved.
		const fallbackOption = vm[list][fallback]
		vm.fileSettings[field] =
			optionFor(vm[list], value)
			|| (keepUnknown
				? { ...fallbackOption, id: storedId(value) }
				: fallbackOption)
	}
}

/**
 * Copy the plain stored settings into the form, with their defaults.
 *
 * @param {object} fileSettings The form's settings.
 * @param {object} settings The stored file settings.
 * @return {void}
 */
function applyPlainSettings(fileSettings, settings) {
	fileSettings.includeInSearch =
		settings.includeInSearch !== undefined ? settings.includeInSearch : true
	for (const [field, fallback] of PLAIN_SETTING_DEFAULTS) {
		fileSettings[field] = settings[field] || fallback
	}
	fileSettings.maxFileSize = ceilingMegabytes(settings)
	fileSettings.openAnonymiserPasswordSet =
		settings.openAnonymiserPasswordSet === true
}

/**
 * Take over whether anonymised output waits for a person's check.
 *
 * @param {object} fileSettings The form's settings.
 * @param {object} settings The stored file settings.
 * @return {void}
 */
function applyRequireReview(fileSettings, settings) {
	const anonymisation = settings.anonymisation
	if (isObject(anonymisation)) {
		fileSettings.requireReview = anonymisation.requireReview === true
		const maskForms = anonymisation.maskForms
		fileSettings.maskForms =
			isObject(maskForms) && !Array.isArray(maskForms) ? maskForms : {}
	}
}

/**
 * Whether a value is a non-null object (arrays included).
 *
 * @param {unknown} value The value.
 * @return {boolean}
 */
function isObject(value) {
	return Boolean(value) && typeof value === 'object'
}

/**
 * The review setting to save: only once the stored one was loaded, so a save
 * before the load cannot switch the gate off. The mask forms go along only
 * once someone changed them; a save without them keeps the stored ones.
 *
 * @param {object} settings The form state
 * @param {boolean} sendMaskForms Whether the mask forms were changed on screen
 * @return {object} The settings
 */
function anonymisationFields(settings, sendMaskForms = false) {
	const anonymisation = {}
	if (typeof settings.requireReview === 'boolean') {
		anonymisation.requireReview = settings.requireReview
	}
	if (sendMaskForms && isObject(settings.maskForms)) {
		anonymisation.maskForms = settings.maskForms
	}
	return anonymisationPatch(anonymisation)
}

/**
 * The anonymisation part of a save: left out when there is nothing to send.
 *
 * @param {object} anonymisation The anonymisation fields to send
 * @return {object} `{ anonymisation }`, or nothing
 */
function anonymisationPatch(anonymisation) {
	return Object.keys(anonymisation).length > 0 ? { anonymisation } : {}
}

/**
 * Take over the stored jurisdiction pattern set codes.
 *
 * @param {object} fileSettings The form's settings.
 * @param {object} settings The stored file settings.
 * @return {void}
 */
function applyPatternSets(fileSettings, settings) {
	if (Array.isArray(settings.entityPatternSets)) {
		fileSettings.entityPatternSets = settings.entityPatternSets.filter(
			(code) => typeof code === 'string',
		)
	}
}

/**
 * The pattern set codes to save: only once the stored ones were loaded, so a
 * save before the load cannot replace the server's default with none.
 *
 * @param {object} settings The form state
 * @return {object} The settings
 */
function patternSetFields(settings) {
	return Array.isArray(settings.entityPatternSets)
		? { entityPatternSets: [...settings.entityPatternSets] }
		: {}
}

/**
 * Mark the file types the stored settings enable.
 *
 * @param {Array<object>} fileTypes The file types.
 * @param {object} settings The stored file settings.
 * @return {void}
 */
function applyEnabledFileTypes(fileTypes, settings) {
	if (!settings.enabledFileTypes) {
		return
	}
	fileTypes.forEach((ft) => {
		ft.enabled = settings.enabledFileTypes.includes(ft.extension)
	})
}

/**
 * The extraction settings to save.
 *
 * @param {object} settings The form state
 * @return {object} The settings
 */
function extractionFields(settings) {
	return {
		extractionScope: settings.extractionScope?.id || 'objects',
		textExtractor: settings.textExtractor?.id || 'llphant',
		extractionMode: settings.extractionMode?.id || 'background',
		includeInSearch: settings.includeInSearch,
		textExtraction: ceilingField(settings.maxFileSize),
		chunkSize: settings.chunkSize,
		chunkOverlap: settings.chunkOverlap,
		chunkingStrategy: settings.chunkingStrategy,
		batchSize: settings.batchSize,
	}
}

/**
 * The text recognition settings to save.
 *
 * @param {object} settings The form state
 * @return {object} The settings
 */
function recognitionFields(settings) {
	return {
		dolphinApiEndpoint: settings.dolphinApiEndpoint || '',
		dolphinApiKey: settings.dolphinApiKey || '',
		entityRecognitionEnabled: settings.entityRecognitionEnabled,
		entityRecognitionMethod: settings.entityRecognitionMethod?.id || 'regex',
		presidioApiEndpoint: settings.presidioApiEndpoint || '',
	}
}

/**
 * The OpenAnonymiser settings to save, without the password.
 *
 * @param {object} settings The form state
 * @return {object} The settings
 */
function openAnonymiserFields(settings) {
	return {
		openAnonymiserApiEndpoint: settings.openAnonymiserApiEndpoint || '',
		openAnonymiserSource: settings.openAnonymiserSource || 'internal',
		openAnonymiserUsername: settings.openAnonymiserUsername || '',
	}
}

const FILE_COUNTS = [
	'totalFiles',
	'untrackedFiles',
	'pendingFiles',
	'processedFiles',
	'failedFiles',
	'totalChunks',
]

/**
 * The extraction statistics to show, zero where the server gave none.
 *
 * @param {object} stats The server's statistics
 * @return {object} The statistics
 */
function extractionStatsOf(stats) {
	return {
		...Object.fromEntries(FILE_COUNTS.map((key) => [key, stats[key] || 0])),
		totalObjects: stats.totalObjects || stats.total_objects || 0,
		totalEntities: stats.totalEntities || stats.total_entities || 0,
	}
}

/**
 * The file types text can be extracted from, one row each: extension, label,
 * icon, whether it is enabled by default, LLPhant support and whether Dolphin
 * reads it with OCR.
 */
const FILE_TYPE_ROWS = [
	// Text formats (LLPhant supported)
	['txt', 'Text Files', '📝', true, 'yes', false],
	['md', 'Markdown', '📋', true, 'yes', false],
	['html', 'HTML Files', '🌐', true, 'yes', false],
	['json', 'JSON Files', '📦', true, 'yes', false],
	['xml', 'XML Files', '📰', true, 'yes', false],
	['csv', 'CSV Files', '📊', true, 'yes', false],
	// Document formats (LLPhant supported)
	['pdf', 'PDF Documents', '📄', true, 'yes', true],
	['docx', 'Word Documents', '📘', true, 'yes', false],
	['doc', 'Word (Legacy)', '📘', true, 'yes', false],
	['xlsx', 'Excel Spreadsheets', '📊', true, 'yes', false],
	['xls', 'Excel (Legacy)', '📊', true, 'yes', false],
	['pptx', 'PowerPoint', '📽️', false, 'yes', false],
	// Image formats (Dolphin required for OCR)
	['jpg', 'JPEG Images', '🖼️', false, 'none', true],
	['jpeg', 'JPEG Images', '🖼️', false, 'none', true],
	['png', 'PNG Images', '🖼️', false, 'none', true],
	['gif', 'GIF Images', '🖼️', false, 'none', true],
	['webp', 'WebP Images', '🖼️', false, 'none', true],
	// Other formats
	['odt', 'OpenDocument Text', '📄', false, 'yes', false],
	['rtf', 'Rich Text Format', '📝', false, 'yes', false],
]

/**
 * One row of FILE_TYPE_ROWS as the form edits it.
 *
 * @param {Array} row The row
 * @return {object} The file type
 */
function toFileType(row) {
	return {
		extension: row[0],
		label: row[1],
		icon: row[2],
		enabled: row[3],
		llphantSupport: row[4],
		dolphinOcr: row[5],
	}
}

/**
 * The state every instance of this component starts from.
 */
const INITIAL_STATE = {
	// Whether the mask forms were changed on screen; only then does a save send them.
	maskFormsChanged: false,
	fileSettings: {
		extractionScope: {
			id: 'objects',
			label: t('openregister', 'Files attached to objects'),
		},

		textExtractor: { id: 'llphant', label: 'LLPhant' },
		extractionMode: {
			id: 'background',
			label: t('openregister', 'Background job'),
		},
		includeInSearch: true,
		maxFileSize: 100,
		chunkSize: 1000,
		chunkOverlap: 200,
		chunkingStrategy: 'RECURSIVE_CHARACTER',
		batchSize: 10,
		dolphinApiEndpoint: '',
		dolphinApiKey: '',
		entityRecognitionEnabled: false,
		entityRecognitionMethod: { id: 'regex', label: 'Regex' },
		presidioApiEndpoint: '',
		openAnonymiserApiEndpoint: '',
		// OpenAnonymiser source: 'internal' (AppAPI ExApp) or 'external' (URL).
		openAnonymiserSource: 'internal',
		// HTTP Basic user for the external endpoint; the password is write-only.
		openAnonymiserUsername: '',
		openAnonymiserPasswordSet: false,
		// Enabled jurisdiction pattern set codes; null until loaded.
		entityPatternSets: null,
		// null until the stored setting is loaded; see anonymisationFields().
		requireReview: null,
		// The mask form per detected type; null until loaded, like requireReview.
		maskForms: null,
	},

	// A newly typed OpenAnonymiser password, sent once and then cleared.
	openAnonymiserPassword: '',
	openAnonymiserPasswordChanged: false,

	// Resolved backend state from GET /api/admin/anonymisation/backend-state.
	backendState: null,
	// Unsaved training-use and retention edits per backend (anonymisation-discloses-itself).
	statementDrafts: {},
	statementErrors: {},
	savingStatement: null,
	// Last probe error code for the openanonymiser backend (drives the install hint).
	openAnonymiserError: null,
	// Method name currently being probed via the test-connection endpoint.
	testingBackendMethod: '',
	// Persistent per-backend test outcomes: { [method]: 'success' | 'error' }.
	backendTestResults: {},
	objectSettings: {
		extractionMode: {
			id: 'background',
			label: t('openregister', 'Background job'),
		},
	},

	fileTypes: FILE_TYPE_ROWS.map(toFileType),

	textExtractors: [
		{
			id: 'llphant',
			label: 'LLPhant',
			icon: '🐘',
			description:
				'Local PHP library - Best for: TXT, MD, HTML, JSON, XML, CSV, simple PDFs',
		},
		{
			id: 'dolphin',
			label: 'Dolphin',
			icon: '🐬',
			description:
				'ByteDance AI - Best for: Complex PDFs, tables, formulas, DOCX, XLSX, PPT',
		},
	],

	extractionScopes: [
		{
			id: 'none',
			label: t('openregister', 'None (disabled)'),
			description: t('openregister', 'Do not extract text automatically'),
		},
		{
			id: 'all',
			label: t('openregister', 'All files'),
			description: t(
				'openregister',
				'Extract text from every file uploaded to Nextcloud',
			),
		},
		{
			id: 'folders',
			label: t('openregister', 'Files in specific folders'),
			description: t(
				'openregister',
				'Extract text only from files in chosen folders',
			),
		},
		{
			id: 'objects',
			label: t('openregister', 'Files attached to objects'),
			description: t(
				'openregister',
				'Extract text only from files attached to objects (recommended)',
			),
		},
	],

	extractionModes: [
		{
			id: 'immediate',
			label: t('openregister', 'Immediate'),
			description: t('openregister', 'Extract while the file is uploaded'),
		},
		{
			id: 'background',
			label: t('openregister', 'Background job'),
			description: t(
				'openregister',
				'Extract shortly after upload, in a background job',
			),
		},
		{
			id: 'cron',
			label: t('openregister', 'Cron job'),
			description: t('openregister', 'Extract in batches on a schedule'),
		},
		{
			id: 'manual',
			label: t('openregister', 'Manual only'),
			description: t(
				'openregister',
				'Extract only when started from the Actions menu',
			),
		},
	],

	extractionStats: {
		totalFiles: 0,
		untrackedFiles: 0,
		pendingFiles: 0,
		processedFiles: 0,
		failedFiles: 0,
		totalChunks: 0,
		totalObjects: 0,
		totalEntities: 0,
	},

	discoveringFiles: false,
	extractingFiles: false,
	retryingFiles: false,
	saveMessage: '',
	saveMessageType: 'success',
	dolphinConnectionTested: null, // null, 'success', 'error'
	presidioConnectionTested: null,
	openAnonymiserConnectionTested: null,
	testingPresidio: false,
	testingOpenAnonymiser: false,
	entityRecognitionMethods: [
		{
			id: 'regex',
			label: 'Regex',
			icon: '🔤',
			description: t(
				'openregister',
				'Local pattern matching. Fast and private, finds email addresses, phone numbers and IBANs',
			),
		},
		{
			id: 'presidio',
			label: 'Presidio',
			icon: '🛡️',
			description: t(
				'openregister',
				'Microsoft Presidio. Accurate for names, organisations and places in English text',
			),
		},
		{
			id: 'openanonymiser',
			label: 'OpenAnonymiser',
			icon: '🇳🇱',
			description: t(
				'openregister',
				'Built for Dutch text. Best for Dutch names, BSN and addresses',
			),
		},
		{
			id: 'hybrid',
			label: t('openregister', 'Hybrid'),
			icon: '⚡',
			description: t(
				'openregister',
				'Combines regex with external services for the widest coverage',
			),
		},
	],
}

export default {
	name: 'FileConfiguration',

	components: {
		MaskFormSettings,
		SettingsSection,
		SettingsCard,
		NcLoadingIcon,
		NcCheckboxRadioSwitch,
		NcButton,
		NcActions,
		NcActionButton,
		FileDocumentIcon,
		RefreshIcon,
		MagnifyIcon,
		InformationIcon,
		KeyIcon,
		CheckIcon,
		AlertCircleIcon,
		AnonymisationPipelineList,
		ConnectionTestIcon,
		DocumentStoreStatus,
		MalwareScanStatus,
		DotsVertical,
		LabeledSelect,
		OpenAnonymiserHint,
		SettingsTextField,
	},

	data() {
		return freshState(INITIAL_STATE)
	},

	computed: {
		...mapStores(useSettingsStore),

		/**
		 * The jurisdiction pattern sets an admin can switch on.
		 *
		 * @return {Array<object>} One option per known set code
		 * @spec openspec/specs/pii-entity-detection/spec.md
		 */
		entityPatternSetOptions() {
			return Object.entries(PATTERN_SET_LABELS).map(([id, label]) => ({
				id,
				label: label(),
			}))
		},

		/**
		 * The options of the enabled pattern set codes; a code this page has no
		 * label for still shows, under its code.
		 *
		 * @return {Array<object>} The selected options
		 * @spec openspec/specs/pii-entity-detection/spec.md
		 */
		selectedPatternSets() {
			return (this.fileSettings.entityPatternSets || []).map(
				(code) =>
					this.entityPatternSetOptions.find(
						(option) => option.id === code,
					) || { id: code, label: code },
			)
		},

		/**
		 * Check if any file operation is currently running
		 *
		 * @spec exclude UI plumbing — derived busy-state for disabling buttons.
		 */
		isProcessing() {
			return (
				this.discoveringFiles || this.extractingFiles || this.retryingFiles
			)
		},

		/**
		 * Show Presidio config when presidio or hybrid is selected
		 *
		 * @spec exclude UI plumbing — conditional-render predicate for a settings block.
		 */
		showPresidioConfig() {
			const methodId = this.fileSettings.entityRecognitionMethod?.id || 'regex'
			return methodId === 'presidio' || methodId === 'hybrid'
		},

		/**
		 * Show OpenAnonymiser config when openanonymiser is selected
		 *
		 * @spec exclude UI plumbing — conditional-render predicate for a settings block.
		 */
		showOpenAnonymiserConfig() {
			const methodId = this.fileSettings.entityRecognitionMethod?.id || 'regex'
			return methodId === 'openanonymiser'
		},

		/**
		 * What the page says per backend: its measured accuracy for the current
		 * detector version, and its training use and retention.
		 *
		 * @return {Array<object>}
		 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-precision-and-recall-are-measured-over-a-named-corpus-and-published-with-the-detector-version-req-adi-002
		 */
		disclosureRows() {
			return disclosureRows(this.backendState, BACKEND_LABELS)
		},

		/**
		 * The training-use values a statement can hold.
		 *
		 * @return {Array<string>}
		 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-training-use-and-retention-are-stated-per-backend-req-adi-003
		 */
		trainingUses() {
			return TRAINING_USES
		},

		/**
		 * Per-backend status rows derived from the resolved backend state.
		 *
		 * The openanonymiser backend is flagged "recommended" when it is available,
		 * reflecting ADR-017's auto-select preference even when another method is active.
		 *
		 * @spec exclude UI plumbing — derives display rows from backendState.
		 * @return {Array<object>} Backend status rows.
		 */
		backendStatusItems() {
			if (!this.backendState || !this.backendState.backends) {
				return []
			}
			const labels = BACKEND_LABELS
			return Object.values(this.backendState.backends).map((backend) => ({
				name: backend.name,
				label: labels[backend.name] || backend.name,
				available: backend.available,
				configured: backend.configured,
				latencyMs: backend.latencyMs,
				recommended: backend.name === 'openanonymiser' && backend.available,
			}))
		},

		/**
		 * Hint shown when the OpenAnonymiser ExApp is not usable.
		 *
		 * @spec exclude UI plumbing — maps the probe error code to a message.
		 * @return {string|null} The hint text, or null when no hint applies.
		 */
		openAnonymiserHint() {
			const hint = OPEN_ANONYMISER_HINTS.get(this.openAnonymiserError)
			return hint ? hint() : null
		},

		/**
		 * Deep link to the OpenAnonymiser ExApp in the App Store discover view.
		 *
		 * @spec exclude UI plumbing — static deep link.
		 * @return {string} The settings deep link.
		 */
		openAnonymiserInstallLink() {
			return generateUrl('/settings/apps/discover/openanonymiser_light')
		},

		/**
		 * Map a backend method id to its human-readable label.
		 *
		 * @spec exclude UI plumbing — label lookup.
		 * @return {object} Map of method id to label.
		 */
		methodLabels() {
			return { auto: 'Auto', ...BACKEND_LABELS }
		},

		/**
		 * Human-readable label of the resolved active method.
		 *
		 * @spec exclude UI plumbing — derived display label.
		 * @return {string} The active method label.
		 */
		activeMethodLabel() {
			const active = this.backendState?.activeMethod
			return this.methodLabels[active] || active || '—'
		},

		/**
		 * Human-readable label of the effective method.
		 *
		 * @spec exclude UI plumbing — derived display label.
		 * @return {string} The effective method label.
		 */
		effectiveMethodLabel() {
			const effective = this.backendState?.effectiveMethod
			return this.methodLabels[effective] || effective || '—'
		},

		/**
		 * Whether the effective method differs from the active method (i.e. a fallback occurred).
		 *
		 * @spec exclude UI plumbing — derived predicate.
		 * @return {boolean} True when the effective method falls back.
		 */
		effectiveDiffersFromActive() {
			return (
				Boolean(this.backendState)
				&& this.backendState.activeMethod
					!== this.backendState.effectiveMethod
			)
		},
	},

	/**
	 * Load the section: settings, extraction stats and the backend state are
	 * read side by side (they were four requests in a row); the state is
	 * applied after the settings, because it resolves the recognition method
	 * the settings set.
	 *
	 * @spec openspec/specs/platform-administration-modals/spec.md
	 * @return {Promise<void>}
	 */
	async mounted() {
		const backendState = Promise.resolve()
			.then(() => this.settingsStore.getAnonymisationBackendState())
			.catch((error) => {
				// eslint-disable-next-line no-console
				console.error('Failed to load anonymisation backend state:', error)
				return null
			})
		await Promise.all([this.loadSettings(), this.loadExtractionStats()])
		await this.loadBackendState(backendState)
	},

	methods: {
		/**
		 * A training-use value in words.
		 *
		 * @param {string} use excluded, permitted or unknown
		 * @return {string}
		 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-training-use-and-retention-are-stated-per-backend-req-adi-003
		 */
		trainingUseLabel(use) {
			const labels = {
				excluded: t('openregister', 'Not used for training'),
				permitted: t('openregister', 'May be used for training'),
				unknown: t('openregister', 'Unknown'),
			}
			return labels[use] || use
		},

		/**
		 * A backend's statement as being edited: the unsaved draft, else the stated one.
		 *
		 * @param {object} row A disclosure row.
		 * @return {{trainingUse: string, retention: string}}
		 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-training-use-and-retention-are-stated-per-backend-req-adi-003
		 */
		statementDraft(row) {
			return this.statementDrafts[row.name] || row.statement
		},

		/**
		 * Change one field of a backend's draft statement.
		 *
		 * @param {object} row A disclosure row.
		 * @param {string} field trainingUse or retention
		 * @param {string} value The new value.
		 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-training-use-and-retention-are-stated-per-backend-req-adi-003
		 */
		setStatementDraft(row, field, value) {
			this.statementDrafts = {
				...this.statementDrafts,
				[row.name]: { ...this.statementDraft(row), [field]: value },
			}
		},

		/**
		 * Save a backend's training use and retention with the other stated ones;
		 * a retention the server would not keep is refused here, before anything is sent.
		 *
		 * @param {object} row A disclosure row.
		 * @return {Promise<void>}
		 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-training-use-and-retention-are-stated-per-backend-req-adi-003
		 */
		async saveStatement(row) {
			const draft = this.statementDraft(row)
			if (!this.retentionIsValid(row, draft)) {
				return
			}
			this.savingStatement = row.name
			try {
				await this.persistStatement(row, draft)
			} catch {
				this.setStatementError(row.name, saveError())
			} finally {
				this.savingStatement = null
			}
		},

		/**
		 * Check a statement's retention and show or clear the error under its row.
		 *
		 * @param {object} row A disclosure row.
		 * @param {object} draft The statement being saved.
		 * @spec exclude UI plumbing — per-row validation message.
		 * @return {boolean} Whether the retention is valid.
		 */
		retentionIsValid(row, draft) {
			const valid = isRetention(draft.retention)
			this.setStatementError(row.name, valid ? '' : retentionError())
			return valid
		},

		/**
		 * Set (or clear with an empty string) the error shown under one disclosure row.
		 *
		 * @param {string} name The backend name of the row.
		 * @param {string} message The error, or an empty string.
		 * @spec exclude UI plumbing — per-row error state.
		 */
		setStatementError(name, message) {
			this.statementErrors = { ...this.statementErrors, [name]: message }
		},

		/**
		 * Save one disclosure statement, drop its draft and reload the backend state.
		 *
		 * @param {object} row A disclosure row.
		 * @param {object} draft The statement to save.
		 * @spec exclude UI plumbing — store-delegated save of a disclosure statement.
		 * @return {Promise<void>}
		 */
		async persistStatement(row, draft) {
			await this.settingsStore.saveFileSettings({
				...this.fileSettingsPayload(),
				anonymisation: {
					statements: statementsPayload(this.backendState, {
						name: row.name,
						statement: draft,
					}),
				},
			})
			const { [row.name]: saved, ...rest } = this.statementDrafts
			this.statementDrafts = rest
			await this.loadBackendState()
		},

		/**
		 * Store the chosen jurisdiction pattern sets and save.
		 *
		 * @param {Array<object>|null} options The selected options
		 * @return {Promise<void>}
		 * @spec openspec/specs/pii-entity-detection/spec.md
		 */
		async savePatternSets(options) {
			this.fileSettings.entityPatternSets = (options || []).map(
				(option) => option.id,
			)
			await this.saveSettings()
		},

		...saveMessageMethods,

		/**
		 * Load file configuration settings
		 *
		 * @spec exclude UI plumbing — admin-settings load hydrating local form state.
		 */
		async loadSettings() {
			try {
				// The object settings are their own read: send it beside this one.
				const objectSettings = this.loadObjectSettings()
				const settings = await this.settingsStore.getFileSettings()
				if (settings) {
					applyFileSettings(this, settings)
				}
				await objectSettings
			} catch (error) {
				console.error('Failed to load file settings:', error)
			}
		},

		/**
		 * Switch the review gate and save it.
		 *
		 * The switch shows `requireReview === true` and stays disabled while the
		 * stored value is still null (not loaded): a switch needs a boolean, and
		 * the null keeps a save before the load from turning the gate off.
		 *
		 * @spec exclude UI plumbing — the review gate switch handler.
		 * @param {boolean} value The new state.
		 * @return {Promise<void>}
		 */
		async setRequireReview(value) {
			this.fileSettings.requireReview = value === true
			await this.saveSettings()
		},

		/**
		 * Store the mask form per detected type (REQ-PIS-010).
		 *
		 * @spec openspec/changes/archive/2026-12-07-anonymisation-placeholder-id-scope/tasks.md#task-9.5
		 * @param {object} maskForms The `anonymisation.maskForms` map to save.
		 * @return {Promise<void>}
		 */
		async setMaskForms(maskForms) {
			this.fileSettings.maskForms = maskForms
			this.maskFormsChanged = true
			await this.saveSettings()
		},

		/**
		 * Load object text extraction settings
		 *
		 * @spec exclude UI plumbing — admin-settings load hydrating local form state.
		 */
		async loadObjectSettings() {
			try {
				const settings = await this.settingsStore.getObjectSettings()
				const mode = resolveExtractionMode(settings, this.extractionModes)
				if (mode) {
					this.objectSettings.extractionMode = mode
				}
			} catch (error) {
				console.error('Failed to load object settings:', error)
			}
		},

		/**
		 * Load the resolved anonymisation backend state and capture any ExApp hint.
		 *
		 * @spec exclude UI plumbing — admin-settings load hydrating backend status.
		 * @param {Promise<object|null>|null} pending A read already sent (on mount), else one is sent now.
		 * @return {Promise<void>}
		 */
		async loadBackendState(pending = null) {
			try {
				const state = await (pending
					?? this.settingsStore.getAnonymisationBackendState())
				this.backendState = state
				this.openAnonymiserError = null
				if (state) {
					this.resolveRecognitionMethod(state)
					await this.probeUnavailableOpenAnonymiser(state)
				}
			} catch (error) {
				console.error('Failed to load anonymisation backend state:', error)
			}
		},

		/**
		 * Resolve the invisible 'auto' (not-yet-configured) marker, or a method
		 * that is no longer offered, to the backend's active method so the
		 * dropdown shows a real choice; persisted on save.
		 *
		 * @param {object} state The resolved backend state
		 * @spec exclude UI plumbing — picks the recognition method shown in the dropdown.
		 */
		resolveRecognitionMethod(state) {
			const currentId = this.fileSettings.entityRecognitionMethod?.id
			const methods = this.entityRecognitionMethods
			if (currentId !== 'auto' && methods.some((m) => m.id === currentId)) {
				return
			}
			const resolved = state.activeMethod || 'regex'
			this.fileSettings.entityRecognitionMethod =
				methods.find((m) => m.id === resolved) || methods[0]
		},

		/**
		 * When the ExApp is not available, probe once to capture the precise reason
		 * (appapi_missing / exapp_not_installed / exapp_disabled) for the install hint.
		 *
		 * @param {object} state The resolved backend state
		 * @spec exclude UI plumbing — store-delegated probe for the install hint.
		 * @return {Promise<void>}
		 */
		async probeUnavailableOpenAnonymiser(state) {
			if (state.backends?.openanonymiser?.available !== false) {
				return
			}
			const probe =
				await this.settingsStore.testAnonymisationBackend('openanonymiser')
			this.openAnonymiserError = probe?.error || null
		},

		/**
		 * Probe a single backend via the test-connection endpoint and refresh state.
		 *
		 * @param {string} method - The backend method to probe.
		 * @spec exclude UI plumbing — thin store-delegated probe + message.
		 * @return {Promise<void>}
		 */
		async testBackend(method) {
			try {
				this.testingBackendMethod = method
				this.reportProbe(method, await this.probeBackend(method))
				await this.refreshBackendState()
			} catch (error) {
				this.failBackendProbe(method, error)
			} finally {
				this.testingBackendMethod = ''
			}
		},

		/**
		 * Record and announce a backend probe that threw.
		 *
		 * @param {string} method The probed backend method.
		 * @param {Error} error What the probe threw.
		 * @spec exclude UI plumbing — failed probe message.
		 */
		failBackendProbe(method, error) {
			console.error('Failed to probe backend:', error)
			this.recordBackendTest(method, 'error')
			this.showSaveMessage(
				t('openregister', 'Connection test failed'),
				'error',
			)
		},

		/**
		 * Probe a backend and keep the OpenAnonymiser error for its install hint.
		 *
		 * @param {string} method The backend method to probe.
		 * @spec exclude UI plumbing — thin store-delegated probe.
		 * @return {Promise<object|null>} The probe result.
		 */
		async probeBackend(method) {
			const probe = await this.settingsStore.testAnonymisationBackend(method)
			if (method === 'openanonymiser') {
				this.openAnonymiserError = probe?.error || null
			}
			return probe
		},

		/**
		 * Refresh the resolved backend state so availability indicators reflect a probe.
		 *
		 * @spec exclude UI plumbing — store-delegated state refresh.
		 * @return {Promise<void>}
		 */
		async refreshBackendState() {
			const state = await this.settingsStore.getAnonymisationBackendState()
			if (state) {
				this.backendState = state
			}
		},

		/**
		 * Record and announce the outcome of a backend probe.
		 *
		 * @param {string} method The probed backend method
		 * @param {object|null} probe The probe result
		 * @spec exclude UI plumbing — formats a probe outcome message.
		 */
		reportProbe(method, probe) {
			const { message, type } = probeOutcome(probe)
			this.recordBackendTest(method, type)
			this.showSaveMessage(message, type)
		},

		/**
		 * Persist a per-backend result so the row/button keep showing the outcome.
		 *
		 * @param {string} method The backend method
		 * @param {string} outcome 'success' or 'error'
		 * @spec exclude UI plumbing — per-backend test outcome state.
		 */
		recordBackendTest(method, outcome) {
			this.backendTestResults = {
				...this.backendTestResults,
				[method]: outcome,
			}
		},

		/**
		 * Set the OpenAnonymiser source (internal ExApp vs external endpoint) and persist.
		 *
		 * @param {string} source - 'internal' or 'external'.
		 * @spec exclude UI plumbing — radio handler delegating to save.
		 * @return {Promise<void>}
		 */
		async setOpenAnonymiserSource(source) {
			this.fileSettings.openAnonymiserSource = source
			await this.saveSettings()
		},

		/**
		 * Human-readable availability label for a backend status row.
		 *
		 * @param {object} backend - A backend status row.
		 * @spec exclude UI plumbing — formats an availability label.
		 * @return {string} The label.
		 */
		backendStateLabel(backend) {
			if (backend.available) {
				return t('openregister', 'Available')
			}
			if (backend.configured) {
				return t('openregister', 'Unavailable')
			}
			return t('openregister', 'Not configured')
		},

		/**
		 * Save file configuration settings
		 *
		 * @spec exclude UI plumbing — admin-settings save delegating to the store.
		 */
		async saveSettings() {
			try {
				const saved = await this.settingsStore.saveFileSettings(
					this.fileSettingsPayload(),
				)
				this.applySavedSettings(saved)
				// Refresh resolved backend state so the active/recommended indicators stay in sync.
				await this.loadBackendState()
			} catch (error) {
				console.error('Failed to save file settings:', error)
				this.showSaveMessage('Failed to save settings', 'error')
			}
		},

		/**
		 * The file settings to save. The password is only sent when it was typed:
		 * a save without the key keeps the stored one, an empty string clears it.
		 *
		 * @return {object} The settings
		 * @spec exclude UI plumbing — builds the file settings payload.
		 */
		fileSettingsPayload() {
			return {
				...passwordField(this),
				...extractionFields(this.fileSettings),
				...recognitionFields(this.fileSettings),
				...openAnonymiserFields(this.fileSettings),
				...patternSetFields(this.fileSettings),
				...anonymisationFields(this.fileSettings, this.maskFormsChanged),
				enabledFileTypes: this.fileTypes
					.filter((ft) => ft.enabled)
					.map((ft) => ft.extension),
			}
		},

		/**
		 * Clear a sent password and take over whether the server now holds one.
		 *
		 * @param {object|null} saved The saved settings
		 * @spec exclude UI plumbing — write-only credential field state after a save.
		 */
		applySavedSettings(saved) {
			if (this.openAnonymiserPasswordChanged) {
				this.openAnonymiserPassword = ''
				this.openAnonymiserPasswordChanged = false
			}
			if (saved && typeof saved.openAnonymiserPasswordSet === 'boolean') {
				this.fileSettings.openAnonymiserPasswordSet =
					saved.openAnonymiserPasswordSet
			}
		},

		/**
		 * Save a newly typed OpenAnonymiser password when the field loses focus.
		 *
		 * @spec exclude UI plumbing: write-only credential field delegating to saveSettings.
		 */
		async saveOpenAnonymiserPassword() {
			if (!this.openAnonymiserPasswordChanged) {
				return
			}
			await this.saveSettings()
		},

		/**
		 * Save object text extraction settings
		 *
		 * @spec exclude UI plumbing — admin-settings save delegating to the store.
		 */
		async saveObjectSettings() {
			try {
				await this.settingsStore.saveObjectSettings({
					objectExtractionMode:
						this.objectSettings.extractionMode?.id || 'background',
				})

				// Settings saved silently - no success message
			} catch (error) {
				console.error('Failed to save object settings:', error)
				this.showSaveMessage('Failed to save object settings', 'error')
			}
		},

		/**
		 * Test Dolphin API connection
		 *
		 * @spec exclude UI plumbing — thin store-delegated connection test + message.
		 */
		async testDolphinConnection() {
			this.dolphinConnectionTested = null
			const { dolphinApiEndpoint, dolphinApiKey } = this.fileSettings
			// Test connection via backend
			this.dolphinConnectionTested =
				dolphinApiEndpoint && dolphinApiKey
					? await this.runConnectionTest('Dolphin', () =>
							this.settingsStore.testDolphinConnection({
								apiEndpoint: dolphinApiEndpoint,
								apiKey: dolphinApiKey,
							}),
						)
					: this.missingConnectionInput(
							'Please provide both API endpoint and API key',
						)
		},

		/**
		 * Test Presidio API connection
		 *
		 * @spec exclude UI plumbing — thin store-delegated connection test + message.
		 */
		async testPresidioConnection() {
			this.presidioConnectionTested = null
			this.testingPresidio = true
			const apiEndpoint = this.fileSettings.presidioApiEndpoint
			this.presidioConnectionTested = apiEndpoint
				? await this.runConnectionTest('Presidio', () =>
						this.settingsStore.testPresidioConnection({ apiEndpoint }),
					)
				: this.missingConnectionInput(
						'Please provide the Presidio API endpoint',
					)
			this.testingPresidio = false
		},

		/**
		 * Test OpenAnonymiser API connection
		 *
		 * @spec exclude UI plumbing — thin store-delegated connection test + message.
		 */
		async testOpenAnonymiserConnection() {
			this.openAnonymiserConnectionTested = null
			this.testingOpenAnonymiser = true
			const apiEndpoint = this.fileSettings.openAnonymiserApiEndpoint
			this.openAnonymiserConnectionTested = apiEndpoint
				? await this.runConnectionTest('OpenAnonymiser', () =>
						this.settingsStore.testOpenAnonymiserConnection({
							apiEndpoint,
						}),
					)
				: this.missingConnectionInput(
						'Please provide the OpenAnonymiser API endpoint',
					)
			this.testingOpenAnonymiser = false
		},

		/**
		 * Say a connection test lacks input.
		 *
		 * @spec exclude UI plumbing — connection test message.
		 * @param {string} message What is missing
		 * @return {string} The test state: 'error'
		 */
		missingConnectionInput(message) {
			this.showSaveMessage(message, 'error')
			return 'error'
		},

		/**
		 * Run one service's connection test and say how it went.
		 *
		 * @spec exclude UI plumbing — connection test message.
		 * @param {string} service The service name shown in the messages
		 * @param {() => Promise<object>} request The store call that tests it
		 * @return {Promise<string>} The test state: 'success' or 'error'
		 */
		async runConnectionTest(service, request) {
			try {
				const { message, type } = connectionOutcome(service, await request())
				this.showSaveMessage(message, type)
				return type
			} catch (error) {
				console.error(`Failed to test ${service} connection:`, error)
				this.showSaveMessage('Connection test failed', 'error')
				return 'error'
			}
		},

		/**
		 * Load extraction statistics
		 *
		 * @spec exclude UI plumbing — admin-settings stats load hydrating local display state.
		 */
		async loadExtractionStats() {
			try {
				const stats = await this.settingsStore.getExtractionStats()
				if (stats) {
					this.extractionStats = extractionStatsOf(stats)
				}
			} catch (error) {
				console.error('Failed to load extraction stats:', error)
			}
		},

		/**
		 * Run a bulk file action: toggle its busy flag, say what happened and refresh the stats.
		 *
		 * @param {string} busyFlag The data flag that marks the action as running.
		 * @param {() => Promise<object>} request The store call that runs the action.
		 * @param {(data: object) => {message: string, type: string}} describe Builds the feedback from the result data.
		 * @param {{log: string, message: string}} failure The log label and the message when the call throws.
		 * @spec exclude UI plumbing — store-delegated action trigger + feedback message.
		 * @return {Promise<void>}
		 */
		async runBulkAction(busyFlag, request, describe, failure) {
			this[busyFlag] = true
			try {
				const result = await request()
				const { message, type } = describe(result?.data || {})
				this.showSaveMessage(message, type)
				await this.loadExtractionStats()
			} catch (error) {
				console.error(`Failed to ${failure.log}:`, error)
				this.showSaveMessage(failure.message, 'error')
			} finally {
				this[busyFlag] = false
			}
		},

		/**
		 * Discover files in Nextcloud that aren't tracked yet
		 *
		 * @spec exclude UI plumbing — store-delegated action trigger + feedback message.
		 */
		async discoverFiles() {
			await this.runBulkAction(
				'discoveringFiles',
				() => this.settingsStore.discoverFiles(),
				(data) =>
					bulkActionFeedback(
						`Discovered ${data.discovered || 0} new files`,
						data.failed || 0,
						'failed to stage',
					),
				{ log: 'discover files', message: 'Failed to discover files' },
			)
		},

		/**
		 * Extract pending files (files already staged with status='pending')
		 *
		 * @spec exclude UI plumbing — store-delegated action trigger + feedback message.
		 */
		async extractAllPendingFiles() {
			await this.runBulkAction(
				'extractingFiles',
				() => this.settingsStore.triggerFileExtraction('pending'),
				(data) =>
					bulkActionFeedback(
						`Processed ${data.processed || 0} pending files`,
						data.failed || 0,
						'failed',
					),
				{ log: 'process files', message: 'Failed to extract files' },
			)
		},

		/**
		 * Retry failed file extractions
		 *
		 * @spec exclude UI plumbing — store-delegated action trigger + feedback message.
		 */
		async reprocessFailedFiles() {
			await this.runBulkAction(
				'retryingFiles',
				() => this.settingsStore.triggerFileExtraction('failed'),
				(data) =>
					bulkActionFeedback(
						`Retried ${data.retried || 0} failed extractions`,
						data.failed || 0,
						'failed again',
					),
				{ log: 'reprocess files', message: 'Failed to retry extractions' },
			)
		},

		/**
		 * Format number with thousands separator
		 *
		 * @spec exclude UI plumbing — pure display formatter, no observable contract.
		 * @param {number} num - The number to format
		 */
		formatNumber(num) {
			return new Intl.NumberFormat().format(num || 0)
		},
	},
}
</script>

<style scoped lang="scss">
@use '../../../styles/common.scss' as *;
@use '../../../styles/views.scss' as *;

/* SettingsSection handles all action button positioning and spacing */

/* Fix for action menu icon wrapper to prevent layout shifts when showing loading icons */
.action-icon-wrapper {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	width: 20px;
	height: 20px;
}

@include section-description-full-rules-2;

.main-description.info-note strong {
	color: var(--color-primary-element);
}

/* Compact Layout */
.settings-group.compact {
	gap: 12px;
}

.settings-group.compact .setting-item {
	gap: 6px;
}

.settings-group.compact .setting-description {
	font-size: 12px;
	margin-top: 4px;
}

.processing-limits-section {
	margin-top: 24px;
	padding-top: 24px;
	border-top: 1px solid var(--color-border);
}

.processing-limits-section h5 {
	color: var(--color-text-light);
	margin: 0 0 16px 0;
	font-size: 15px;
	font-weight: 500;
}

.processing-limits-section .settings-group {
	display: grid;
	grid-template-columns: repeat(3, 1fr);
	gap: 16px;
}

@media (max-width: 768px) {
	.processing-limits-section .settings-group {
		grid-template-columns: 1fr;
	}
}

.settings-group {
	display: flex;
	flex-direction: column;
	gap: 16px;
}

.setting-item {
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.setting-item label {
	color: var(--color-text-maxcontrast);
	font-weight: 500;
	font-size: 14px;
}

.setting-item input[type='number'],
.setting-item select {
	max-width: 200px;
	padding: 8px 12px;
	border: 1px solid var(--color-border-dark);
	border-radius: var(--border-radius);
	background: var(--color-main-background);
	color: var(--color-text-light);
}

.setting-item select {
	min-width: 200px;
	cursor: pointer;
}

.setting-description {
	color: var(--color-text-maxcontrast);
	font-size: 13px;
	margin: 0;
	line-height: 1.4;
}

.file-types-grid {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
	gap: 12px;
}

.file-type-label {
	display: flex;
	align-items: center;
	gap: 8px;
}

.file-type-extension {
	color: var(--color-text-maxcontrast);
	font-size: 12px;
}

.support-indicator {
	margin-left: 8px;
	font-size: 11px;
	cursor: help;
}

.support-indicator.dolphin-required {
	color: var(--color-text-maxcontrast);
	font-style: italic;
}

.support-indicator.ocr {
	color: var(--color-primary);
	font-weight: 600;
	background: var(--color-primary-element-light);
	padding: 2px 6px;
	border-radius: 3px;
}

.compatibility-note {
	position: relative;
	display: flex;
	gap: 12px;
	padding: 12px 16px;
	border-radius: var(--border-radius);
	margin-bottom: 16px;
	font-size: 13px;
	line-height: 1.5;
}

.compatibility-note.info-note {
	background: var(--color-primary-element-light);
}

/* The edge stops where the corner curve starts: a straight bar, never one that bends into the radius. */
.compatibility-note.info-note::before {
	content: '';
	position: absolute;
	inset-inline-start: 0;
	inset-block: var(--border-radius);
	border-inline-start: 3px solid var(--color-primary-element);
	pointer-events: none;
}

.compatibility-note.success-note {
	background: rgba(70, 180, 130, 0.1);
}

/* The edge stops where the corner curve starts: a straight bar, never one that bends into the radius. */
.compatibility-note.success-note::before {
	content: '';
	position: absolute;
	inset-inline-start: 0;
	inset-block: var(--border-radius);
	border-inline-start: 3px solid var(--color-success);
	pointer-events: none;
}

.compatibility-note ul {
	margin: 8px 0 0 0;
	padding-left: 20px;
}

.compatibility-note li {
	margin: 4px 0;
}

.api-config {
	background: var(--color-background-dark);
	border: 1px solid var(--color-border-dark);
	border-radius: var(--border-radius);
	padding: 16px;
	margin-top: 8px;
}

.api-fields {
	display: flex;
	flex-direction: column;
	gap: 16px;
}

.field-hint {
	font-size: 12px;
	color: var(--color-text-maxcontrast);
	margin: 0;
}

@include save-message-rules;

@include loading-icon;

@media (max-width: 768px) {
	.file-types-grid {
		grid-template-columns: 1fr;
	}

	.stats-grid {
		grid-template-columns: repeat(2, 1fr);
	}
}

/* Statistics Section */
.stats-section {
	margin-bottom: 20px;
}

.stats-title {
	margin: 0 0 16px 0;
	color: var(--color-main-text);
	font-size: 16px;
	font-weight: 600;
}

/* Vectorization Statistics */
.stats-grid {
	display: grid;
	grid-template-columns: repeat(4, 1fr);
	gap: 16px;
}

.stats-grid-5 {
	grid-template-columns: repeat(5, 1fr);
}

.stats-grid-6 {
	grid-template-columns: repeat(6, 1fr);
}

.stats-grid-8 {
	grid-template-columns: repeat(8, 1fr);
}

.stat-card {
	background: var(--color-background-hover);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	padding: 20px;
	text-align: center;
	transition: all 0.2s ease;
}

.stat-card:hover {
	border-color: var(--color-primary-element);
	transform: translateY(-2px);
	box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
}

.stat-card.highlight {
	background: var(--color-primary-light);
	border: 2px solid var(--color-primary-element);
	box-shadow: 0 2px 8px rgba(0, 123, 255, 0.15);
}

.stat-card.success {
	background: var(--color-success-light);
	border-color: var(--color-success);
}

.stat-card.error {
	background: var(--color-error-light);
	border-color: var(--color-error);
}

.stat-card.info {
	background: var(--color-primary-element-light);
	border-color: var(--color-primary-element);
}

/* Highlight with success keeps green background but adds prominent border */
.stat-card.highlight.success {
	background: var(--color-success-light);
	border: 2px solid var(--color-primary-element);
	box-shadow: 0 2px 8px rgba(0, 123, 255, 0.15);
}

/* Highlight with error keeps red background but adds prominent border */
.stat-card.highlight.error {
	background: var(--color-error-light);
	border: 2px solid var(--color-primary-element);
	box-shadow: 0 2px 8px rgba(0, 123, 255, 0.15);
}

.stat-value {
	font-size: 32px;
	font-weight: bold;
	color: var(--color-primary-element);
	margin-bottom: 8px;
}

.stat-card.highlight .stat-value {
	color: var(--color-primary-element);
}

.stat-card.success .stat-value {
	color: var(--color-success);
}

.stat-card.error .stat-value {
	color: var(--color-error);
}

.stat-card.info .stat-value {
	color: var(--color-primary-element);
}

.stat-label {
	font-size: 14px;
	color: var(--color-text-maxcontrast);
	font-weight: 500;
}

/* Anonymisation backend availability list */
.backend-status-list {
	list-style: none;
	padding: 0;
	margin: 8px 0 0;
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.backend-status-item {
	position: relative;
	display: flex;
	align-items: center;
	gap: 8px;
	padding: 4px 8px;
	border-radius: var(--border-radius);
	background-color: var(--color-background-hover);
}

/* The edge stops where the corner curve starts: a straight bar, never one that bends into the radius. */
.backend-status-item.is-active::before {
	content: '';
	position: absolute;
	inset-inline-start: 0;
	inset-block: var(--border-radius);
	border-inline-start: 3px solid var(--color-primary-element);
	pointer-events: none;
}

.backend-status-item .backend-name {
	font-weight: 500;
	min-width: 130px;
}

.backend-summary {
	margin: 4px 0 0;
	font-weight: 500;
}

.backend-summary-sep {
	color: var(--color-text-maxcontrast);
	font-weight: normal;
}

.openanonymiser-source {
	border: none;
	margin: 0;
	padding: 0;
}

.openanonymiser-source legend {
	font-weight: 600;
	margin-bottom: 4px;
}

.openanonymiser-source .source-detail {
	margin: 4px 0 12px 28px;
}

.backend-test-result {
	display: inline-flex;
	align-items: center;
	gap: 2px;
	font-size: 12px;
}

.backend-test-result.success {
	color: var(--color-success-text, var(--color-success));
}

.backend-test-result.error {
	color: var(--color-error-text, var(--color-error));
}

.backend-badge {
	font-size: 12px;
	padding: 1px 8px;
	border-radius: var(--border-radius-pill, 16px);
	border: 1px solid var(--color-border);
	color: var(--color-text-maxcontrast);
}

.backend-badge.is-available {
	color: var(--color-success-text, var(--color-success));
	border-color: var(--color-success);
}

.backend-badge.is-unavailable {
	color: var(--color-error-text, var(--color-error));
	border-color: var(--color-error);
}

.backend-badge.recommended {
	color: var(--color-primary-element-text);
	background-color: var(--color-primary-element);
	border-color: var(--color-primary-element);
}

.backend-latency {
	font-size: 12px;
	color: var(--color-text-maxcontrast);
}

.backend-hint {
	margin-top: 8px;
}

@media (prefers-reduced-motion: reduce) {
	.stat-card {
		transition: none;
	}
}

.backend-disclosure {
	margin-top: 12px;
	padding: 8px 12px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
}

.backend-disclosure-title {
	margin: 0 0 4px;
	font-weight: bold;
}

.backend-accuracy {
	border-collapse: collapse;
	margin: 4px 0 8px;
}

.backend-accuracy th,
.backend-accuracy td {
	padding: 2px 12px 2px 0;
	text-align: start;
	border-bottom: 1px solid var(--color-border);
}

.backend-statement {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px;
}

.backend-statement-error {
	color: var(--color-error-text);
}
</style>
