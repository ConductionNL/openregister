<?php

/**
 * DeclaredActionsTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\Schema\DeclaredActions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The actions a configuration declares are the named, described entries of x-openregister-action that are neither a
 * canonical verb nor a control key.
 */
#[CoversClass(\OCA\OpenRegister\Db\Schema\DeclaredActions::class)]
class DeclaredActionsTest extends TestCase {

	/**
	 * A described action.
	 *
	 * @param string $name The name.
	 *
	 * @return array{name: string, description: string}
	 */
	private static function action(string $name): array {
		return ['name' => $name, 'description' => 'Does ' . $name . '.'];
	}//end action()

	public function testNamedDescribedActionsAreDeclaredInOrder(): void {
		$configuration = ['x-openregister-action' => ['approve' => self::action('Approve'), 'archive' => self::action('Archive')]];

		$this->assertSame(['approve', 'archive'], (new DeclaredActions())->names($configuration));
	}//end testNamedDescribedActionsAreDeclaredInOrder()

	public function testAnEntryWithoutANameOrDescriptionIsNotDeclared(): void {
		$configuration = [
			'x-openregister-action' => [
				'approve' => ['name' => 'Approve'],
				'archive' => ['description' => 'Archives.'],
				'close'   => 'yes',
				'publish' => self::action('Publish'),
			],
		];

		$this->assertSame(['publish'], (new DeclaredActions())->names($configuration));
	}//end testAnEntryWithoutANameOrDescriptionIsNotDeclared()

	public function testCanonicalVerbsControlKeysAndListEntriesAreNotDeclared(): void {
		$configuration = [
			'x-openregister-action' => [
				'read'    => self::action('Read'),
				'delete'  => self::action('Delete'),
				'roles'   => self::action('Roles'),
				'public'  => self::action('Public'),
				0         => self::action('Numbered'),
				''        => self::action('Empty'),
				'approve' => self::action('Approve'),
			],
		];

		$this->assertSame(['approve'], (new DeclaredActions())->names($configuration));
	}//end testCanonicalVerbsControlKeysAndListEntriesAreNotDeclared()

	public function testAConfigurationWithoutActionsDeclaresNone(): void {
		$actions = new DeclaredActions();

		$this->assertSame([], $actions->names(null));
		$this->assertSame([], $actions->names('x-openregister-action'));
		$this->assertSame([], $actions->names([]));
		$this->assertSame([], $actions->names(['x-openregister-action' => 'approve']));
	}//end testAConfigurationWithoutActionsDeclaresNone()
}//end class
