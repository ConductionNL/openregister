<?php

/**
 * NoteMetadata
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service;

use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCP\Comments\IComment;

/**
 * Reads and writes the visibility flag and the audience groups a note keeps in its comment's metadata.
 *
 * Split out of {@see NoteService}. Other keys in the metadata array are kept on every write.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final readonly class NoteMetadata {

	/**
	 * The key the visibility flag is stored under in the comment's metadata.
	 *
	 * A note is a Nextcloud comment, and a comment carries its own metadata
	 * array, so the flag needs no second table and no join. Other keys in that
	 * array are preserved on every write.
	 *
	 * @var string
	 */
	public const VISIBILITY_KEY = 'visibility';

	/**
	 * The key the groups a note is restricted to are stored under in the comment's metadata.
	 *
	 * @var string
	 */
	public const AUDIENCE_KEY = 'audienceGroups';

	/**
	 * Constructor.
	 *
	 * @param ObjectTimelineInterface $visibility Normalises the internal/public flag.
	 */
	public function __construct(
		private ObjectTimelineInterface $visibility,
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
	 * @spec openspec/specs/object-interactions/spec.md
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
	 * @spec openspec/specs/object-interactions/spec.md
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
	 * Read the groups a comment is restricted to.
	 *
	 * @param IComment $comment The comment being read.
	 *
	 * @return array<int, string> The groups, empty for none.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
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
	 * @spec openspec/specs/object-interactions/spec.md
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
}//end class
