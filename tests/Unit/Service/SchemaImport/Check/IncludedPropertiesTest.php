<?php

/**
 * Unit test for the property selection of a schema reimport.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check;

use OCA\OpenRegister\Service\SchemaImport\Check\IncludedProperties;
use OCA\OpenRegister\Service\SchemaImport\Check\ReimportRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A source without an `include` list takes every property. With one, the reimport takes the
 * listed properties plus the ones the request adds, once each, and names the rest as excluded.
 */
#[CoversClass(IncludedProperties::class)]
#[UsesClass(ReimportRequest::class)]
class IncludedPropertiesTest extends TestCase {

	/**
	 * Upstream properties used by every case.
	 *
	 * @var array<string, array<string, string>>
	 */
	private const PROPERTIES = [
		'naam'     => ['type' => 'string'],
		'adres'    => ['type' => 'string'],
		'telefoon' => ['type' => 'string'],
		'email'    => ['type' => 'string'],
	];

	/**
	 * Without an include list every property is taken and nothing is excluded.
	 *
	 * @return void
	 */
	public function testWithoutIncludeListEverythingIsTaken(): void {
		$included = new IncludedProperties(importSource: [], request: new ReimportRequest(params: ['addProperties' => ['email']]));

		$this->assertSame([], $included->names);
		$this->assertSame(self::PROPERTIES, $included->taken(properties: self::PROPERTIES));
		$this->assertSame([], $included->excluded(properties: self::PROPERTIES));
	}//end testWithoutIncludeListEverythingIsTaken()

	/**
	 * An include list takes only the listed properties, in upstream order, and excludes the rest.
	 *
	 * @return void
	 */
	public function testIncludeListTakesOnlyListedProperties(): void {
		$included = new IncludedProperties(importSource: ['include' => ['adres', 'naam']], request: new ReimportRequest(params: []));

		$this->assertSame(['adres', 'naam'], $included->names);
		$this->assertSame(
			['naam' => ['type' => 'string'], 'adres' => ['type' => 'string']],
			$included->taken(properties: self::PROPERTIES)
		);
		$this->assertSame(['telefoon', 'email'], $included->excluded(properties: self::PROPERTIES));
	}//end testIncludeListTakesOnlyListedProperties()

	/**
	 * Properties the request adds join the include list once, and non-string entries are dropped.
	 *
	 * @return void
	 */
	public function testAddedPropertiesJoinTheListOnce(): void {
		$included = new IncludedProperties(
			importSource: ['include' => ['naam', 42, 'naam']],
			request: new ReimportRequest(params: ['addProperties' => ['email', 'naam']])
		);

		$this->assertSame(['naam', 'email'], $included->names);
		$this->assertSame(['naam', 'email'], array_keys($included->taken(properties: self::PROPERTIES)));
		$this->assertSame(['adres', 'telefoon'], $included->excluded(properties: self::PROPERTIES));
	}//end testAddedPropertiesJoinTheListOnce()

	/**
	 * A numeric property name is reported as a string when it is excluded.
	 *
	 * @return void
	 */
	public function testExcludedNamesAreStrings(): void {
		$included = new IncludedProperties(importSource: ['include' => ['naam']], request: new ReimportRequest(params: []));

		$this->assertSame(['1'], $included->excluded(properties: ['naam' => [], 1 => []]));
	}//end testExcludedNamesAreStrings()
}//end class
