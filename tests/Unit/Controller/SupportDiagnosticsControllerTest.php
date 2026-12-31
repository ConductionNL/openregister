<?php

/**
 * Tests for SupportDiagnosticsController.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\Support\SupportDiagnosticsControllerServices;
use OCA\OpenRegister\Controller\SupportDiagnosticsController;
use OCA\OpenRegister\Service\BugReport\DiagnosticsService;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SupportDiagnosticsController::class)]
#[UsesClass(SupportDiagnosticsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class SupportDiagnosticsControllerTest extends TestCase {

	/**
	 * Call the endpoint as a user, and capture the admin flag the service got.
	 *
	 * @param string|null $uid     The logged-in uid, null for none
	 * @param bool        $isAdmin Whether the group manager calls that user an admin
	 *
	 * @return array{int, mixed} The status and the data
	 */
	private function call(?string $uid, bool $isAdmin): array {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->with($uid)->willReturn($isAdmin);
		$service = $this->createMock(originalClassName: DiagnosticsService::class);
		$service->expects($this->once())->method('report')->willReturnCallback(static fn (bool $isAdmin): array => ['isAdmin' => $isAdmin]);

		$response = (new SupportDiagnosticsController(
			request: $this->createMock(originalClassName: IRequest::class),
			services: new SupportDiagnosticsControllerServices(userSession: $session, groupManager: $groups, diagnostics: $service)
		))->diagnostics();

		return [$response->getStatus(), $response->getData()];
	}//end call()

	/**
	 * An admin gets the admin report.
	 *
	 * @return void
	 */
	public function testDiagnosticsForAnAdminAsksForTheFullReport(): void {
		$this->assertSame(expected: [Http::STATUS_OK, ['isAdmin' => true]], actual: $this->call(uid: 'admin', isAdmin: true));
	}//end testDiagnosticsForAnAdminAsksForTheFullReport()

	/**
	 * A non-admin gets the Conduction-only report.
	 *
	 * @return void
	 */
	public function testDiagnosticsForANonAdminAsksForTheConductionReport(): void {
		$this->assertSame(expected: [Http::STATUS_OK, ['isAdmin' => false]], actual: $this->call(uid: 'bob', isAdmin: false));
	}//end testDiagnosticsForANonAdminAsksForTheConductionReport()

	/**
	 * Without a session user the report is never the admin one.
	 *
	 * @return void
	 */
	public function testDiagnosticsWithoutAUserIsNotAdmin(): void {
		$this->assertSame(expected: [Http::STATUS_OK, ['isAdmin' => false]], actual: $this->call(uid: null, isAdmin: true));
	}//end testDiagnosticsWithoutAUserIsNotAdmin()
}//end class
