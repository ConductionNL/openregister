<?php

/**
 * SchemaOrgMarker: an x-schema-org marker expanded to schema.org IRIs.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\JsonLd
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/cross-app-semantic-references/specs/semantic-schema-references/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\JsonLd;

use OCA\OpenRegister\Service\JsonLd\SchemaOrgMarker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * CURIEs expand, absolute IRIs pass through, everything else is dropped.
 */
#[CoversClass(\OCA\OpenRegister\Service\JsonLd\SchemaOrgMarker::class)]
#[UsesClass(\OCA\OpenRegister\Service\JsonLd\AbsoluteIri::class)]
final class SchemaOrgMarkerTest extends TestCase {

	/**
	 * No marker expands to nothing; one CURIE to one IRI.
	 *
	 * @return void
	 */
	public function testSingleValues(): void {
		$this->assertSame([], SchemaOrgMarker::expand(marker: null));
		$this->assertSame(['https://schema.org/Organization'], SchemaOrgMarker::expand(marker: 'schema:Organization'));
		$this->assertSame(['https://example.org/Thing'], SchemaOrgMarker::expand(marker: 'https://example.org/Thing'));
	}//end testSingleValues()

	/**
	 * A list keeps its order and drops what does not expand.
	 *
	 * @return void
	 */
	public function testListDropsWhatDoesNotExpand(): void {
		$expanded = SchemaOrgMarker::expand(marker: ['schema:Person', 'schema:', '', 42, 'Organization', 'https://example.org/Agent']);

		$this->assertSame(['https://schema.org/Person', 'https://example.org/Agent'], $expanded);
	}//end testListDropsWhatDoesNotExpand()

	/**
	 * Entries that are not strings are dropped whatever their type, and a `schema:` CURIE
	 * expands to schema.org even though it would also pass as an absolute IRI.
	 *
	 * @return void
	 */
	public function testNonStringEntriesAreDroppedAndCuriesWin(): void {
		$expanded = SchemaOrgMarker::expand(marker: [null, true, 1.5, ['schema:Thing'], 'schema:Thing']);

		$this->assertSame(expected: ['https://schema.org/Thing'], actual: $expanded);
	}//end testNonStringEntriesAreDroppedAndCuriesWin()
}//end class
