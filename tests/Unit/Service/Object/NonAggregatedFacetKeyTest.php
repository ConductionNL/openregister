<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\NonAggregatedFacetKey;
use PHPUnit\Framework\TestCase;

/**
 * NonAggregatedFacetKey names the key a facet that is not aggregated is listed under.
 */
final class NonAggregatedFacetKeyTest extends TestCase {

	public function testATitleBecomesASnakeCaseKey(): void {
		$key = new NonAggregatedFacetKey(fieldName: 'status', schemaId: 7);

		$this->assertSame('case_status', $key->under(facetConfig: ['title' => 'Case Status']));
		$this->assertSame('case_status', $key->under(facetConfig: ['title' => 'caseStatus']));
	}//end testATitleBecomesASnakeCaseKey()

	public function testCharactersOutsideLettersDigitsAndUnderscoreAreDropped(): void {
		$key = new NonAggregatedFacetKey(fieldName: 'status', schemaId: 7);

		$this->assertSame('status_2026', $key->under(facetConfig: ['title' => 'Status (2026)!']));
	}//end testCharactersOutsideLettersDigitsAndUnderscoreAreDropped()

	public function testWithoutATitleTheFieldAndSchemaNameTheKey(): void {
		$key = new NonAggregatedFacetKey(fieldName: 'status', schemaId: 7);

		$this->assertSame('status_schema_7', $key->under(facetConfig: []));
		$this->assertSame('status_schema_7', $key->under(facetConfig: ['title' => '']));
	}//end testWithoutATitleTheFieldAndSchemaNameTheKey()
}//end class
