<?php

/**
 * The role interfaces TaskServiceInterface extends.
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

use OCA\OpenRegister\Service\Task\TaskAssignmentInterface;
use OCA\OpenRegister\Service\Task\TaskAuditTrailInterface;
use OCA\OpenRegister\Service\Task\TaskCompletionInterface;
use OCA\OpenRegister\Service\Task\TaskCreationInterface;
use OCA\OpenRegister\Service\Task\TaskLifecycleTriggersInterface;
use OCA\OpenRegister\Service\Task\TaskLookupInterface;
use OCA\OpenRegister\Service\Task\TaskService;
use OCA\OpenRegister\Service\Task\TaskServiceInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole TaskServiceInterface port: every role is extended, every method is declared once.
 */
final class TaskServiceRolesTest extends TestCase {

	private const ROLES = [
		TaskCreationInterface::class,
		TaskAssignmentInterface::class,
		TaskCompletionInterface::class,
		TaskLifecycleTriggersInterface::class,
		TaskLookupInterface::class,
		TaskAuditTrailInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheImplementationStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(TaskServiceInterface::class));
			$this->assertContains($role, class_implements(TaskService::class));
		}

		$this->assertContains(TaskServiceInterface::class, class_implements(TaskService::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertCount(26, $declared);
		$this->assertSame($declared, array_values(array_unique($declared)));
		$this->assertCount(26, (new ReflectionClass(TaskServiceInterface::class))->getMethods());
	}
}
