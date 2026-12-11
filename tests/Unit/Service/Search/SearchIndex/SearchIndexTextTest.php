<?php

/**
 * SearchIndexText holds everything the magic-table search can match.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Search\SearchIndex
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search\SearchIndex;

use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexText;
use PHPUnit\Framework\TestCase;

/**
 * Metadata and every value, one per line; cut texts are recognised.
 *
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
 */
class SearchIndexTextTest extends TestCase {

	/**
	 * Metadata first, then values; null, false and empty containers are skipped; arrays as JSON.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	public function testJoinsMetadataAndValuesOnePerLine(): void {
		$text = SearchIndexText::of(
			metadata: [' Klacht over geluid ', null, 'Samenvatting'],
			values: ['nummer' => 'Z-200-1', 'aantal' => 3, 'open' => true, 'leeg' => null, 'nee' => false, 'lijst' => [], 'tags' => ['straat', 'café']]
		);

		$this->assertSame("Klacht over geluid\nSamenvatting\nZ-200-1\n3\n1\n[\"straat\",\"café\"]", $text);
		$this->assertFalse(SearchIndexText::isCut(text: $text));
	}

	/**
	 * A text over the limit is cut on a character boundary and counts as cut.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	public function testALongTextIsCutAndRecognised(): void {
		$text = SearchIndexText::of(metadata: [], values: ['body' => str_repeat('é', SearchIndexText::MAX_BYTES)]);

		$this->assertLessThanOrEqual(SearchIndexText::MAX_BYTES, strlen($text));
		$this->assertTrue(mb_check_encoding($text, 'UTF-8'));
		$this->assertTrue(SearchIndexText::isCut(text: $text));
	}
}
