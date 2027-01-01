<?php

/**
 * The role interfaces CasePlanServiceInterface extends.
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

use OCA\OpenRegister\Service\Case\CasePlanService;
use OCA\OpenRegister\Service\Case\CasePlanServiceInterface;
use OCA\OpenRegister\Service\Case\CasePlanEventsInterface;
use OCA\OpenRegister\Service\Case\CasePlanItemActionsInterface;
use OCA\OpenRegister\Service\Case\CasePlanLifecycleInterface;
use OCA\OpenRegister\Service\Case\CasePlanReaderInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole CasePlanServiceInterface port: every role is extended, every method is declared once.
 */
final class CasePlanServiceRolesTest extends TestCase {

	private const ROLES = [
		CasePlanReaderInterface::class,
		CasePlanLifecycleInterface::class,
		CasePlanItemActionsInterface::class,
		CasePlanEventsInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheImplementationStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(CasePlanServiceInterface::class));
			$this->assertContains($role, class_implements(CasePlanService::class));
		}

		$this->assertContains(CasePlanServiceInterface::class, class_implements(CasePlanService::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertCount(13, $declared);
		$this->assertSame($declared, array_values(array_unique($declared)));
		$this->assertCount(13, (new ReflectionClass(CasePlanServiceInterface::class))->getMethods());
	}
}
