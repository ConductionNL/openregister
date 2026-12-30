<?php

/**
 * Unit tests for InstanceSetActor.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

use OCA\OpenRegister\Service\Import\InstanceSetActor;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The bundle hands back each service under its own name.
 */
#[CoversClass(InstanceSetActor::class)]
class InstanceSetActorTest extends TestCase {

	/**
	 * The user manager and the session come back under their names, not swapped.
	 *
	 * @return void
	 */
	public function testItHandsBackEachServiceUnderItsName(): void {
		$users   = $this->createMock(originalClassName: IUserManager::class);
		$session = $this->createMock(originalClassName: IUserSession::class);

		$actor = new InstanceSetActor(userManager: $users, userSession: $session);

		$this->assertSame(expected: [$users, $session], actual: [$actor->userManager, $actor->userSession]);
	}//end testItHandsBackEachServiceUnderItsName()
}//end class
