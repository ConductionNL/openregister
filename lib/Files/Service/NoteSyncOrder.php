<?php

/**
 * OpenRegister NoteSyncOrder
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCP\Comments\IComment;

/**
 * Orders a sync against the note it targets: last writer wins, by the source's version.
 *
 * A synced note remembers the source version it was last written from and a
 * fingerprint of that text. A delivery whose version is not newer is stale
 * (webhooks arrive out of order, a reconcile replays old pages) and changes
 * nothing. A newer delivery wins; when the note was edited here since its
 * last sync, the edit is overwritten and the conflict is recorded in the
 * note's metadata, while the edited text is kept as a version.
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-sync-applies-the-newest-source-version-and-records-a-conflict-req-syn-010
 */
final class NoteSyncOrder {

	public const SYNCED_TEXT = 'syncedText';

	public const CONFLICT = 'syncConflict';

	/**
	 * Whether the draft is newer than what the note was last synced from.
	 *
	 * @param IComment  $comment The note.
	 * @param NoteDraft $draft   The source's text, with its source link.
	 *
	 * @return boolean True when the sync may rewrite the note.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-sync-applies-the-newest-source-version-and-records-a-conflict-req-syn-010
	 */
	public function isNewer(IComment $comment, NoteDraft $draft): bool {
		$incoming = $draft->source()?->version();
		$stored   = $this->storedVersion(comment: $comment);
		if ($incoming === null || $stored === null) {
			return true;
		}

		return (new NoteSourceVersions())->compare(left: $incoming, right: $stored) > 0;
	}//end isNewer()

	/**
	 * Remember what the note was synced to: the source link, the text's fingerprint and any conflict.
	 *
	 * Call before the note's text is rewritten, so a local edit is still visible.
	 *
	 * @param IComment  $comment The note; not saved here.
	 * @param NoteDraft $draft   The source's text, with its source link.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-sync-applies-the-newest-source-version-and-records-a-conflict-req-syn-010
	 */
	public function record(IComment $comment, NoteDraft $draft): void {
		$conflict = $this->conflictOf(comment: $comment, draft: $draft);
		(new NoteSyncFields())->link(comment: $comment, source: $draft->source());
		$metaData = $this->metaDataOf(comment: $comment);
		unset($metaData[self::CONFLICT]);
		if ($conflict !== null) {
			$metaData[self::CONFLICT] = $conflict;
		}

		$metaData[self::SYNCED_TEXT] = $this->fingerprint(text: $draft->message);
		$comment->setMetaData($metaData);
	}//end record()

	/**
	 * The fingerprint a synced text is remembered by.
	 *
	 * @param string $text The text.
	 *
	 * @return string The fingerprint.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-sync-applies-the-newest-source-version-and-records-a-conflict-req-syn-010
	 */
	public function fingerprint(string $text): string {
		return hash('sha256', $text);
	}//end fingerprint()

	/**
	 * Whether the note's text differs from the text it was last synced to.
	 *
	 * A note synced before fingerprints were kept has none, and counts as unedited.
	 *
	 * @param IComment $comment The note.
	 *
	 * @return boolean True when the note was edited here since its last sync.
	 */
	private function editedHere(IComment $comment): bool {
		$synced = ($this->metaDataOf(comment: $comment)[self::SYNCED_TEXT] ?? null);
		if (is_string($synced) === false) {
			return false;
		}

		return hash_equals($synced, $this->fingerprint(text: (string) $comment->getMessage())) === false;
	}//end editedHere()

	/**
	 * The conflict record when the note was edited here: which versions met and that the source won.
	 *
	 * @param IComment  $comment The note, before its text is rewritten.
	 * @param NoteDraft $draft   The winning source text.
	 *
	 * @return array<string, mixed>|null The conflict, or null when there is none.
	 */
	private function conflictOf(IComment $comment, NoteDraft $draft): ?array {
		if ($this->editedHere(comment: $comment) === false) {
			return null;
		}

		return [
			'resolution'      => 'source',
			'previousVersion' => $this->storedVersion(comment: $comment),
			'sourceVersion'   => $draft->source()?->version(),
			'localText'       => $this->fingerprint(text: (string) $comment->getMessage()),
		];
	}//end conflictOf()

	/**
	 * The source version the note was last synced from, if it recorded one.
	 *
	 * @param IComment $comment The note.
	 *
	 * @return string|null The version.
	 */
	private function storedVersion(IComment $comment): ?string {
		$version = ($this->metaDataOf(comment: $comment)[NoteSyncFields::SOURCE]['version'] ?? null);
		if (is_scalar($version) === false || (string) $version === '') {
			return null;
		}

		return (string) $version;
	}//end storedVersion()

	/**
	 * The note's metadata as an array.
	 *
	 * @param IComment $comment The note.
	 *
	 * @return array<string, mixed> The metadata.
	 */
	private function metaDataOf(IComment $comment): array {
		$metaData = $comment->getMetaData();
		if (is_array($metaData) === false) {
			return [];
		}

		return $metaData;
	}//end metaDataOf()
}//end class
