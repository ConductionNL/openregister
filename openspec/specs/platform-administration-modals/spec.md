---
retrofit: true
status: done
---

# Platform Administration Modals

## Purpose

Describes the administrator-facing modal dialogs that configure OpenRegister's platform-level infrastructure (SOLR search backend, LLM provider wiring, configuration sets, collection assignments, vectorization, faceting, file management) and that drive long-running operational tasks (cache clear, index warmup, mass validation, index inspection, SOLR setup). Unlike the entity-management modals — which mutate user data via per-entity stores — these modals read and write platform settings via `/api/settings/*` REST endpoints and dispatch background operational jobs.

Each modal in this capability presents an admin form or run-results view, hits a settings endpoint or operations endpoint via `axios`, surfaces progress / streaming results, and persists configuration changes that affect the whole tenant rather than a single object.

**OpenSpec changes**:
- [retrofit-2026-05-24-2b-modals](../../changes/retrofit-2026-05-24-2b-modals/)

## Requirements

### Requirement: Settings modals SHALL load configuration from the settings API on open and persist edits via the matching settings endpoint

Settings modals (`LLMConfigModal.vue`, `ObjectManagementModal.vue`, `ObjectVectorizationModal.vue`, `FileManagementModal.vue`, `FileVectorizationModal.vue`, `RebaseConfirmationModal.vue`) MUST:
1. On open, invoke a `loadConfiguration()` (or domain-specific `loadCollections()` / `loadConfigSets()` / `loadAvailableFields()`) method that GETs the current platform configuration from `/apps/openregister/api/settings/{area}`.
2. Maintain edits in modal-local state until the user confirms.
3. On confirm, persist via PUT/POST to the same `/api/settings/{area}` endpoint and update local state only after the server returns success.
4. Show a loading indicator during both load and save, and surface server-side errors (an error toast naming the server's reason) while the modal stays open with its Save action available to retry, rather than closing the modal silently.

#### Scenario: LLM modal loads existing settings on open
- **GIVEN** the administrator opens `LLMConfigModal.vue` with `show=true`
- **WHEN** `loadConfiguration()` runs on mount
- **THEN** the modal MUST GET `/apps/openregister/api/settings/llm`
- **AND** populate `llmEnabled`, `selectedEmbeddingProvider`, `selectedChatProvider`, `openaiConfig`, and `ollamaConfig` from the response

#### Scenario: Settings save preserves modal on backend failure
- **GIVEN** the administrator edits a field and clicks Save on `LLMConfigModal.vue` and the settings endpoint returns 500
- **WHEN** the save promise rejects
- **THEN** the modal MUST remain open with the edit still in its form, render the server's error message, and keep Save enabled so a second Save retries with the same settings
- **AND** nothing MUST report the change as saved until a save succeeds, after which the modal closes

### Requirement: Operational-task modals SHALL run long-lived jobs against operations endpoints and stream per-step results back to the dialog

Operational-task modals (`ClearCacheDialog.vue` (the admin page's cache section; `ClearCacheModal.vue` is its standalone counterpart), `MassValidateModal.vue`, `ValidateSchema.vue`) MUST:
1. Disable the close button while the job is running (`:noClose="massValidating"`).
2. Invoke a job-start method (`confirmClear()`, `startMassValidate()`, etc.) that POSTs to the matching operations endpoint and tracks the resulting run state in `loading` / `running` / `completed` flags.
3. On completion, display the outcome with explicit success / error visual indicators, and on failure the server's error text.
4. Block re-entry until the operation finishes; never fire a second job from the same modal instance while one is still running.
5. Allow the user to close the modal only after the operation reaches a terminal state.

#### Scenario: Mass validation blocks close while running
- **GIVEN** the administrator clicks Start mass validation in `MassValidateModal.vue`
- **WHEN** the run posts to `/api/settings/mass-validate` and `massValidating=true`
- **THEN** the dialog MUST show its running state and MUST NOT close (its `noClose` is set, Close is disabled, Escape does nothing)
- **AND** the start button MUST be gone until the response resolves, so no second run is sent; once it resolves the results show and Close works again

#### Scenario: Failed mass validation renders the server error
- **GIVEN** the administrator starts a run in `MassValidateModal.vue` and the server answers with an error
- **WHEN** the results render
- **THEN** the results MUST show the failed state with an error-details region
- **AND** that region MUST display the server's own error text rather than a generic message, and nothing MUST report success

#### Scenario: Clear cache returns to idle on success
- **GIVEN** the administrator picks a cache type and confirms `ClearCacheDialog.vue`
- **WHEN** the clear request (DELETE `/api/settings/cache` with that type) resolves successfully
- **THEN** a success message MUST be shown and the dialog MUST close
- **AND** subsequent reopen of the dialog MUST start in idle state (confirm button enabled, no in-progress label)
- **AND** a clear the server refuses (`success: false`) MUST show the server's reason as an error and MUST NOT report success

## Cross-References
- **faceting-configuration** — `FacetConfigModal.vue` writes facet definitions consumed by the faceting capability
- **mcp-discovery** — `LLMConfigModal.vue` configures the chat/embedding providers used by MCP-driven flows
- **data-import-export** — `UploadObject.vue` and import-related operational modals feed the import pipeline
