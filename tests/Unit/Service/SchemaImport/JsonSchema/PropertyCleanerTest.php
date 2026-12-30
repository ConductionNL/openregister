<?php

/**
 * The property cleaner: dropped keywords are reported, nested required lists become flags.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\JsonSchema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\JsonSchema;

use OCA\OpenRegister\Service\SchemaImport\JsonSchema\PropertyCleaner;
use PHPUnit\Framework\TestCase;

/**
 * Nothing is dropped without a report entry, and a nested required list keeps its meaning.
 */
class PropertyCleanerTest extends TestCase {

	public function testADroppedKeywordIsRemovedAndListedWithItsPath(): void {
		$cleaner = new PropertyCleaner();

		$result = $cleaner->all(['name' => ['type' => 'string', 'readOnly' => true]], []);

		$this->assertSame(expected: ['name' => ['type' => 'string']], actual: $result);
		$this->assertSame(expected: 'properties.name.readOnly', actual: $cleaner->warnings[0]['path']);
		$this->assertSame(expected: 'keyword_dropped', actual: $cleaner->warnings[0]['code']);
	}

	public function testATopLevelRequiredNameBecomesAFlag(): void {
		$result = (new PropertyCleaner())->all(['a' => ['type' => 'string'], 'b' => ['type' => 'string']], ['a']);

		$this->assertTrue(condition: $result['a']['required']);
		$this->assertArrayNotHasKey(key: 'required', array: $result['b']);
	}

	public function testANestedRequiredListBecomesAFlagPerChild(): void {
		$property = ['type' => 'object', 'required' => ['x'], 'properties' => ['x' => ['type' => 'string'], 'y' => ['type' => 'string']]];

		$result = (new PropertyCleaner())->all(['contact' => $property], ['contact']);

		$this->assertTrue(condition: $result['contact']['required']);
		$this->assertTrue(condition: $result['contact']['properties']['x']['required']);
		$this->assertArrayNotHasKey(key: 'required', array: $result['contact']['properties']['y']);
	}

	public function testItemsAreCleanedAndReportedUnderTheirPath(): void {
		$cleaner = new PropertyCleaner();

		$result = $cleaner->all(['list' => ['type' => 'array', 'items' => ['type' => 'object', 'xml' => ['name' => 'i'], 'required' => ['q'], 'properties' => ['q' => ['type' => 'string']]]]], []);

		$this->assertArrayNotHasKey(key: 'xml', array: $result['list']['items']);
		$this->assertTrue(condition: $result['list']['items']['properties']['q']['required']);
		$this->assertSame(expected: 'properties.list.items.xml', actual: $cleaner->warnings[0]['path']);
	}
}
