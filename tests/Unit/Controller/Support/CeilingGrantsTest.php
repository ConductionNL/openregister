<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\CeilingGrants;
use OCA\OpenRegister\Controller\Support\RoleGain;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The grants a register edit adds, and one role's gain, as the grant ceiling judges them.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\CeilingGrants::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\RoleGain::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class CeilingGrantsTest extends TestCase {

	/**
	 * Every action on every schema becomes one right, schema by schema.
	 *
	 * @return void
	 */
	public function testRightsAreEveryActionOnEverySchema(): void {
		$first  = self::schema(slug: 'meldingen');
		$second = self::schema(slug: 'zaken');

		$rights = (new CeilingGrants(actions: ['read', 'update'], schemas: [$first, $second]))->rights();

		$this->assertSame(
			[['meldingen', 'read'], ['meldingen', 'update'], ['zaken', 'read'], ['zaken', 'update']],
			array_map(static fn ($right): array => [$right->schema->getSlug(), $right->action], $rights)
		);
		$this->assertNull($rights[0]->register);
	}//end testRightsAreEveryActionOnEverySchema()

	/**
	 * Without schemas there is nothing to grant on.
	 *
	 * @return void
	 */
	public function testNoSchemasGiveNoRights(): void {
		$this->assertSame([], (new CeilingGrants(actions: ['read'], schemas: []))->rights());
	}//end testNoSchemasGiveNoRights()

	/**
	 * A refusal without the ceiling names every action on the register as a whole.
	 *
	 * @return void
	 */
	public function testExcessNamesEveryActionOnTheRegister(): void {
		$register = new Register();
		$register->setSlug('publicaties');

		$this->assertSame(
			[
				['register' => 'publicaties', 'schema' => null, 'action' => 'create'],
				['register' => 'publicaties', 'schema' => null, 'action' => 'delete'],
			],
			(new CeilingGrants(actions: ['create', 'delete'], schemas: []))->excessOn(register: $register)
		);
	}//end testExcessNamesEveryActionOnTheRegister()

	/**
	 * A role's gain on some schemas carries its actions onto exactly those schemas.
	 *
	 * @return void
	 */
	public function testARoleGainOnSchemasIsItsActionsThere(): void {
		$schema = self::schema(slug: 'zaken');
		$gain   = new RoleGain(role: 'editor', actions: ['update']);

		$grants = $gain->onSchemas(schemas: [$schema]);

		$this->assertSame('editor', $gain->role);
		$this->assertSame(['update'], $grants->actions);
		$this->assertSame([$schema], $grants->schemas);
	}//end testARoleGainOnSchemasIsItsActionsThere()

	/**
	 * A schema with a slug.
	 *
	 * @param string $slug The slug.
	 *
	 * @return Schema The schema.
	 */
	private static function schema(string $slug): Schema {
		$schema = new Schema();
		$schema->setSlug($slug);

		return $schema;
	}//end schema()
}//end class
