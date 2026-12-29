<?php

/**
 * The keyword tables ValidateObject reads from validation-keywords.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\ValidateObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Pins validation-keywords.json: the metadata keywords stripped before
 * validation, and the JSON Schema type each custom type validates as.
 */
class ValidationKeywordsFileTest extends TestCase {

	/**
	 * The decoded file.
	 *
	 * @return array<string, array<int|string, mixed>>
	 */
	private function tables(): array {
		$file = dirname((new ReflectionClass(ValidateObject::class))->getFileName()) . '/validation-keywords.json';

		return json_decode((string) file_get_contents($file), true, 4, JSON_THROW_ON_ERROR);
	}//end tables()

	/**
	 * The sixteen metadata keywords, none of them a JSON Schema keyword the validator needs.
	 *
	 * @return void
	 */
	public function testMetadataKeywords(): void {
		$keywords = $this->tables()['metadataKeywords'];

		$this->assertCount(expectedCount: 16, haystack: $keywords);
		$this->assertSame(expected: array_values(array_unique($keywords)), actual: $keywords);
		$this->assertSame(expected: [], actual: array_intersect($keywords, ['type', 'properties', 'items', 'required', 'format', 'enum']));
		$this->assertContains(needle: 'cascadeDelete', haystack: $keywords);
		$this->assertContains(needle: 'calculation', haystack: $keywords);
	}//end testMetadataKeywords()

	/**
	 * Each custom type maps onto JSON Schema's own types only.
	 *
	 * @return void
	 */
	public function testCustomTypesMapOntoJsonSchemaTypes(): void {
		$types = $this->tables()['customTypes'];
		$jsonSchema = ['string', 'number', 'integer', 'boolean', 'array', 'object', 'null'];

		$this->assertCount(expectedCount: 12, haystack: $types);
		$this->assertSame(expected: ['integer', 'string', 'null'], actual: $types['file']);
		$this->assertSame(expected: 'object', actual: $types['calendar-range']);
		$this->assertSame(expected: ['string', 'object'], actual: $types['image-url']);
		foreach ($types as $target) {
			$this->assertSame(expected: [], actual: array_diff((array) $target, $jsonSchema));
		}
	}//end testCustomTypesMapOntoJsonSchemaTypes()
}//end class
