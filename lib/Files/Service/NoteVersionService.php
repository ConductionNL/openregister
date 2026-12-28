<?php

/**
 * NoteVersionService — what a note said before, and who changed it.
 *
 * A note is a Nextcloud comment, and `ICommentsManager` has no history: the
 * message column is the live text and an edit overwrites it. This service
 * owns the small table beside the comment that keeps every prior text, the
 * summary a note read carries (`editedAt`, `editedBy`, `versionCount`), the
 * cleanup that runs with a delete, and the `note.edited` entry on the
 * object's own audit trail.
 *
 * The trail records the fact, the versions hold the text: that is why no note
 * text is ever passed into the audit context here.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service;

use DateTime;
use OCA\OpenRegister\Files\Db\NoteVersion;
use OCA\OpenRegister\Files\Db\NoteVersionMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditRecorderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\Comments\IComment;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;
use Throwable;

/**
 * Keeps and reads the prior texts of an edited note.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 */
class NoteVersionService {

	/**
	 * The audit action written when a note's text is replaced.
	 *
	 * @var string
	 */
	public const AUDIT_ACTION = 'note.edited';

	/**
	 * The audit action a note lock is recorded under.
	 *
	 * @var string
	 */
	public const LOCK_AUDIT_ACTION = 'note.locked';

	/**
	 * The audit action of a note created on an object.
	 */
	public const CREATE_AUDIT_ACTION = 'note.created';

	/**
	 * Constructor.
	 *
	 * @param NoteVersionMapper $mapper      Reads and writes the version rows.
	 * @param ObjectAuditRecorderInterface $auditTrail Writes the entry on the object (Core's audit port).
	 * @param IUserManager      $userManager Resolves display names for the version list.
	 * @param LoggerInterface   $logger      Logger for the paths that must not lose the edit.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly NoteVersionMapper $mapper,
		private readonly ObjectAuditRecorderInterface $auditTrail,
		private readonly IUserManager $userManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Keep the text a note is about to lose.
	 *
	 * Called before the comment is overwritten, which is the only moment the
	 * previous text still exists. It throws rather than logging: a version
	 * that silently failed to write would leave an edit with no history and
	 * a note claiming, through its own `versionCount`, that there is none.
	 *
	 * @param IComment $previous The note as it stands, before its text is replaced: its id, text, actor and actor type.
	 * @param string   $editedBy The user replacing the text.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function record(IComment $previous, string $editedBy): void {
		$version = $this->versionOf(previous: $previous, editedBy: $editedBy);
		$version->setCommentId((int)$previous->getId());
		$this->mapper->insert($version);
	}//end record()

	/**
	 * A new version row holding a note's text as it stands, not yet tied to the note.
	 *
	 * @param IComment $previous The note before its text is replaced: its text, actor and actor type.
	 * @param string   $editedBy The user replacing the text.
	 *
	 * @return NoteVersion The unsaved version.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Uuid::v4 is the standard Symfony UID pattern.
	 */
	private function versionOf(IComment $previous, string $editedBy): NoteVersion {
		$version = new NoteVersion();
		$version->setMessage($previous->getMessage());
		$version->setAuthor($previous->getActorId());
		$version->setAuthorType($previous->getActorType());
		$version->setEditedBy($editedBy);
		$version->setEditedAt(new DateTime());
		// Stamped here rather than in a mapper `insert()` override: narrowing
		// the parameter of an inherited method is not allowed in PHP, so the
		// override could only take an `Entity` and would have to re-widen what
		// the typed mapper already knows.
		$version->setCreated(new DateTime());
		$version->setUuid(Uuid::v4()->toRfc4122());

		return $version;
	}//end versionOf()

	/**
	 * List a note's versions, newest first.
	 *
	 * @param integer $noteId The note whose history is read.
	 *
	 * @return array<int, array<string, mixed>> The versions, newest first.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function versions(int $noteId): array {
		$rows = [];
		foreach ($this->mapper->findByComment(commentId: $noteId) as $version) {
			$row = $version->jsonSerialize();
			$row['authorDisplayName'] = $this->displayName(userId: $version->getAuthor());
			$row['editedByDisplayName'] = $this->displayName(userId: $version->getEditedBy());
			$rows[] = $row;
		}

		return $rows;
	}//end versions()

	/**
	 * The edit summary of several notes, keyed by note id.
	 *
	 * Every id asked for comes back, so a caller can merge the summary onto a
	 * note without testing whether the key is there: a note nobody edited
	 * reports `versionCount` 0 and no editor, which is a different statement
	 * from "unknown".
	 *
	 * @param int[] $noteIds The notes to summarise.
	 *
	 * @return array<int, array{editedAt: string|null, editedBy: string|null,
	 *         editedByDisplayName: string|null, versionCount: int}> Keyed by note id.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function summaries(array $noteIds): array {
		$ids       = array_values(array_unique(array_map('intval', $noteIds)));
		$summaries = array_fill_keys($ids, self::emptySummary());
		if (count($ids) === 0) {
			return $summaries;
		}

		foreach ($this->storedSummaries(ids: $ids) as $id => $summary) {
			$summaries[$id] = $this->withDisplayName(summary: $summary);
		}

		return $summaries;
	}//end summaries()

	/**
	 * A stored summary with the editor's display name added.
	 *
	 * @param array{editedAt: string|null, editedBy: string|null, versionCount: int} $summary The stored summary.
	 *
	 * @return array{editedAt: string|null, editedBy: string|null, editedByDisplayName: string|null, versionCount: int}
	 */
	private function withDisplayName(array $summary): array {
		return [
			'editedAt' => $summary['editedAt'],
			'editedBy' => $summary['editedBy'],
			'editedByDisplayName' => $this->displayName(userId: $summary['editedBy']),
			'versionCount' => $summary['versionCount'],
		];
	}//end withDisplayName()

	/**
	 * The summary of a note nobody edited.
	 *
	 * @return array{editedAt: null, editedBy: null, editedByDisplayName: null, versionCount: int}
	 */
	private static function emptySummary(): array {
		return [
			'editedAt' => null,
			'editedBy' => null,
			'editedByDisplayName' => null,
			'versionCount' => 0,
		];
	}//end emptySummary()

	/**
	 * The stored edit summaries of the given notes; none when the history cannot be read.
	 *
	 * @param int[] $ids The notes to summarise, deduplicated.
	 *
	 * @return array<int, array{editedAt: string|null, editedBy: string|null, versionCount: int}> Keyed by note id.
	 */
	private function storedSummaries(array $ids): array {
		try {
			return $this->mapper->summariesFor(commentIds: $ids);
		} catch (Throwable $e) {
			// A note list must still render when the history cannot be read;
			// reporting "not edited" here is wrong but recoverable, and it is
			// logged rather than swallowed.
			$this->logger->error(
				'[NoteVersionService] Edit summaries for ' . count($ids) . ' notes could not be read',
				['exception' => $e]
			);

			return [];
		}
	}//end storedSummaries()

	/**
	 * Drop the versions of the given notes.
	 *
	 * A prior text that outlives the note it belongs to is a record nobody
	 * can reach and nobody erased, so deleting a note deletes its history and
	 * deleting an object deletes the history of every note on it.
	 *
	 * @param int[] $noteIds The notes whose versions go.
	 *
	 * @return integer The number of version rows deleted.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function forget(array $noteIds): int {
		try {
			return $this->mapper->deleteByComments(commentIds: $noteIds);
		} catch (Throwable $e) {
			$this->logger->error(
				'[NoteVersionService] Versions of ' . count($noteIds) . ' deleted notes could not be removed',
				['exception' => $e]
			);

			return 0;
		}
	}//end forget()

	/**
	 * Record on the object that a note was rewritten.
	 *
	 * The entry names the note and the editor and carries no note text: the
	 * trail stays small and the text stays in the versions, which is what
	 * ADR-003 asks of an immutable trail.
	 *
	 * @param ObjectEntity         $object The object the note hangs on.
	 * @param array<string, mixed> $note   The rewritten note, carrying its id and versionCount.
	 *
	 * @return boolean True when an audit entry was written.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function auditEdit(ObjectEntity $object, array $note): bool {
		return $this->writeEditEntry(
			object: $object,
			context: ['noteId' => (int)($note['id'] ?? 0), 'versionCount' => (int)($note['versionCount'] ?? 0)]
		);
	}//end auditEdit()

	/**
	 * Record on the object that a note was created on it, with the note's text.
	 *
	 * Unlike an edit entry this one carries the text: the first version of the
	 * note has no earlier version to hold it, so the entry is where it is kept.
	 *
	 * @param ObjectEntity         $object The object the note hangs on.
	 * @param array<string, mixed> $note   The created note, carrying its id and message.
	 *
	 * @return boolean True when an audit entry was written.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function auditCreate(ObjectEntity $object, array $note): bool {
		return $this->writeEditEntry(
			object: $object,
			context: ['noteId' => (int)($note['id'] ?? 0), 'message' => (string)($note['message'] ?? '')],
			action: self::CREATE_AUDIT_ACTION
		);
	}//end auditCreate()

	/**
	 * Record on the object that one of its notes was locked, by whom and when.
	 *
	 * @param ObjectEntity         $object The object the note hangs on.
	 * @param array<string, mixed> $note   The locked note.
	 *
	 * @return boolean True when an audit entry was written.
	 *
	 * @spec openspec/changes/archive/2026-12-05-notes-leaf-rich-text-lock-export/specs/object-interactions/spec.md#requirement-a-note-can-be-locked-and-a-locked-note-is-immutable
	 */
	public function auditLock(ObjectEntity $object, array $note): bool {
		return $this->writeEditEntry(
			object: $object,
			context: [
				'noteId' => (int)($note['id'] ?? 0),
				'lockedBy' => (string)($note['lockedBy'] ?? ''),
				'lockedAt' => (string)($note['lockedAt'] ?? ''),
			],
			action: self::LOCK_AUDIT_ACTION
		);
	}//end auditLock()

	/**
	 * Write the note-edited entry on the object; a failure is logged, never thrown.
	 *
	 * @param ObjectEntity                             $object  The object the note hangs on.
	 * @param array<string, int|string>              $context The note and what the entry says about it.
	 * @param string                                 $action  The audit action.
	 *
	 * @return boolean True when an audit entry was written.
	 */
	private function writeEditEntry(ObjectEntity $object, array $context, string $action = self::AUDIT_ACTION): bool {
		try {
			$this->auditTrail->writeObjectEvent(
				entry: new ObjectAuditEntry(
					object: $object,
					action: $action,
					context: $context
				)
			);
		} catch (Throwable $e) {
			// The text has already been replaced and the version already
			// written; losing the trail entry must not lose the edit.
			$this->logger->error($this->lostEntryMessage(noteId: $context['noteId'], action: $action), ['exception' => $e]);

			return false;
		}

		return true;
	}//end writeEditEntry()

	/**
	 * The log line for a note change whose trail entry could not be written.
	 *
	 * @param int|string $noteId The note that changed.
	 * @param string     $action The audit action.
	 *
	 * @return string The message.
	 */
	private function lostEntryMessage(int|string $noteId, string $action): string {
		return '[NoteVersionService] Note ' . $noteId . ' was ' . $this->pastTense(action: $action) . ' but the audit entry could not be written';
	}//end lostEntryMessage()

	/**
	 * What happened to the note, in the words of the log line.
	 *
	 * @param string $action The audit action.
	 *
	 * @return string `locked` for a lock, `created` for a creation, `edited` for anything else.
	 */
	private function pastTense(string $action): string {
		if ($action === self::LOCK_AUDIT_ACTION) {
			return 'locked';
		}

		if ($action === self::CREATE_AUDIT_ACTION) {
			return 'created';
		}

		return 'edited';
	}//end pastTense()

	/**
	 * Resolve a user id to a display name, falling back to the id.
	 *
	 * @param string|null $userId The actor id, when there is one.
	 *
	 * @return string|null The display name, the id, or null when there is no actor.
	 */
	private function displayName(?string $userId): ?string {
		if ($userId === null || trim($userId) === '') {
			return null;
		}

		$user = $this->userManager->get($userId);
		if ($user === null) {
			return $userId;
		}

		return $user->getDisplayName();
	}//end displayName()
}//end class
