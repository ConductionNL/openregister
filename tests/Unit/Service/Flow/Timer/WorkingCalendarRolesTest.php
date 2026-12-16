<?php

/**
 * The role interfaces WorkingCalendarInterface extends.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Timer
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

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarInterface;
use OCA\OpenRegister\Service\Flow\Timer\WorkingDaysInterface;
use OCA\OpenRegister\Service\Flow\Timer\WorkingHoursInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole WorkingCalendarInterface contract: every role is extended, every method is declared once.
 */
final class WorkingCalendarRolesTest extends TestCase {

	private const ROLES = [
		WorkingDaysInterface::class,
		WorkingHoursInterface::class,
	];

	public function testTheContractExtendsEveryRoleAndTheServiceStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(WorkingCalendarInterface::class));
			$this->assertContains($role, class_implements(WorkingCalendar::class));
		}

		$this->assertContains(WorkingCalendarInterface::class, class_implements(WorkingCalendar::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertSame($declared, array_values(array_unique($declared)));
		$this->assertCount(10, (new ReflectionClass(WorkingCalendarInterface::class))->getMethods());
	}
}
