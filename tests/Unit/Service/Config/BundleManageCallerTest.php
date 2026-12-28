<?php

/**
 * Tests for BundleManageCaller and for BundleManageGuard reading the installing
 * person from it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Config;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Config\BundleManageCaller;
use OCA\OpenRegister\Service\Config\BundleManageGuard;
use OCA\OpenRegister\Service\RegisterSchemaMappers;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The caller bundle keeps its session and group manager, and the guard judges
 * the user that session names.
 */
final class BundleManageCallerTest extends TestCase {

	/**
	 * The bundle keeps exactly what it was given.
	 *
	 * @return void
	 */
	public function testTheBundleKeepsItsCollaborators(): void {
		$session = $this->createStub(IUserSession::class);
		$groups  = $this->createStub(IGroupManager::class);

		$caller = new BundleManageCaller(userSession: $session, groupManager: $groups);

		$this->assertSame($session, $caller->userSession);
		$this->assertSame($groups, $caller->groupManager);
	}//end testTheBundleKeepsItsCollaborators()

	/**
	 * With nobody signed in through the caller's session, a seeding bundle is refused.
	 *
	 * @return void
	 */
	public function testTheGuardAsksTheCallersSession(): void {
		$session = $this->createMock(IUserSession::class);
		$session->expects($this->atLeastOnce())->method('getUser')->willReturn(null);

		$guard = new BundleManageGuard(
			mappers: new RegisterSchemaMappers($this->createStub(RegisterMapperInterface::class), $this->createStub(SchemaMapperInterface::class)),
			caller: new BundleManageCaller(userSession: $session, groupManager: $this->createStub(IGroupManager::class))
		);

		$this->expectException(NotAuthorizedException::class);
		$guard->assertAllowed(['objects' => [['title' => 'seed']]]);
	}//end testTheGuardAsksTheCallersSession()
}//end class
