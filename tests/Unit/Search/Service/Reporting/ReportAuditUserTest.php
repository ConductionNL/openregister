<?php

/**
 * Unit test of ReportAuditUser: only an administrator or an auditor may read the audit trail.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\AuditorGroupInterface;
use OCA\OpenRegister\Search\Service\Reporting\AuditTrailReaders;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditUser;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The signed-in user passes when the audit-trail readers admit them; anyone else is refused.
 *
 * @spec openspec/changes/report-audit-chain-section/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-verify-the-audit-trail-chain-of-its-objects
 */
class ReportAuditUserTest extends TestCase {

	/**
	 * Build the guard for a session user and the groups they belong to.
	 *
	 * @param string|null $uid     The signed-in user, or null for an anonymous caller.
	 * @param bool        $admin   Whether the user is an administrator.
	 * @param bool|null   $auditor Whether the user is an auditor; null leaves the auditor group out.
	 *
	 * @return ReportAuditUser
	 */
	private function guard(?string $uid, bool $admin, ?bool $auditor): ReportAuditUser {
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(
			static fn (string $who): bool => $admin === true && $who === $uid
		);

		$auditors = null;
		if ($auditor !== null) {
			$auditors = $this->createMock(AuditorGroupInterface::class);
			$auditors->method('admits')->willReturnCallback(
				static fn (string $who): bool => $auditor === true && $who === $uid
			);
		}

		return new ReportAuditUser($session, new AuditTrailReaders($groups, $auditors));
	}//end guard()

	/**
	 * An administrator may read the audit trail.
	 *
	 * @return void
	 */
	public function testAdministratorMayRead(): void {
		$this->guard('admin', true, false)->assertMayRead();
		$this->addToAssertionCount(1);
	}//end testAdministratorMayRead()

	/**
	 * An auditor who is not an administrator may read the audit trail.
	 *
	 * @return void
	 */
	public function testAuditorMayRead(): void {
		$this->guard('auditor', false, true)->assertMayRead();
		$this->addToAssertionCount(1);
	}//end testAuditorMayRead()

	/**
	 * A plain user is refused, with the message the section shows.
	 *
	 * @return void
	 */
	public function testPlainUserIsRefused(): void {
		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('You may not read the audit trail this report section verifies.');
		$this->guard('alice', false, false)->assertMayRead();
	}//end testPlainUserIsRefused()

	/**
	 * Without an auditor group only an administrator passes.
	 *
	 * @return void
	 */
	public function testPlainUserIsRefusedWithoutAuditorGroup(): void {
		$this->expectException(NotAuthorizedException::class);
		$this->guard('alice', false, null)->assertMayRead();
	}//end testPlainUserIsRefusedWithoutAuditorGroup()

	/**
	 * An anonymous caller is refused before any group is asked.
	 *
	 * @return void
	 */
	public function testAnonymousCallerIsRefused(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('isAdmin');

		$guard = new ReportAuditUser($session, new AuditTrailReaders($groups));

		$this->expectException(NotAuthorizedException::class);
		$guard->assertMayRead();
	}//end testAnonymousCallerIsRefused()
}//end class
