<?php

/**
 * ReportAuditUser: only an administrator or an auditor may read the audit trail a report section verifies.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/report-audit-chain-section/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-verify-the-audit-trail-chain-of-its-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.

use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\AuditorGroupInterface;
use OCA\OpenRegister\Search\Service\Reporting\AuditTrailReaders;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditUser;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

final class ReportAuditUserTest extends TestCase {
	/**
	 * A session signed in as the given user, or anonymous for null.
	 *
	 * @param string|null $uid The user id.
	 */
	private function session(?string $uid): IUserSession {
		$session = $this->createMock(IUserSession::class);
		if ($uid === null) {
			$session->method('getUser')->willReturn(null);

			return $session;
		}

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session->method('getUser')->willReturn($user);

		return $session;
	}

	/**
	 * Readers where only the given users are administrators or auditors.
	 *
	 * @param list<string> $admins   The administrators.
	 * @param list<string> $auditors The auditors.
	 */
	private function readers(array $admins, array $auditors): AuditTrailReaders {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => in_array($uid, $admins, true));
		$auditorGroup = $this->createMock(AuditorGroupInterface::class);
		$auditorGroup->method('admits')->willReturnCallback(static fn (string $uid): bool => in_array($uid, $auditors, true));

		return new AuditTrailReaders($groups, $auditorGroup);
	}

	public function testAnAdministratorMayRead(): void {
		(new ReportAuditUser($this->session('alice'), $this->readers(['alice'], [])))->assertMayRead();

		$this->addToAssertionCount(1);
	}

	public function testAnAuditorMayRead(): void {
		(new ReportAuditUser($this->session('bob'), $this->readers([], ['bob'])))->assertMayRead();

		$this->addToAssertionCount(1);
	}

	public function testAUserWhoIsNeitherIsRefused(): void {
		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('You may not read the audit trail this report section verifies.');

		(new ReportAuditUser($this->session('carol'), $this->readers(['alice'], ['bob'])))->assertMayRead();
	}

	public function testAnAnonymousCallerIsRefusedWithoutAskingWhoMayRead(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('isAdmin');

		$this->expectException(NotAuthorizedException::class);

		(new ReportAuditUser($this->session(null), new AuditTrailReaders($groups)))->assertMayRead();
	}
}
