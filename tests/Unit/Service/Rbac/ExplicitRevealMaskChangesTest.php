<?php

/**
 * Direct test of how the changes in a history entry are masked for explicit-reveal properties.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Rbac\ExplicitReveal;
use PHPUnit\Framework\TestCase;

/**
 * Pins ExplicitReveal::isExplicitRules(), isExplicit() and maskChanges().
 */
class ExplicitRevealMaskChangesTest extends TestCase {

	/**
	 * A schema with one explicit-reveal property (`bsn`) and one ordinary one (`name`).
	 *
	 * @return Schema The schema.
	 */
	private static function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties([
			'bsn' => ['type' => 'string', 'authorization' => ['reveal' => 'explicit']],
			'name' => ['type' => 'string', 'authorization' => ['reveal' => 'always']],
			'note' => ['type' => 'string'],
		]);

		return $schema;
	}//end schema()

	/**
	 * Only `reveal: explicit` in an authorization block is explicit.
	 *
	 * @return void
	 */
	public function testIsExplicit(): void {
		$this->assertTrue(ExplicitReveal::isExplicitRules(rules: ['reveal' => 'explicit']));
		$this->assertFalse(ExplicitReveal::isExplicitRules(rules: ['reveal' => 'Explicit']));
		$this->assertFalse(ExplicitReveal::isExplicitRules(rules: ['reveal' => true]));
		$this->assertFalse(ExplicitReveal::isExplicitRules(rules: []));
		$this->assertFalse(ExplicitReveal::isExplicitRules(rules: 'explicit'));
		$this->assertFalse(ExplicitReveal::isExplicitRules(rules: null));

		$this->assertTrue(ExplicitReveal::isExplicit(definition: ['authorization' => ['reveal' => 'explicit']]));
		$this->assertFalse(ExplicitReveal::isExplicit(definition: ['reveal' => 'explicit']));
		$this->assertFalse(ExplicitReveal::isExplicit(definition: 'explicit'));
	}//end testIsExplicit()

	/**
	 * Old and new values of an explicit property are masked; other properties are left alone.
	 *
	 * @return void
	 */
	public function testDiffsOfExplicitPropertiesAreMasked(): void {
		$masked = ExplicitReveal::maskChanges(
			schema: self::schema(),
			changed: [
				'bsn' => ['old' => '123456782', 'new' => '987654321'],
				'name' => ['old' => 'Jansen', 'new' => 'de Vries'],
				'note' => 'plain',
			]
		);

		$this->assertSame(
			[
				'bsn' => ['old' => '*****6782', 'new' => '*****4321'],
				'name' => ['old' => 'Jansen', 'new' => 'de Vries'],
				'note' => 'plain',
			],
			$masked
		);
	}//end testDiffsOfExplicitPropertiesAreMasked()

	/**
	 * A one-sided diff keeps its null side; a plain value and a nested value are masked whole.
	 *
	 * @return void
	 */
	public function testShapesOfAChange(): void {
		$schema = self::schema();

		$this->assertSame(['bsn' => ['old' => null, 'new' => '*****6782']], ExplicitReveal::maskChanges(schema: $schema, changed: ['bsn' => ['old' => null, 'new' => '123456782']]));
		$this->assertSame(['bsn' => ['new' => '*****6782']], ExplicitReveal::maskChanges(schema: $schema, changed: ['bsn' => ['new' => '123456782']]));
		$this->assertSame(['bsn' => '*****6782'], ExplicitReveal::maskChanges(schema: $schema, changed: ['bsn' => '123456782']));
		$this->assertSame(['bsn' => '*****'], ExplicitReveal::maskChanges(schema: $schema, changed: ['bsn' => ['nested' => '123456782']]));
		$this->assertSame(['bsn' => ['old' => '*****', 'new' => '*****']], ExplicitReveal::maskChanges(schema: $schema, changed: ['bsn' => ['old' => ['a'], 'new' => '1234']]));
		$this->assertSame(['bsn' => null], ExplicitReveal::maskChanges(schema: $schema, changed: ['bsn' => null]));
	}//end testShapesOfAChange()

	/**
	 * Without a schema, or when no explicit property changed, nothing is masked.
	 *
	 * @return void
	 */
	public function testNothingToMask(): void {
		$changed = ['bsn' => ['old' => '123456782', 'new' => '987654321']];
		$this->assertSame($changed, ExplicitReveal::maskChanges(schema: null, changed: $changed));
		$this->assertSame(['name' => 'x'], ExplicitReveal::maskChanges(schema: self::schema(), changed: ['name' => 'x']));
		$this->assertSame([], ExplicitReveal::maskChanges(schema: self::schema(), changed: []));
	}//end testNothingToMask()
}//end class
