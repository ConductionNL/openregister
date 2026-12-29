<?php

/**
 * FacetListingDefinitionsTest: the metadata facet definitions are read from their JSON file.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\FacetListing;
use PHPUnit\Framework\TestCase;

/**
 * The definitions FacetListing::METADATA_DEFINITIONS held, now in facet-metadata-definitions.json.
 */
class FacetListingDefinitionsTest extends TestCase {

	/**
	 * The definitions equal the constant they replaced, field for field and in order.
	 *
	 * @return void
	 */
	public function testTheDefinitionsEqualTheConstantTheyReplaced(): void {
		$definitions = FacetListing::definitions();

		$this->assertCount(expectedCount: 6, haystack: $definitions);
		$hash = hash(algo: 'sha256', data: json_encode(value: $definitions, flags: JSON_THROW_ON_ERROR));
		$this->assertSame(expected: 'b602dfcad9c77798a5a82fd66fd487f17552fa12ddede0009fb11d1388901577', actual: $hash);
	}//end testTheDefinitionsEqualTheConstantTheyReplaced()

	/**
	 * Every definition has the six fields and an index field named after its own field.
	 *
	 * @return void
	 */
	public function testEveryDefinitionIsComplete(): void {
		$fields = ['title', 'description', 'data_type', 'index_field', 'index_type', 'enabled'];
		foreach (FacetListing::definitions() as $field => $definition) {
			$this->assertSame(expected: $fields, actual: array_keys($definition), message: $field);
			$this->assertSame(expected: 'self_' . $field, actual: $definition['index_field']);
			$this->assertIsBool(actual: $definition['enabled']);
		}
	}//end testEveryDefinitionIsComplete()
}//end class
