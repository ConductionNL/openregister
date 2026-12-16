<?php

/**
 * The role interfaces WatcherServiceInterface extends.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Interaction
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

namespace OCA\OpenRegister\Tests\Unit\Service\Interaction;

use OCA\OpenRegister\Service\Interaction\WatchSelfInterface;
use OCA\OpenRegister\Service\Interaction\WatcherAdminInterface;
use OCA\OpenRegister\Service\Interaction\WatcherService;
use OCA\OpenRegister\Service\Interaction\WatcherServiceInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole WatcherServiceInterface contract: every role is extended, every method is declared once.
 */
final class WatcherServiceRolesTest extends TestCase {

	private const ROLES = [
		WatchSelfInterface::class,
		WatcherAdminInterface::class,
	];

	public function testTheContractExtendsEveryRoleAndTheServiceStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(WatcherServiceInterface::class));
			$this->assertContains($role, class_implements(WatcherService::class));
		}

		$this->assertContains(WatcherServiceInterface::class, class_implements(WatcherService::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertSame($declared, array_values(array_unique($declared)));
		$this->assertCount(15, (new ReflectionClass(WatcherServiceInterface::class))->getMethods());
	}
}
