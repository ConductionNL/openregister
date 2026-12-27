<?php

/**
 * OpenRegister DocxTextMatch
 *
 * One search-and-replace over the text elements of a DOCX paragraph.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use DOMElement;

/**
 * Finds a search text, case-insensitively, in the joined text of a list of
 * text elements and splices the replacement in.
 *
 * The replacement goes into the element where the match starts; the matched
 * characters are cut from that element and from any following elements the
 * match spans. Each search resumes after the previous replacement, so a
 * replacement that contains its own search text is not matched again.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class DocxTextMatch {

	/**
	 * Character offset in the joined text where the next search starts.
	 *
	 * @var integer
	 */
	private int $offset = 0;

	/**
	 * Character offset of the last match found.
	 *
	 * @var integer
	 */
	private int $start = 0;

	/**
	 * Constructor.
	 *
	 * @param string $search      The text to find; not empty.
	 * @param string $replacement The text to put in its place.
	 */
	public function __construct(
		private readonly string $search,
		private readonly string $replacement,
	) {
	}//end __construct()

	/**
	 * Find the next match in the joined text of the elements.
	 *
	 * @param list<DOMElement> $nodes Text elements in document order.
	 *
	 * @return bool Whether a match was found.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function findIn(array $nodes): bool {
		$text = '';
		foreach ($nodes as $node) {
			$text .= $node->textContent;
		}

		$position = mb_stripos($text, $this->search, $this->offset, 'UTF-8');
		if ($position === false) {
			return false;
		}

		$this->start = $position;
		return true;
	}//end findIn()

	/**
	 * Splice the replacement in at the match {@see findIn()} found last.
	 *
	 * @param list<DOMElement> $nodes The same text elements.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function applyTo(array $nodes): void {
		$remaining = mb_strlen($this->search, 'UTF-8');
		$insert = $this->replacement;
		$nodeEnd = 0;

		foreach ($nodes as $node) {
			$nodeStart = $nodeEnd;
			$nodeEnd  += mb_strlen($node->textContent, 'UTF-8');
			if ($remaining === 0 || $this->start >= $nodeEnd) {
				continue;
			}

			$remaining -= $this->spliceNode(node: $node, at: ['nodeStart' => $nodeStart, 'remaining' => $remaining, 'insert' => $insert]);
			$insert = '';
		}

		$this->offset = ($this->start + mb_strlen($this->replacement, 'UTF-8'));
	}//end applyTo()

	/**
	 * Splice the part of the match that falls in one text element, and say how many characters it took.
	 *
	 * @param DOMElement                                          $node The text element, which the match reaches.
	 * @param array{nodeStart: int, remaining: int, insert: string} $at   Where the element starts, the match left, the insert.
	 *
	 * @return int The characters of the match taken from this element.
	 */
	private function spliceNode(DOMElement $node, array $at): int {
		$from = max(0, ($this->start - $at['nodeStart']));
		$take = min($at['remaining'], (mb_strlen($node->textContent, 'UTF-8') - $from));
		self::splice(node: $node, cut: ['from' => $from, 'take' => $take, 'insert' => $at['insert']]);

		return $take;
	}//end spliceNode()

	/**
	 * Replace part of one text element's text, keeping its spaces as written.
	 *
	 * @param DOMElement                                 $node The text element.
	 * @param array{from: int, take: int, insert: string} $cut  Where the cut starts, how many characters it takes, and what goes in.
	 *
	 * @return void
	 */
	private static function splice(DOMElement $node, array $cut): void {
		$text   = $node->textContent;
		$before = mb_substr($text, 0, $cut['from'], 'UTF-8');
		$after  = mb_substr($text, ($cut['from'] + $cut['take']), null, 'UTF-8');
		$node->textContent = $before . $cut['insert'] . $after;
		$node->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
	}//end splice()
}//end class
