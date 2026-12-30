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

		$this->assertSame(['name' => ['type' => 'string']], $result);
		$this->assertSame('properties.name.readOnly', $cleaner->warnings[0]['path']);
		$this->assertSame('keyword_dropped', $cleaner->warnings[0]['code']);
	}

	public function testATopLevelRequiredNameBecomesAFlag(): void {
		$result = (new PropertyCleaner())->all(['a' => ['type' => 'string'], 'b' => ['type' => 'string']], ['a']);

		$this->assertTrue($result['a']['required']);
		$this->assertArrayNotHasKey('required', $result['b']);
	}

	public function testANestedRequiredListBecomesAFlagPerChild(): void {
		$property = ['type' => 'object', 'required' => ['x'], 'properties' => ['x' => ['type' => 'string'], 'y' => ['type' => 'string']]];

		$result = (new PropertyCleaner())->all(['contact' => $property], ['contact']);

		$this->assertTrue($result['contact']['required']);
		$this->assertTrue($result['contact']['properties']['x']['required']);
		$this->assertArrayNotHasKey('required', $result['contact']['properties']['y']);
	}

	public function testItemsAreCleanedAndReportedUnderTheirPath(): void {
		$cleaner = new PropertyCleaner();

		$result = $cleaner->all(['list' => ['type' => 'array', 'items' => ['type' => 'object', 'xml' => ['name' => 'i'], 'required' => ['q'], 'properties' => ['q' => ['type' => 'string']]]]], []);

		$this->assertArrayNotHasKey('xml', $result['list']['items']);
		$this->assertTrue($result['list']['items']['properties']['q']['required']);
		$this->assertSame('properties.list.items.xml', $cleaner->warnings[0]['path']);
	}
}
