<?php

/**
 * The role interfaces FlowVersionServiceInterface extends.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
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

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowVersionPublisherInterface;
use OCA\OpenRegister\Service\Flow\FlowVersionReaderInterface;
use OCA\OpenRegister\Service\Flow\FlowVersionService;
use OCA\OpenRegister\Service\Flow\FlowVersionServiceInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole FlowVersionServiceInterface contract: every role is extended, every method is declared once.
 */
final class FlowVersionServiceRolesTest extends TestCase {

	private const ROLES = [
		FlowVersionReaderInterface::class,
		FlowVersionPublisherInterface::class,
	];

	public function testTheContractExtendsEveryRoleAndTheServiceStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(FlowVersionServiceInterface::class));
			$this->assertContains($role, class_implements(FlowVersionService::class));
		}

		$this->assertContains(FlowVersionServiceInterface::class, class_implements(FlowVersionService::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertSame($declared, array_values(array_unique($declared)));
		$this->assertCount(8, (new ReflectionClass(FlowVersionServiceInterface::class))->getMethods());
	}
}
