<?php

/**
 * The role interfaces ObjectTablesInterface extends.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTableCatalogueInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTableColumnsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTableLifecycleInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTablesInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole object-tables port: every role is extended, every method is declared once.
 */
final class ObjectTablesRolesTest extends TestCase {

	private const ROLES = [
		ObjectTableLifecycleInterface::class,
		ObjectTableCatalogueInterface::class,
		ObjectTableColumnsInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheMapperStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(ObjectTablesInterface::class));
			$this->assertContains($role, class_implements(MagicMapper::class));
		}

		$this->assertContains(ObjectTablesInterface::class, class_implements(MagicMapperInterface::class));
		$this->assertSame('openregister_table_', MagicMapperInterface::TABLE_PREFIX);
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertCount(15, $declared);
		$this->assertSame($declared, array_values(array_unique($declared)));
	}
}
