<?php

/**
 * A derived group is never a reserved one.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\PermissionHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The filter derivedGroupsFor() applies: admin, the pseudo-groups and app
 * principals are dropped, every other group is kept in order.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\PermissionHandler::class)]
final class PermissionHandlerReservedDerivedGroupsTest extends TestCase {

	/**
	 * Run the private filter.
	 *
	 * @param array<int, string> $groups The derived group ids.
	 *
	 * @return array<int, string> What survives the filter.
	 */
	private function filter(array $groups): array {
		$method = new ReflectionMethod(PermissionHandler::class, 'withoutReservedGroups');
		return $method->invoke(null, $groups);
	}//end filter()

	/**
	 * Reserved groups and app principals are removed; the rest keeps its order and is reindexed.
	 *
	 * @return void
	 */
	public function testReservedGroupsAndAppPrincipalsAreDropped(): void {
		$this->assertSame(
			expected: ['zaakbehandelaars', 'team-a'],
			actual: $this->filter(groups: ['admin', 'zaakbehandelaars', 'public', 'authenticated', PermissionHandler::SCOPE_MCP, 'app:pipelinq', 'team-a'])
		);
	}//end testReservedGroupsAndAppPrincipalsAreDropped()

	/**
	 * A group that only contains a reserved word is kept.
	 *
	 * @return void
	 */
	public function testLookalikesAreKept(): void {
		$this->assertSame(expected: ['admins', 'my-app:x'], actual: $this->filter(groups: ['admins', 'my-app:x']));
	}//end testLookalikesAreKept()
}//end class
