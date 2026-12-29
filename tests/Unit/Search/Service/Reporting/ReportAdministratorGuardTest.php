<?php

/**
 * ReportAdministratorGuardTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Search\Service\Reporting\ReportAdministratorGuard;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/report-search-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-search-trail
 */
#[CoversClass(ReportAdministratorGuard::class)]
#[UsesClass(NotAuthorizedException::class)]
final class ReportAdministratorGuardTest extends TestCase {

	/**
	 * A guard over a session with the given user, whom the group manager counts as an administrator or not.
	 *
	 * @param string|null $uid   The signed-in user, or null for nobody.
	 * @param bool        $admin Whether that user is an administrator.
	 *
	 * @return ReportAdministratorGuard
	 */
	private function guard(?string $uid, bool $admin): ReportAdministratorGuard {
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $asked): bool => $admin === true && $asked === $uid);

		return new ReportAdministratorGuard($session, $groups);
	}

	public function testAnAdministratorPasses(): void {
		$this->guard('admin', true)->assertAdministrator('No.');

		$this->addToAssertionCount(1);
	}

	public function testAUserWhoIsNotAnAdministratorIsRefusedWithTheMessage(): void {
		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('Only administrators may read this.');

		$this->guard('ada', false)->assertAdministrator('Only administrators may read this.');
	}

	public function testNobodySignedInIsRefused(): void {
		$this->expectException(NotAuthorizedException::class);

		$this->guard(null, true)->assertAdministrator('No.');
	}
}
