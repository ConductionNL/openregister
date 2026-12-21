<?php

/**
 * OpenRegister note metadata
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service;

use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCP\Comments\IComment;

/**
 * A note's visibility and audience groups, kept in the comment's metadata.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class NoteMetaData {

	/**
	 * Metadata key for the note visibility.
	 */
	private const VISIBILITY_KEY = 'visibility';

	/**
	 * Metadata key for the groups a note is written for.
	 */
	private const AUDIENCE_KEY = 'audienceGroups';

	/**
	 * Build the metadata reader and writer.
	 *
	 * @param ObjectTimelineInterface $visibility The visibility normaliser.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		private readonly ObjectTimelineInterface $visibility,
	) {
	}//end __construct()

	/**
	 * Write the flag onto a comment, leaving the rest of its metadata alone.
	 *
	 * @param IComment $comment The comment being written
	 * @param string|null $visibility The requested value; anything unknown lands as internal
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function applyVisibility(IComment $comment, ?string $visibility): void {
		$metaData = $comment->getMetaData();
		if (is_array($metaData) === false) {
			$metaData = [];
		}

		$metaData[self::VISIBILITY_KEY] = $this->visibility->normalise(value: $visibility);
		$comment->setMetaData($metaData);
	}//end applyVisibility()

	/**
	 * Write the groups onto a comment's metadata; nothing is written for none.
	 *
	 * @param IComment           $comment The comment being written.
	 * @param array<int, string> $groups  The groups, checked by the caller.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function applyAudience(IComment $comment, array $groups): void {
		if ($groups === []) {
			return;
		}

		$metaData = $comment->getMetaData();
		if (is_array($metaData) === false) {
			$metaData = [];
		}

		$metaData[self::AUDIENCE_KEY] = array_values($groups);
		$comment->setMetaData($metaData);
	}//end applyAudience()

	/**
	 * Write the external id a note was posted with (from another system, for de-duplication).
	 *
	 * @param IComment    $comment    The comment being written.
	 * @param string|null $externalId The id, or null for none.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function applyExternalId(IComment $comment, ?string $externalId): void {
		(new NoteExternalId())->apply(comment: $comment, externalId: $externalId);
	}//end applyExternalId()

	/**
	 * Read the groups a comment is restricted to.
	 *
	 * @param IComment $comment The comment being read.
	 *
	 * @return array<int, string> The groups, empty for none.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function readAudience(IComment $comment): array {
		$metaData = $comment->getMetaData();
		if (is_array($metaData) === false || is_array($metaData[self::AUDIENCE_KEY] ?? null) === false) {
			return [];
		}

		return array_values(array_filter(array_map('strval', $metaData[self::AUDIENCE_KEY]), fn (string $group): bool => $group !== ''));
	}//end readAudience()

	/**
	 * Read the flag off a comment, defaulting to internal.
	 *
	 * @param IComment $comment The comment being read
	 *
	 * @return string Either `internal` or `public`
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function readVisibility(IComment $comment): string {
		$metaData = $comment->getMetaData();
		$stored = null;
		if (is_array($metaData) === true && isset($metaData[self::VISIBILITY_KEY]) === true
			&& is_string($metaData[self::VISIBILITY_KEY]) === true
		) {
			$stored = $metaData[self::VISIBILITY_KEY];
		}

		return $this->visibility->normalise(value: $stored);
	}//end readVisibility()

	/**
	 * The access fields a note row carries from its metadata: visibility and audience.
	 *
	 * @param IComment $comment The comment.
	 *
	 * @return array{visibility: string, audienceGroups: list<string>}
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function fields(IComment $comment): array {
		return [
			'visibility' => $this->readVisibility(comment: $comment),
			'audienceGroups' => $this->readAudience(comment: $comment),
		];
	}//end fields()
}//end class
