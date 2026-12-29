<?php

/**
 * Tests for ReportAuditUser: who may read the audit trail a report section verifies.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-audit-chain-section/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-verify-the-audit-trail-chain-of-its-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\AuditorGroupInterface;
use OCA\OpenRegister\Search\Service\Reporting\AuditTrailReaders;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditUser;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportAuditUser::class)]
#[UsesClass(AuditTrailReaders::class)]
final class ReportAuditUserTest extends TestCase {

	/**
	 * An administrator may read the audit trail.
	 *
	 * @return void
	 */
	public function testAdministratorIsAdmitted(): void {
		$guard = $this->guard(uid: 'admin', admins: ['admin'], auditors: []);

		$guard->assertMayRead();

		$this->addToAssertionCount(1);
	}//end testAdministratorIsAdmitted()

	/**
	 * An auditor who is not an administrator may read the audit trail.
	 *
	 * @return void
	 */
	public function testAuditorIsAdmitted(): void {
		$guard = $this->guard(uid: 'auditor', admins: [], auditors: ['auditor']);

		$guard->assertMayRead();

		$this->addToAssertionCount(1);
	}//end testAuditorIsAdmitted()

	/**
	 * A signed-in user who is neither administrator nor auditor is refused.
	 *
	 * @return void
	 */
	public function testOrdinaryUserIsRefused(): void {
		$guard = $this->guard(uid: 'alice', admins: ['admin'], auditors: ['auditor']);

		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('You may not read the audit trail this report section verifies.');

		$guard->assertMayRead();
	}//end testOrdinaryUserIsRefused()

	/**
	 * An anonymous caller is refused, even though nobody is asked about a uid.
	 *
	 * @return void
	 */
	public function testAnonymousCallerIsRefused(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('isAdmin');

		$guard = new ReportAuditUser(userSession: $session, readers: new AuditTrailReaders(groups: $groups));

		$this->expectException(NotAuthorizedException::class);

		$guard->assertMayRead();
	}//end testAnonymousCallerIsRefused()

	/**
	 * Without an auditor group only administrators are admitted.
	 *
	 * @return void
	 */
	public function testWithoutAuditorGroupOnlyAdministratorsAreAdmitted(): void {
		$session = $this->sessionFor(uid: 'auditor');

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);

		$guard = new ReportAuditUser(userSession: $session, readers: new AuditTrailReaders(groups: $groups));

		$this->expectException(NotAuthorizedException::class);

		$guard->assertMayRead();
	}//end testWithoutAuditorGroupOnlyAdministratorsAreAdmitted()

	/**
	 * Build the guard for a signed-in user.
	 *
	 * @param string       $uid      The signed-in user.
	 * @param list<string> $admins   The administrators.
	 * @param list<string> $auditors The auditors.
	 *
	 * @return ReportAuditUser
	 */
	private function guard(string $uid, array $admins, array $auditors): ReportAuditUser {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(
			static fn (string $candidate): bool => in_array($candidate, $admins, true)
		);

		$auditorGroup = $this->createMock(AuditorGroupInterface::class);
		$auditorGroup->method('admits')->willReturnCallback(
			static fn (string $uid): bool => in_array($uid, $auditors, true)
		);

		return new ReportAuditUser(
			userSession: $this->sessionFor(uid: $uid),
			readers: new AuditTrailReaders(groups: $groups, auditors: $auditorGroup),
		);
	}//end guard()

	/**
	 * A session whose user has the given uid.
	 *
	 * @param string $uid The user's uid.
	 *
	 * @return IUserSession
	 */
	private function sessionFor(string $uid): IUserSession {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return $session;
	}//end sessionFor()
}//end class
