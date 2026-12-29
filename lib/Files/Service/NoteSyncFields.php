<?php

/**
 * OpenRegister NoteSyncFields
 *
 * The fields a note copied from another system carries: its source link, the name of an
 * author without an account, and the source's creation time.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service;

use DateTime;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAttribution;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteSource;
use OCP\Comments\IComment;

/**
 * Writes and reads the sync fields of a note.
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
 */
final class NoteSyncFields {

	/**
	 * The metadata key of the source link.
	 *
	 * @var string
	 */
	public const SOURCE = 'sourceLink';

	/**
	 * The metadata key of the name shown for an author without an account.
	 *
	 * @var string
	 */
	public const AUTHOR_NAME = 'actorDisplayName';

	/**
	 * Write a draft's source link, author name and creation time onto a new comment.
	 *
	 * @param IComment  $comment The new comment.
	 * @param NoteDraft $draft   The note.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function apply(IComment $comment, NoteDraft $draft): void {
		(new NoteExternalId())->apply(comment: $comment, externalId: $draft->externalId());
		$this->link(comment: $comment, source: $draft->source());
		if (trim((string) $draft->authorName()) !== '') {
			$comment->setMetaData([self::AUTHOR_NAME => trim((string) $draft->authorName())] + $this->metaDataOf(comment: $comment));
		}

		if ($draft->createdAt() !== null) {
			$comment->setCreationDateTime(DateTime::createFromImmutable($draft->createdAt()));
		}
	}//end apply()

	/**
	 * Write a source link onto a comment's metadata; nothing is written for none.
	 *
	 * The comment's current text is remembered as the text it is synced to, so a
	 * later sync can tell whether it was edited here in between.
	 *
	 * @param IComment        $comment The comment.
	 * @param NoteSource|null $source  The source link.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function link(IComment $comment, ?NoteSource $source): void {
		if ($source === null) {
			return;
		}

		$metaData = $this->metaDataOf(comment: $comment);
		$metaData[self::SOURCE] = $source->toArray();
		$metaData[NoteSyncOrder::SYNCED_TEXT] = (new NoteSyncOrder())->fingerprint(text: (string) $comment->getMessage());
		$comment->setMetaData($metaData);
	}//end link()

	/**
	 * Remove the source link and the text it was synced to from a comment's metadata.
	 *
	 * The link carries the source's own metadata (an author id there goes with it); the text,
	 * author, visibility and the rest of the comment's metadata stay.
	 *
	 * @param IComment $comment The comment.
	 *
	 * @return boolean Whether a source link was there and is removed.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function unlink(IComment $comment): bool {
		$metaData = $this->metaDataOf(comment: $comment);
		$had      = (array_key_exists(self::SOURCE, $metaData) === true || array_key_exists(NoteSyncOrder::SYNCED_TEXT, $metaData) === true);
		unset($metaData[self::SOURCE], $metaData[NoteSyncOrder::SYNCED_TEXT]);
		if ($had === true) {
			$comment->setMetaData($metaData);
		}

		return $had;
	}//end unlink()

	/**
	 * The source link and, for an external author, `isExternal`, as note fields.
	 *
	 * @param IComment $comment The comment being read.
	 *
	 * @return array<string, mixed> `sourceLink`, `sourceDeleted` and `isExternal` when they apply, else empty.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function field(IComment $comment): array {
		$fields = [];
		$source = ($this->metaDataOf(comment: $comment)[self::SOURCE] ?? null);
		if (is_array($source) === true) {
			$fields = ['sourceLink' => $source] + $this->deletedField(source: $source);
		}

		if ($comment->getActorType() === NoteAuthor::EXTERNAL) {
			$fields['isExternal'] = true;
		}

		return $fields;
	}//end field()

	/**
	 * `sourceDeleted: true` for a source link a sync marked deleted, else nothing.
	 *
	 * @param array<array-key, mixed> $source The stored source link.
	 *
	 * @return array<string, bool> The field.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-sync-marks-a-note-whose-source-was-deleted-req-syn-013
	 */
	private function deletedField(array $source): array {
		if ((((array) ($source['metadata'] ?? []))['sourceDeleted'] ?? null) !== 'true') {
			return [];
		}

		return ['sourceDeleted' => true];
	}//end deletedField()

	/**
	 * The stored name of an author without an account, or null.
	 *
	 * @param IComment $comment The comment being read.
	 *
	 * @return string|null The display name.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function authorName(IComment $comment): ?string {
		$name = ($this->metaDataOf(comment: $comment)[self::AUTHOR_NAME] ?? null);
		if (is_string($name) === false || $name === '') {
			return null;
		}

		return $name;
	}//end authorName()

	/**
	 * Whether this account wrote the note; an author without an account never matches an account,
	 * even when its id from the source equals that account's id.
	 *
	 * @param IComment    $comment The note.
	 * @param string|null $userId  The account id.
	 *
	 * @return bool True when the account wrote it.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function writtenBy(IComment $comment, ?string $userId): bool {
		return $userId !== null && $comment->getActorType() === 'users' && $comment->getActorId() === $userId;
	}//end writtenBy()

	/**
	 * File a comment under an actor; the shown name is kept for an external author only.
	 *
	 * @param IComment        $comment     The comment.
	 * @param NoteAttribution $attribution The actor and its shown name.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-adopting-a-note-can-set-its-author-req-syn-012
	 */
	public function attribute(IComment $comment, NoteAttribution $attribution): void {
		$comment->setActor(trim($attribution->author->type), trim($attribution->author->id));
		$metaData = $this->metaDataOf(comment: $comment);
		unset($metaData[self::AUTHOR_NAME]);
		$name = trim((string) $attribution->name);
		if ($attribution->author->type === NoteAuthor::EXTERNAL && $name !== '') {
			$metaData[self::AUTHOR_NAME] = $name;
		}

		$comment->setMetaData($metaData);
	}//end attribute()

	/**
	 * A comment's metadata as a map.
	 *
	 * @param IComment $comment The comment.
	 *
	 * @return array<string, mixed> The metadata, empty for none.
	 */
	private function metaDataOf(IComment $comment): array {
		$metaData = $comment->getMetaData();
		if (is_array($metaData) === false) {
			return [];
		}

		return $metaData;
	}//end metaDataOf()
}//end class
