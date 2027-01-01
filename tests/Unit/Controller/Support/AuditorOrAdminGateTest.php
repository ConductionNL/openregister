<?php

/**
 * The auditor-or-admin gate: 401 without a user, open to admins and auditors, 403 for anyone else.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\AuditorOrAdminGate;
use OCA\OpenRegister\Kernel\Contracts\AuditorGroupInterface;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Controller\Support\AuditorOrAdminGate::class)]
final class AuditorOrAdminGateTest extends TestCase {

	public function testWithoutAUserTheGateAsksForAuthentication(): void {
		$refusal = $this->gate(uid: null, admin: false, auditors: null)->refusal(forbidden: 'Auditors only');

		self::assertSame(expected: [401, ['error' => 'Authentication required']], actual: [$refusal?->getStatus(), $refusal?->getData()]);
	}//end testWithoutAUserTheGateAsksForAuthentication()

	public function testAnAdminPasses(): void {
		self::assertNull($this->gate(uid: 'admin', admin: true, auditors: $this->auditors(admits: false))->refusal(forbidden: 'Auditors only'));
	}//end testAnAdminPasses()

	public function testAnAuditorPasses(): void {
		self::assertNull($this->gate(uid: 'carol', admin: false, auditors: $this->auditors(admits: true))->refusal(forbidden: 'Auditors only'));
	}//end testAnAuditorPasses()

	public function testSomeoneElseIsRefusedWithTheCallersMessage(): void {
		$refusal = $this->gate(uid: 'bob', admin: false, auditors: $this->auditors(admits: false))->refusal(forbidden: 'Auditors only');

		self::assertSame(expected: [403, ['error' => 'Auditors only']], actual: [$refusal?->getStatus(), $refusal?->getData()]);
	}//end testSomeoneElseIsRefusedWithTheCallersMessage()

	public function testWithoutAnAuditorGroupOnlyAdminsPass(): void {
		$refusal = $this->gate(uid: 'carol', admin: false, auditors: null)->refusal(forbidden: 'Auditors only');

		self::assertSame(expected: 403, actual: $refusal?->getStatus());
	}//end testWithoutAnAuditorGroupOnlyAdminsPass()

	/**
	 * A gate for a signed-in user (or nobody), who is or is not an admin.
	 *
	 * @param string|null                $uid      The signed-in user, or null.
	 * @param bool                       $admin    Whether that user is an admin.
	 * @param AuditorGroupInterface|null $auditors The auditor group, if the app has one.
	 *
	 * @return AuditorOrAdminGate The gate.
	 */
	private function gate(?string $uid, bool $admin, ?AuditorGroupInterface $auditors): AuditorOrAdminGate {
		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $asked): bool => $admin === true && $asked === $uid);

		return new AuditorOrAdminGate(userSession: $session, groupManager: $groups, auditors: $auditors);
	}//end gate()

	/**
	 * An auditor group that admits everyone, or no one.
	 *
	 * @param bool $admits Whether it admits.
	 *
	 * @return AuditorGroupInterface The group.
	 */
	private function auditors(bool $admits): AuditorGroupInterface {
		$auditors = $this->createMock(AuditorGroupInterface::class);
		$auditors->method('admits')->willReturn($admits);

		return $auditors;
	}//end auditors()
}//end class
