<?php

/**
 * ElevatedAdministrator tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ElevatedAdministrator;
use OCA\OpenRegister\Service\Hardening\ElevationRequiredException;
use OCA\OpenRegister\Service\Hardening\ElevationServiceInterface;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The administrator behind a hardening write.
 */
final class ElevatedAdministratorTest extends TestCase {

	/**
	 * A stale elevation is refused with the elevation service's own exception.
	 *
	 * @return void
	 */
	public function testAStaleElevationIsRefused(): void {
		$elevation = $this->createMock(ElevationServiceInterface::class);
		$elevation->expects($this->once())->method('requireElevated')->willThrowException(new ElevationRequiredException(periodSeconds: 900));

		$this->expectException(ElevationRequiredException::class);
		(new ElevatedAdministrator(elevation: $elevation, userSession: $this->createMock(IUserSession::class)))->requireElevated();
	}//end testAStaleElevationIsRefused()

	/**
	 * The administrator is the signed-in user, or the empty id without a session.
	 *
	 * @return void
	 */
	public function testTheAdministratorIsTheSignedInUser(): void {
		$admin = $this->createMock(IUser::class);
		$admin->method('getUID')->willReturn('root');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($admin);
		$none = $this->createMock(IUserSession::class);
		$none->method('getUser')->willReturn(null);
		$elevation = $this->createMock(ElevationServiceInterface::class);

		$this->assertSame('root', (new ElevatedAdministrator(elevation: $elevation, userSession: $session))->userId());
		$this->assertSame('', (new ElevatedAdministrator(elevation: $elevation, userSession: $none))->userId());
	}//end testTheAdministratorIsTheSignedInUser()
}//end class
