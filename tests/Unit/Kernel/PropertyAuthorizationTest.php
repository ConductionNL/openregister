<?php

/**
 * Which properties carry an authorization block, written out or compiled from a scope.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel;

use OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for PropertyAuthorization.
 */
class PropertyAuthorizationTest extends TestCase {

	/**
	 * Properties with a written block, a scope, both, an empty block, a blank scope and none.
	 *
	 * @var array<string, mixed>
	 */
	private const PROPERTIES = [
		'bsn' => ['type' => 'string', 'authorization' => ['read' => ['privacy'], 'update' => ['privacy']]],
		'salaris' => ['type' => 'number', 'scope' => ' hr '],
		'beide' => ['type' => 'string', 'authorization' => ['read' => ['admin']], 'scope' => 'hr'],
		'leeg' => ['type' => 'string', 'authorization' => []],
		'spaties' => ['type' => 'string', 'scope' => '   '],
		'naam' => ['type' => 'string'],
		'kapot' => 'not a property',
	];

	/**
	 * A schema has authorization when any property carries a block or a non-blank scope.
	 *
	 * @return void
	 */
	public function testHasAnyWhenOnePropertyCarriesABlockOrScope(): void {
		$authorization = new PropertyAuthorization();

		$this->assertTrue($authorization->hasAny(properties: self::PROPERTIES));
		$this->assertTrue($authorization->hasAny(properties: ['salaris' => ['scope' => 'hr']]));
		$this->assertFalse($authorization->hasAny(properties: ['leeg' => ['authorization' => []], 'spaties' => ['scope' => ' ']]));
		$this->assertFalse($authorization->hasAny(properties: ['scope' => ['scope' => 12]]));
		$this->assertFalse($authorization->hasAny(properties: []));
		$this->assertFalse($authorization->hasAny(properties: null));
	}//end testHasAnyWhenOnePropertyCarriesABlockOrScope()

	/**
	 * A written block is answered as written, and wins over a scope.
	 *
	 * @return void
	 */
	public function testAWrittenBlockWins(): void {
		$authorization = new PropertyAuthorization();

		$this->assertSame(
			['read' => ['privacy'], 'update' => ['privacy']],
			$authorization->forProperty(properties: self::PROPERTIES, propertyName: 'bsn')
		);
		$this->assertSame(['read' => ['admin']], $authorization->forProperty(properties: self::PROPERTIES, propertyName: 'beide'));
	}//end testAWrittenBlockWins()

	/**
	 * A scope compiles into read and update for the trimmed group.
	 *
	 * @return void
	 */
	public function testAScopeCompilesIntoReadAndUpdate(): void {
		$this->assertSame(
			['read' => ['hr'], 'update' => ['hr']],
			(new PropertyAuthorization())->forProperty(properties: self::PROPERTIES, propertyName: 'salaris')
		);
	}//end testAScopeCompilesIntoReadAndUpdate()

	/**
	 * An unprotected, unknown or malformed property has no authorization.
	 *
	 * @return void
	 */
	public function testAnUnprotectedPropertyHasNone(): void {
		$authorization = new PropertyAuthorization();

		foreach (['leeg', 'spaties', 'naam', 'kapot', 'onbekend'] as $name) {
			$this->assertNull($authorization->forProperty(properties: self::PROPERTIES, propertyName: $name), $name);
		}

		$this->assertNull($authorization->forProperty(properties: null, propertyName: 'bsn'));
	}//end testAnUnprotectedPropertyHasNone()

	/**
	 * All lists only the protected properties, each with its effective block, in declared order.
	 *
	 * @return void
	 */
	public function testAllListsTheProtectedProperties(): void {
		$all = (new PropertyAuthorization())->all(properties: self::PROPERTIES);

		$this->assertSame(['bsn', 'salaris', 'beide'], array_keys($all));
		$this->assertSame(['read' => ['hr'], 'update' => ['hr']], $all['salaris']);
		$this->assertSame(['read' => ['admin']], $all['beide']);
		$this->assertSame([], (new PropertyAuthorization())->all(properties: null));
	}//end testAllListsTheProtectedProperties()
}//end class
