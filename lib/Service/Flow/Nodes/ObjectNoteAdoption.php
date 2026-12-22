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
 * Texts are compared with whitespace collapsed. A note of about TRUNCATED_AT characters (at
 * least TRUNCATED_AT minus CUT_SLACK) matches a longer comment that starts with it, because the
 * earlier import cut texts there; a trailing ellipsis or `[...]` that import added is ignored.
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
	 * How many characters short of TRUNCATED_AT a cut note may be: a trimmed cut or an added marker.
	 *
	 * @var integer
	 */
	public const CUT_SLACK = 10;

	/**
	 * A marker an earlier import put after a text it cut: an ellipsis or `[...]`.
	 *
	 * @var string
	 */
	private const CUT_MARKER = '/\s*(?:\[\s*(?:\.\.\.|…)\s*\]|\.\.\.|…)$/u';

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

		$start = $this->withoutCutMarker(text: $normalised);

		return mb_strlen($stored) >= (self::TRUNCATED_AT - self::CUT_SLACK) && $start !== '' && str_starts_with($wanted, $start) === true;
	}//end sameText()

	/**
	 * A normalised text without the marker an earlier import put after a text it cut.
	 *
	 * @param string $text The normalised text.
	 *
	 * @return string The text without a trailing ellipsis or `[...]`.
	 */
	private function withoutCutMarker(string $text): string {
		return rtrim((string) preg_replace(self::CUT_MARKER, '', $text));
	}//end withoutCutMarker()

	/**
	 * Whether two texts read the same with whitespace collapsed.
	 *
	 * @param string $one   A text.
	 * @param string $other Another text.
	 *
	 * @return bool True when they read the same.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-sync-adopts-a-cut-off-note-as-the-first-part-of-a-long-comment-req-syn-015
	 */
	public function sameReading(string $one, string $other): bool {
		return $this->normalised(text: $one) === $this->normalised(text: $other);
	}//end sameReading()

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
