<?php

/**
 * The role interfaces CalendarFeedTokenServiceInterface extends.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calendar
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

namespace OCA\OpenRegister\Tests\Unit\Service\Calendar;

use OCA\OpenRegister\Service\Calendar\CalendarFeedTokenService;
use OCA\OpenRegister\Service\Calendar\CalendarFeedTokenServiceInterface;
use OCA\OpenRegister\Service\Calendar\FeedTokenMintingInterface;
use OCA\OpenRegister\Service\Calendar\FeedTokenRegistryInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole CalendarFeedTokenServiceInterface contract: every role is extended, every method is declared once.
 */
final class CalendarFeedTokenServiceRolesTest extends TestCase {

	private const ROLES = [
		FeedTokenMintingInterface::class,
		FeedTokenRegistryInterface::class,
	];

	public function testTheContractExtendsEveryRoleAndTheServiceStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(CalendarFeedTokenServiceInterface::class));
			$this->assertContains($role, class_implements(CalendarFeedTokenService::class));
		}

		$this->assertContains(CalendarFeedTokenServiceInterface::class, class_implements(CalendarFeedTokenService::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertSame($declared, array_values(array_unique($declared)));
		$this->assertCount(6, (new ReflectionClass(CalendarFeedTokenServiceInterface::class))->getMethods());
	}
}
