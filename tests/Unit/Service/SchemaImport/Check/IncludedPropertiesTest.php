<?php

/**
 * Unit tests for IncludedProperties: which source properties a re-import takes, and which it leaves out.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check;

use OCA\OpenRegister\Service\SchemaImport\Check\IncludedProperties;
use OCA\OpenRegister\Service\SchemaImport\Check\ReimportRequest;
use PHPUnit\Framework\TestCase;

/**
 * The include list, its widening by addProperties, and taken()/excluded().
 */
class IncludedPropertiesTest extends TestCase {

	/**
	 * The source's properties every case filters.
	 *
	 * @var array<string, array<string, string>>
	 */
	private const PROPERTIES = [
		'name'  => ['type' => 'string'],
		'email' => ['type' => 'string'],
		'phone' => ['type' => 'string'],
	];

	/**
	 * Without an include list every property is taken and none is excluded, and addProperties does not create a list.
	 *
	 * @return void
	 */
	public function testNoIncludeListTakesEverything(): void {
		$included = new IncludedProperties(importSource: [], request: new ReimportRequest(params: ['addProperties' => ['phone']]));

		$this->assertSame(expected: [], actual: $included->names);
		$this->assertSame(expected: self::PROPERTIES, actual: $included->taken(properties: self::PROPERTIES));
		$this->assertSame(expected: [], actual: $included->excluded(properties: self::PROPERTIES));
	}//end testNoIncludeListTakesEverything()

	/**
	 * An include list takes only its names; the rest is excluded by name.
	 *
	 * @return void
	 */
	public function testIncludeListNarrows(): void {
		$included = new IncludedProperties(importSource: ['include' => ['name', 'missing']], request: new ReimportRequest(params: []));

		$this->assertSame(expected: ['name', 'missing'], actual: $included->names);
		$this->assertSame(expected: ['name' => ['type' => 'string']], actual: $included->taken(properties: self::PROPERTIES));
		$this->assertSame(expected: ['email', 'phone'], actual: $included->excluded(properties: self::PROPERTIES));
	}//end testIncludeListNarrows()

	/**
	 * addProperties widens an existing include list once, and non-string entries are dropped.
	 *
	 * @return void
	 */
	public function testAddPropertiesWidensTheList(): void {
		$source   = ['include' => ['name', 7, null, 'email']];
		$included = new IncludedProperties(importSource: $source, request: new ReimportRequest(params: ['addProperties' => ['phone', 'name']]));

		$this->assertSame(expected: ['name', 'email', 'phone'], actual: $included->names);
		$this->assertSame(expected: self::PROPERTIES, actual: $included->taken(properties: self::PROPERTIES));
		$this->assertSame(expected: [], actual: $included->excluded(properties: self::PROPERTIES));
	}//end testAddPropertiesWidensTheList()

	/**
	 * Numeric property keys are reported as strings.
	 *
	 * @return void
	 */
	public function testExcludedNamesAreStrings(): void {
		$included = new IncludedProperties(importSource: ['include' => ['name']], request: new ReimportRequest(params: []));

		$this->assertSame(expected: ['0'], actual: $included->excluded(properties: ['name' => [], 0 => []]));
	}//end testExcludedNamesAreStrings()

}//end class
