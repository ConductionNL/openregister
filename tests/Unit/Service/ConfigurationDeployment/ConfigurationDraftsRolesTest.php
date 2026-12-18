<?php

/**
 * The role interfaces ConfigurationDraftsInterface extends.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ConfigurationDeployment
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

namespace OCA\OpenRegister\Tests\Unit\Service\ConfigurationDeployment;

use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationDraftService;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationDraftSetsInterface;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationDraftValuesInterface;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationDraftsInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole ConfigurationDraftsInterface contract: every role is extended, every method is declared once.
 */
final class ConfigurationDraftsRolesTest extends TestCase {

	private const ROLES = [
		ConfigurationDraftSetsInterface::class,
		ConfigurationDraftValuesInterface::class,
	];

	public function testTheContractExtendsEveryRoleAndTheServiceStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(ConfigurationDraftsInterface::class));
			$this->assertContains($role, class_implements(ConfigurationDraftService::class));
		}

		$this->assertContains(ConfigurationDraftsInterface::class, class_implements(ConfigurationDraftService::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertSame($declared, array_values(array_unique($declared)));
		$this->assertCount(9, (new ReflectionClass(ConfigurationDraftsInterface::class))->getMethods());
	}
}
