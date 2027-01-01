<?php

/**
 * OpenRegister NoteExternalId
 *
 * The id a note copied from another system has there, kept in the note's metadata.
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
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service;

use OCP\Comments\IComment;

/**
 * Writes and reads a copied note's source id, so a sync can tell the notes it already copied.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 */
final class NoteExternalId {

	/**
	 * The metadata key the source id is kept under.
	 *
	 * @var string
	 */
	public const KEY = 'externalId';

	/**
	 * Write the source id onto a comment's metadata; nothing is written for none.
	 *
	 * @param IComment    $comment    The comment being written.
	 * @param string|null $externalId The id in the source system.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	public function apply(IComment $comment, ?string $externalId): void {
		if ($externalId === null || trim($externalId) === '') {
			return;
		}

		$metaData = $comment->getMetaData();
		if (is_array($metaData) === false) {
			$metaData = [];
		}

		$metaData[self::KEY] = trim($externalId);
		$comment->setMetaData($metaData);
	}//end apply()

	/**
	 * Remove the source id from a comment's metadata; the rest of the metadata stays.
	 *
	 * @param IComment $comment The comment.
	 *
	 * @return boolean Whether a source id was there and is removed.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function clear(IComment $comment): bool {
		$metaData = $comment->getMetaData();
		if (is_array($metaData) === false || array_key_exists(self::KEY, $metaData) === false) {
			return false;
		}

		unset($metaData[self::KEY]);
		$comment->setMetaData($metaData);

		return true;
	}//end clear()

	/**
	 * The source id as a note field; no field for a note written here.
	 *
	 * @param IComment $comment The comment being read.
	 *
	 * @return array<string, string> `externalId`, or empty.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	public function field(IComment $comment): array {
		$metaData = $comment->getMetaData();
		if (is_array($metaData) === false || is_string($metaData[self::KEY] ?? null) === false) {
			return [];
		}

		return ['externalId' => $metaData[self::KEY]];
	}//end field()
}//end class
