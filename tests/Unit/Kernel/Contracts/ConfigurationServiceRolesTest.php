<?php

/**
 * The role interfaces ConfigurationServiceInterface extends.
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

use OCA\OpenRegister\Service\Config\ConfigurationImportsInterface;
use OCA\OpenRegister\Service\Config\ConfigurationRemoteInterface;
use OCA\OpenRegister\Service\Config\ConfigurationSourcesInterface;
use OCA\OpenRegister\Service\Config\ConfiguredAppVersionsInterface;
use OCA\OpenRegister\Service\ConfigurationService;
use OCA\OpenRegister\Service\ConfigurationServiceInterface;
use OCA\OpenRegister\Service\ConfigurationTransferInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole ConfigurationServiceInterface port: every role is extended, every method is declared once.
 */
final class ConfigurationServiceRolesTest extends TestCase {

	private const ROLES = [
		ConfigurationTransferInterface::class,
		ConfigurationImportsInterface::class,
		ConfigurationRemoteInterface::class,
		ConfiguredAppVersionsInterface::class,
		ConfigurationSourcesInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheImplementationStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(ConfigurationServiceInterface::class));
			$this->assertContains($role, class_implements(ConfigurationService::class));
		}

		$this->assertContains(ConfigurationServiceInterface::class, class_implements(ConfigurationService::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertCount(20, $declared);
		$this->assertSame($declared, array_values(array_unique($declared)));
		$this->assertCount(20, (new ReflectionClass(ConfigurationServiceInterface::class))->getMethods());
	}
}
