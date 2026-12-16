<?php

/**
 * The role interfaces FlowRunServiceInterface extends.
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

use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowRunExecutionInterface;
use OCA\OpenRegister\Service\Flow\FlowRunQueueInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole FlowRunServiceInterface port: every role is extended, every method is declared once.
 */
final class FlowRunServiceRolesTest extends TestCase {

	private const ROLES = [
		FlowRunQueueInterface::class,
		FlowRunExecutionInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheImplementationStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(FlowRunServiceInterface::class));
			$this->assertContains($role, class_implements(FlowRunService::class));
		}

		$this->assertContains(FlowRunServiceInterface::class, class_implements(FlowRunService::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertCount(8, $declared);
		$this->assertSame($declared, array_values(array_unique($declared)));
		$this->assertCount(8, (new ReflectionClass(FlowRunServiceInterface::class))->getMethods());
	}
}
