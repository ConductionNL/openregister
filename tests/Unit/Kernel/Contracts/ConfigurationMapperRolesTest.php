<?php

/**
 * The role interfaces ConfigurationMapperInterface extends.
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

use OCA\OpenRegister\Db\ConfigurationMapper;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Db\Configuration\ConfigurationFinderInterface;
use OCA\OpenRegister\Db\Configuration\ConfigurationListingInterface;
use OCA\OpenRegister\Db\Configuration\ConfigurationSyncInterface;
use OCA\OpenRegister\Db\Configuration\ConfigurationWriterInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole ConfigurationMapperInterface port: every role is extended, every method is declared once.
 */
final class ConfigurationMapperRolesTest extends TestCase {

	private const ROLES = [
		ConfigurationFinderInterface::class,
		ConfigurationListingInterface::class,
		ConfigurationWriterInterface::class,
		ConfigurationSyncInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheImplementationStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(ConfigurationMapperInterface::class));
			$this->assertContains($role, class_implements(ConfigurationMapper::class));
		}

		$this->assertContains(ConfigurationMapperInterface::class, class_implements(ConfigurationMapper::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertCount(14, $declared);
		$this->assertSame($declared, array_values(array_unique($declared)));
		$this->assertCount(14, (new ReflectionClass(ConfigurationMapperInterface::class))->getMethods());
	}
}
