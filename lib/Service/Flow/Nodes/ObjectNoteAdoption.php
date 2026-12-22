<?php

/**
 * OpenRegister ObjectNoteAdoption
 *
 * Which existing note an adopting sync links to a source comment: the one note on the object
 * without a source id whose normalised text equals the comment, or is its truncated start.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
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

namespace OCA\OpenRegister\Service\Flow\Nodes;

/**
 * Matches a source comment against the notes an earlier import wrote without a source id.
 *
 * Texts are compared with whitespace collapsed. A note of at least TRUNCATED_AT characters
 * matches a longer comment that starts with it, because the earlier import cut texts there.
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
 */
final class ObjectNoteAdoption {

	/**
	 * The length an earlier import cut a note's text to.
	 *
	 * @var integer
	 */
	public const TRUNCATED_AT = 1000;

	/**
	 * The ids of the un-linked notes the comment matches.
	 *
	 * @param array<int, string> $unlinked Note id => text, for the object's notes without a source id.
	 * @param string             $message  The source comment's text.
	 *
	 * @return array<int, int> The matching note ids.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function matches(array $unlinked, string $message): array {
		$wanted = $this->normalised(text: $message);
		$ids    = [];
		foreach ($unlinked as $id => $text) {
			if ($this->sameText(stored: $text, wanted: $wanted) === true) {
				$ids[] = (int) $id;
			}
		}

		return $ids;
	}//end matches()

	/**
	 * Whether a stored text is the wanted text, or its truncated start.
	 *
	 * @param string $stored The note's text.
	 * @param string $wanted The comment's normalised text.
	 *
	 * @return bool True on a match.
	 */
	private function sameText(string $stored, string $wanted): bool {
		$normalised = $this->normalised(text: $stored);
		if ($normalised === $wanted) {
			return true;
		}

		return mb_strlen($stored) >= self::TRUNCATED_AT && $normalised !== '' && str_starts_with($wanted, $normalised) === true;
	}//end sameText()

	/**
	 * A text with every run of whitespace collapsed to one space, trimmed.
	 *
	 * @param string $text The text.
	 *
	 * @return string The normalised text.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function normalised(string $text): string {
		return trim((string) preg_replace('/\s+/u', ' ', $text));
	}//end normalised()
}//end class
