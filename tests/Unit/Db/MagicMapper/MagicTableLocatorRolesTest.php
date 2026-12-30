<?php

/**
 * The role interfaces MagicTableLocatorInterface extends.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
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

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicTableLocatorInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicTableMappingInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicTablePresenceInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaPairsInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole MagicTableLocatorInterface role: every role is extended, every method is declared once.
 */
final class MagicTableLocatorRolesTest extends TestCase {

	private const ROLES = [
		MagicTablePresenceInterface::class,
		MagicTableMappingInterface::class,
		RegisterSchemaPairsInterface::class,
	];

	public function testTheLocatorExtendsEveryRoleAndTheMapperStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(MagicTableLocatorInterface::class));
			$this->assertContains($role, class_implements(MagicMapperInterface::class));
			$this->assertContains($role, class_implements(MagicMapper::class));
		}

		$this->assertContains(MagicTableLocatorInterface::class, class_implements(MagicMapper::class));
	}

	public function testTheLocatorKeepsItsThirteenMethods(): void {
		$names = array_map(static fn ($method) => $method->getName(), (new ReflectionClass(MagicTableLocatorInterface::class))->getMethods());

		$this->assertCount(13, array_unique($names));
	}

	public function testTheTwoNewRolesShareNoMethod(): void {
		$presence = array_map(static fn ($method) => $method->getName(), (new ReflectionClass(MagicTablePresenceInterface::class))->getMethods());
		$mapping  = array_map(static fn ($method) => $method->getName(), (new ReflectionClass(MagicTableMappingInterface::class))->getMethods());

		$this->assertCount(7, $presence);
		$this->assertCount(6, $mapping);
		$this->assertSame([], array_intersect($presence, $mapping));
	}
}
