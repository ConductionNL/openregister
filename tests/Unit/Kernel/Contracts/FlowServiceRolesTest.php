<?php

/**
 * The role interfaces FlowServiceInterface extends.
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

use OCA\OpenRegister\Service\Flow\FlowAuthoringInterface;
use OCA\OpenRegister\Service\Flow\FlowCatalogueInterface;
use OCA\OpenRegister\Service\Flow\FlowExecutionInterface;
use OCA\OpenRegister\Service\Flow\FlowService;
use OCA\OpenRegister\Service\Flow\FlowServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowSharingInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole FlowServiceInterface port: every role is extended, every method is declared once.
 */
final class FlowServiceRolesTest extends TestCase {

	private const ROLES = [
		FlowCatalogueInterface::class,
		FlowAuthoringInterface::class,
		FlowSharingInterface::class,
		FlowExecutionInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheImplementationStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(FlowServiceInterface::class));
			$this->assertContains($role, class_implements(FlowService::class));
		}

		$this->assertContains(FlowServiceInterface::class, class_implements(FlowService::class));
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
		$this->assertCount(15, (new ReflectionClass(FlowServiceInterface::class))->getMethods());
	}
}
