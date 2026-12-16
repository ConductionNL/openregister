<?php

/**
 * NotesProvider — wraps NoteService as an IntegrationProvider.
 *
 * Notes ride NC's Comments subsystem (link-table storage via
 * `oc_comments`). The provider is CRUD-capable; mutation methods
 * delegate to NoteService's existing APIs.
 *
 * Always available — comments ship with NC core — so `requiredApp`
 * returns null and `isEnabled()` is hardcoded true.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration\BuiltinProviders
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/pluggable-integration-registry/tasks.md#task-13
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration\BuiltinProviders;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteEdit;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectNotesQuery;
use OCA\OpenRegister\Service\Integration\CoreIntegrationProvider;
use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCP\IL10N;

/**
 * Notes integration provider — delegates CRUD to NoteService.
 */
class NotesProvider extends CoreIntegrationProvider {
	/**
	 * Constructor.
	 *
	 * @param NoteServiceInterface $noteService Notes service.
	 * @param IL10N $l10n Localisation.
	 *
	 * @return void
	 */
	public function __construct(
		private NoteServiceInterface $noteService,
		private IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Stable provider id used in routes and configs.
	 *
	 * @return string Stable provider identifier.
	 */
	#[\Override]
	public function getId(): string {
		return 'notes';
	}//end getId()

	/**
	 * Translated, human-readable provider label.
	 *
	 * @return string Translated, human-readable provider label.
	 */
	#[\Override]
	public function getLabel(): string {
		return $this->l10n->t('Notes');
	}//end getLabel()

	/**
	 * MDI icon name for the provider.
	 *
	 * @return string MDI icon name for the provider.
	 */
	#[\Override]
	public function getIcon(): string {
		return 'CommentTextOutline';
	}//end getIcon()

	/**
	 * Storage strategy hint for the registry.
	 *
	 * @return string Storage strategy hint for the registry.
	 */
	#[\Override]
	public function getStorageStrategy(): string {
		return 'link-table';
	}//end getStorageStrategy()

	/**
	 * List notes linked to the given OR object.
	 *
	 * @param ObjectRef $ref The owning object: register, schema and uuid.
	 * @param array<string,mixed> $filters Pagination filters (_limit / _page).
	 *
	 * @return array<int,array<string,mixed>> Notes rows.
	 *
	 * @spec openspec/changes/pluggable-integration-registry/tasks.md#task-13
	 */
	public function list(ObjectRef $ref, array $filters = []): array {
		return $this->notesPage(objectId: $ref->id, filters: $filters);
	}//end list()

	/**
	 * One page of the object's notes: `_limit` (default 50) per page, `_page` from 0.
	 *
	 * @param string              $objectId Owning object uuid.
	 * @param array<string,mixed> $filters  `_limit` and `_page`.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function notesPage(string $objectId, array $filters): array {
		$limit = (int)($filters['_limit'] ?? 50);
		$offset = (int)($filters['_page'] ?? 0) * $limit;
		return $this->noteService->listNotes(
			query: new ObjectNotesQuery(objectUuid: $objectId, page: new ListQuery(limit: $limit, offset: max(0, $offset)))
		);
	}//end notesPage()

	/**
	 * Create a note linked to the given OR object.
	 *
	 * @param ObjectRef $ref The owning object: register, schema and uuid.
	 * @param array<string,mixed> $payload Note payload (message field).
	 *
	 * A `visibility` in the payload is deliberately ignored here: setting the
	 * flag is a write on the object's audience and is authorised by
	 * NotesController against `update` on the object, which this generic
	 * dispatch path does not evaluate. A note created through this leaf is
	 * therefore internal, and moving it across the counter goes through the
	 * notes endpoint that does the check.
	 *
	 * @return array<string,mixed> Created note row.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
	 */
	public function create(ObjectRef $ref, array $payload): array {
		$message = (string)($payload['message'] ?? '');
		return $this->noteService->createNote(draft: new NoteDraft(objectUuid: $ref->id, message: $message));
	}//end create()

	/**
	 * Update an existing note.
	 *
	 * @param ObjectRef $ref The owning object: register, schema and uuid.
	 * @param string $entityId Note id (numeric string).
	 * @param array<string,mixed> $payload Update payload (message field).
	 *
	 * @return array<string,mixed> Updated note row.
	 *
	 * @spec openspec/changes/pluggable-integration-registry/tasks.md#task-13
	 */
	public function update(ObjectRef $ref, string $entityId, array $payload): array {
		$this->noteService->requireNoteOf(objectUuid: $ref->id, noteId: (int)$entityId);
		$message = (string)($payload['message'] ?? '');
		return $this->noteService->editNote(noteId: (int)$entityId, edit: new NoteEdit(message: $message));
	}//end update()

	/**
	 * Delete a note.
	 *
	 * @param ObjectRef $ref The owning object: register, schema and uuid.
	 * @param string $entityId Note id (numeric string).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/pluggable-integration-registry/tasks.md#task-13
	 */
	public function delete(ObjectRef $ref, string $entityId): void {
		$this->noteService->requireNoteOf(objectUuid: $ref->id, noteId: (int)$entityId);
		$this->noteService->deleteNote(noteId: (int)$entityId);
	}//end delete()
}//end class
