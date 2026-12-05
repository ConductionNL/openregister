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

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

use OCA\OpenRegister\Db\Schema\PropertyAuthorization;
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

		$this->assertTrue(condition: $authorization->hasAny(properties: self::PROPERTIES));
		$this->assertTrue(condition: $authorization->hasAny(properties: ['salaris' => ['scope' => 'hr']]));
		$this->assertFalse(condition: $authorization->hasAny(properties: ['leeg' => ['authorization' => []], 'spaties' => ['scope' => ' ']]));
		$this->assertFalse(condition: $authorization->hasAny(properties: ['scope' => ['scope' => 12]]));
		$this->assertFalse(condition: $authorization->hasAny(properties: []));
		$this->assertFalse(condition: $authorization->hasAny(properties: null));
	}//end testHasAnyWhenOnePropertyCarriesABlockOrScope()

	/**
	 * A written block is answered as written, and wins over a scope.
	 *
	 * @return void
	 */
	public function testAWrittenBlockWins(): void {
		$authorization = new PropertyAuthorization();

		$this->assertSame(
			expected: ['read' => ['privacy'], 'update' => ['privacy']],
			actual: $authorization->forProperty(properties: self::PROPERTIES, propertyName: 'bsn')
		);
		$this->assertSame(expected: ['read' => ['admin']], actual: $authorization->forProperty(properties: self::PROPERTIES, propertyName: 'beide'));
	}//end testAWrittenBlockWins()

	/**
	 * A scope compiles into read and update for the trimmed group.
	 *
	 * @return void
	 */
	public function testAScopeCompilesIntoReadAndUpdate(): void {
		$this->assertSame(
			expected: ['read' => ['hr'], 'update' => ['hr']],
			actual: (new PropertyAuthorization())->forProperty(properties: self::PROPERTIES, propertyName: 'salaris')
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
			$this->assertNull(actual: $authorization->forProperty(properties: self::PROPERTIES, propertyName: $name), message: $name);
		}

		$this->assertNull(actual: $authorization->forProperty(properties: null, propertyName: 'bsn'));
	}//end testAnUnprotectedPropertyHasNone()

	/**
	 * All lists only the protected properties, each with its effective block, in declared order.
	 *
	 * @return void
	 */
	public function testAllListsTheProtectedProperties(): void {
		$all = (new PropertyAuthorization())->all(properties: self::PROPERTIES);

		$this->assertSame(expected: ['bsn', 'salaris', 'beide'], actual: array_keys($all));
		$this->assertSame(expected: ['read' => ['hr'], 'update' => ['hr']], actual: $all['salaris']);
		$this->assertSame(expected: ['read' => ['admin']], actual: $all['beide']);
		$this->assertSame(expected: [], actual: (new PropertyAuthorization())->all(properties: null));
	}//end testAllListsTheProtectedProperties()
}//end class
