<?php

/**
 * Unit tests for {@see \OCA\OpenRegister\Controller\Support\TransferArchivist}.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-support-transfer-list-management
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\TransferArchivist;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * TransferArchivistTest.
 */
class TransferArchivistTest extends TestCase {

	/**
	 * A session for a user, or for nobody.
	 *
	 * @param string|null $uid The user id, or null.
	 *
	 * @return IUserSession
	 */
	private function sessionOf(?string $uid): IUserSession {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		return $session;
	}//end sessionOf()

	/**
	 * The uid is the signed-in user's, or null for nobody.
	 *
	 * @return void
	 */
	public function testUidNamesTheSignedInUser(): void {
		$this->assertSame(expected: 'archivist-1', actual: (new TransferArchivist(userSession: $this->sessionOf(uid: 'archivist-1')))->uid());
		$this->assertNull(actual: (new TransferArchivist(userSession: $this->sessionOf(uid: null)))->uid());
	}//end testUidNamesTheSignedInUser()

	/**
	 * A member of the archivaris group may approve; the group asked about is archivaris.
	 *
	 * @return void
	 */
	public function testArchivistMayApprove(): void {
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isInGroup')->willReturnCallback(fn (string $uid, string $group): bool => $uid === 'a' && $group === 'archivaris');
		$groups->method('isAdmin')->willReturn(false);

		$archivist = new TransferArchivist(userSession: $this->sessionOf(uid: 'a'), groupManager: $groups);

		$this->assertTrue(condition: $archivist->mayApprove(uid: 'a'));
		$this->assertFalse(condition: $archivist->mayApprove(uid: 'b'));
	}//end testArchivistMayApprove()

	/**
	 * An administrator who is not an archivist may approve.
	 *
	 * @return void
	 */
	public function testAdministratorMayApprove(): void {
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isInGroup')->willReturn(false);
		$groups->method('isAdmin')->willReturnCallback(fn (string $uid): bool => $uid === 'admin');

		$archivist = new TransferArchivist(userSession: $this->sessionOf(uid: 'admin'), groupManager: $groups);

		$this->assertTrue(condition: $archivist->mayApprove(uid: 'admin'));
		$this->assertFalse(condition: $archivist->mayApprove(uid: 'clerk'));
	}//end testAdministratorMayApprove()

	/**
	 * Without a group manager nobody may approve.
	 *
	 * @return void
	 */
	public function testWithoutAGroupManagerNobodyMayApprove(): void {
		$this->assertFalse(condition: (new TransferArchivist(userSession: $this->sessionOf(uid: 'admin')))->mayApprove(uid: 'admin'));
	}//end testWithoutAGroupManagerNobodyMayApprove()
}//end class
