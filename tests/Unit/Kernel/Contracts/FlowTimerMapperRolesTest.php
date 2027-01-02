<?php

/**
 * The role interfaces FlowTimerMapperInterface extends.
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

use OCA\OpenRegister\Db\FlowTimerMapper;
use OCA\OpenRegister\Db\FlowTimerMapperInterface;
use OCA\OpenRegister\Db\FlowTimer\FlowTimerCalendarInterface;
use OCA\OpenRegister\Db\FlowTimer\FlowTimerLookupInterface;
use OCA\OpenRegister\Db\FlowTimer\FlowTimerMomentsInterface;
use OCA\OpenRegister\Db\FlowTimer\FlowTimerSweepsInterface;
use OCA\OpenRegister\Db\FlowTimer\FlowTimerWritesInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole FlowTimerMapperInterface port: every role is extended, every method is declared once.
 */
final class FlowTimerMapperRolesTest extends TestCase {

	private const ROLES = [
		FlowTimerWritesInterface::class,
		FlowTimerLookupInterface::class,
		FlowTimerSweepsInterface::class,
		FlowTimerCalendarInterface::class,
		FlowTimerMomentsInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheImplementationStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(FlowTimerMapperInterface::class));
			$this->assertContains($role, class_implements(FlowTimerMapper::class));
		}

		$this->assertContains(FlowTimerMapperInterface::class, class_implements(FlowTimerMapper::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertCount(14, $declared);
		$this->assertSame($declared, array_values(array_unique($declared)));
	}
}
