<?php

/**
 * OpenRegister note creation
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Notifications\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Controller\Support;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\EntriesClosedException;
use OCA\OpenRegister\Exception\InvalidNoteParentException;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Notifications\Service\Timeline\NoteProjection;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Adds a note to an object, once its visibility, audience and parent check out.
 *
 * Split out of NotesController (phpmd CouplingBetweenObjects).
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class NoteCreation {
	/**
	 * Constructor.
	 *
	 * @param NotesControllerServices $services The notes services.
	 * @param NoteVisibilityGuard     $guard    Refuses a visibility the caller may not set.
	 */
	public function __construct(
		private readonly NotesControllerServices $services,
		private readonly NoteVisibilityGuard $guard,
	) {
	}//end __construct()

	/**
	 * Create a note on the object, refusing a visibility the caller may not set.
	 *
	 * @param AddressedObject      $target The object, with the path it was addressed by.
	 * @param array<string, mixed> $data   The request parameters.
	 *
	 * @return JSONResponse The created note, or the refusal.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function create(AddressedObject $target, array $data): JSONResponse {
		if (empty($data['message']) === true) {
			return new JSONResponse(data: ['error' => 'Note message is required'], statusCode: 400);
		}

		$refusal = $this->refuseRequestedVisibility(object: $target->object, data: $data);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->createAddressed(target: $target, data: $data);
	}//end create()

	/**
	 * Create a note whose message and visibility passed, once its audience and parent check out.
	 *
	 * @param AddressedObject      $target The object, with the path it was addressed by.
	 * @param array<string, mixed> $data   The request parameters.
	 *
	 * @return JSONResponse The created note, or the refusal.
	 */
	private function createAddressed(AddressedObject $target, array $data): JSONResponse {
		$addressing = $this->addressingOf(object: $target->object, data: $data);
		if ($addressing['refusal'] !== null) {
			return $addressing['refusal'];
		}

		$draft = new NoteDraft(
			objectUuid: (string)$target->object->getUuid(),
			message: $data['message'],
			visibility: $this->visibilityOf(data: $data),
			parentId: $addressing['parentId'],
			readable: $addressing['readable'],
			audienceGroups: $addressing['groups']
		);

		return $this->createDraft(target: $target, draft: $draft);
	}//end createAddressed()

	/**
	 * Who a new note is for and what it answers: its audience groups, its parent, what the writer may read.
	 *
	 * @param ObjectEntity         $object The object.
	 * @param array<string, mixed> $data   The request parameters.
	 *
	 * @return array{groups: array<int, string>, parentId: int|null, readable: string|null, refusal: JSONResponse|null}
	 */
	private function addressingOf(ObjectEntity $object, array $data): array {
		$audience = (new NoteAudienceCheck(services: $this->services, visibility: $this->visibilityOf(data: $data)))->of(data: $data);
		if ($audience['refusal'] !== null) {
			return ['groups' => [], 'parentId' => null, 'readable' => null, 'refusal' => $audience['refusal']];
		}

		$reply = $this->replyOf(object: $object, data: $data);

		return ['groups' => $audience['groups'], 'parentId' => $reply['parentId'], 'readable' => $reply['readable'], 'refusal' => $reply['refusal']];
	}//end addressingOf()

	/**
	 * The note a new note replies to, checked against what the writer may read.
	 *
	 * @param ObjectEntity         $object The object.
	 * @param array<string, mixed> $data   The request parameters.
	 *
	 * @return array{parentId: int|null, readable: string|null, refusal: JSONResponse|null}
	 */
	private function replyOf(ObjectEntity $object, array $data): array {
		$parentId = $this->parentIdOf(data: $data);
		if ($parentId === null) {
			return ['parentId' => null, 'readable' => null, 'refusal' => null];
		}

		$readable = $this->services->visibility->effectiveFilter(object: $object, requested: null);
		// A note for groups the writer is not in cannot be answered: to them it does not exist.
		try {
			$this->services->noteService->requireNoteOf(objectUuid: (string)$object->getUuid(), noteId: $parentId);
		} catch (Exception $e) {
			$refusal = new JSONResponse(data: ['error' => InvalidNoteParentException::MESSAGE], statusCode: 422);
			return ['parentId' => $parentId, 'readable' => $readable, 'refusal' => $refusal];
		}

		return ['parentId' => $parentId, 'readable' => $readable, 'refusal' => null];
	}//end replyOf()

	/**
	 * Create a checked note draft and answer it, translating the refusals the service raises.
	 *
	 * @param AddressedObject $target The object, with the path it was addressed by.
	 * @param NoteDraft       $draft  The note to create.
	 *
	 * @return JSONResponse The created note, or the refusal.
	 */
	private function createDraft(AddressedObject $target, NoteDraft $draft): JSONResponse {
		try {
			$note = $this->services->noteService->createNote(draft: $draft);
		} catch (InvalidNoteParentException $e) {
			return new JSONResponse(data: ['error' => InvalidNoteParentException::MESSAGE], statusCode: 422);
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 400);
		} catch (EntriesClosedException $e) {
			return new JSONResponse(data: $e->toResponseBody(), statusCode: $e->getHttpStatus());
		}

		$this->services->noteService->auditCreate(object: $target->object, note: $note);

		return $this->projected(target: $target, note: $note);
	}//end createDraft()

	/**
	 * The note a new note replies to, from the request; null for a top-level note.
	 *
	 * Anything that is not a positive whole number names no note, and is refused
	 * as an unknown parent rather than read as a top-level note.
	 *
	 * @param array<string, mixed> $data The request parameters.
	 *
	 * @return int|null The parent id; 0 for an unusable id, which no note has.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-a-note-can-reply-to-another-note-on-the-same-record
	 */
	private function parentIdOf(array $data): ?int {
		$raw = ($data['parentId'] ?? null);
		if ($raw === null || $raw === '') {
			return null;
		}

		return $this->parentNumberOf(data: $data);
	}//end parentIdOf()

	/**
	 * The payload's `parentId` as a whole number, as given or spelled in digits; 0 for anything else.
	 *
	 * @param array<string, mixed> $data The request parameters, carrying a `parentId`.
	 *
	 * @return int The number, or 0.
	 */
	private function parentNumberOf(array $data): int {
		$raw = $data['parentId'];
		if (is_int($raw) === true || (is_string($raw) === true && ctype_digit($raw) === true)) {
			return (int) $raw;
		}

		return 0;
	}//end parentNumberOf()

	/**
	 * Refuse the payload's visibility when it carries one the caller may not set.
	 *
	 * @param ObjectEntity         $object The object.
	 * @param array<string, mixed> $data   The payload.
	 *
	 * @return JSONResponse|null The refusal, or null when there is none to make.
	 */
	private function refuseRequestedVisibility(ObjectEntity $object, array $data): ?JSONResponse {
		if (array_key_exists('visibility', $data) === false) {
			return null;
		}

		return $this->guard->refusal(object: $object, requested: $data['visibility']);
	}//end refuseRequestedVisibility()

	/**
	 * The payload's visibility as text, or null when it carries none.
	 *
	 * @param array<string, mixed> $data The payload.
	 *
	 * @return string|null The visibility, or null.
	 */
	private function visibilityOf(array $data): ?string {
		if (array_key_exists('visibility', $data) === false) {
			return null;
		}

		return (string)$data['visibility'];
	}//end visibilityOf()

	/**
	 * Answer a created note, after giving it a timeline record.
	 *
	 * The one line this endpoint gains. A note written here still behaves
	 * exactly as it did — same payload, same shape, no kind and no fields —
	 * but it now also has a record, so the entry search can find it. Half a
	 * timeline that cannot be searched is worse than none. The projection
	 * never throws.
	 *
	 * @param AddressedObject      $target The object, with the path it was addressed by.
	 * @param array<string, mixed> $note   The created note.
	 *
	 * @return JSONResponse The note, with its `entryId` when it got a record.
	 */
	private function projected(AddressedObject $target, array $note): JSONResponse {
		$entry = $this->services->timeline->projectNote(
			object: $target->object,
			note: new NoteProjection(note: $note, register: $target->path->register, schema: $target->path->schema)
		);
		if ($entry !== null) {
			$note['entryId'] = $entry->getUuid();
		}

		return new JSONResponse(data: $note, statusCode: 201);
	}//end projected()
}//end class
