<?php

/**
 * The role interfaces PortalTaskServiceInterface extends.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Portal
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

namespace OCA\OpenRegister\Tests\Unit\Service\Portal;

use OCA\OpenRegister\Service\Portal\PortalTaskCompletionInterface;
use OCA\OpenRegister\Service\Portal\PortalTaskReaderInterface;
use OCA\OpenRegister\Service\Portal\PortalTaskService;
use OCA\OpenRegister\Service\Portal\PortalTaskServiceInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole PortalTaskServiceInterface contract: every role is extended, every method is declared once.
 */
final class PortalTaskServiceRolesTest extends TestCase {

	private const ROLES = [
		PortalTaskReaderInterface::class,
		PortalTaskCompletionInterface::class,
	];

	public function testTheContractExtendsEveryRoleAndTheServiceStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(PortalTaskServiceInterface::class));
			$this->assertContains($role, class_implements(PortalTaskService::class));
		}

		$this->assertContains(PortalTaskServiceInterface::class, class_implements(PortalTaskService::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertSame($declared, array_values(array_unique($declared)));
		$this->assertCount(4, (new ReflectionClass(PortalTaskServiceInterface::class))->getMethods());
	}
}
