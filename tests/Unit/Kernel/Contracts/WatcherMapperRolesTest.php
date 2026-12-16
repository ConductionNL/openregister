<?php

/**
 * The role interfaces WatcherMapperInterface extends.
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

use OCA\OpenRegister\Kernel\Contracts\Core\FollowTableInterface;
use OCA\OpenRegister\Notifications\Db\WatcherCountsInterface;
use OCA\OpenRegister\Notifications\Db\WatcherLookupInterface;
use OCA\OpenRegister\Notifications\Db\WatcherMapper;
use OCA\OpenRegister\Notifications\Db\WatcherMapperInterface;
use OCA\OpenRegister\Notifications\Db\WatcherWritesInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole WatcherMapperInterface port: every role is extended, every method is declared once.
 */
final class WatcherMapperRolesTest extends TestCase {

	private const ROLES = [
		WatcherLookupInterface::class,
		WatcherCountsInterface::class,
		WatcherWritesInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheImplementationStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(WatcherMapperInterface::class));
			$this->assertContains($role, class_implements(WatcherMapper::class));
		}

		$this->assertContains(WatcherMapperInterface::class, class_implements(WatcherMapper::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertCount(11, $declared);
		$this->assertSame($declared, array_values(array_unique($declared)));
	}

	public function testTheConstantsStayReadableThroughThePort(): void {
		$this->assertSame(5000, WatcherMapperInterface::COUNT_MAP_LIMIT);
		$this->assertSame(WatcherCountsInterface::COUNT_MAP_LIMIT, WatcherMapper::COUNT_MAP_LIMIT);
		$this->assertSame(FollowTableInterface::TABLE, WatcherMapperInterface::TABLE);
	}
}
