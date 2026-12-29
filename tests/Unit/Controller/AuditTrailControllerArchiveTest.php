<?php

/**
 * AuditTrailController archive read test
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\AuditTrailController;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Service\Audit\AuditArchiveStore;
use OCA\OpenRegister\Service\Audit\AuditTrailPageService;
use OCA\OpenRegister\Service\Audit\ObjectHistoryForReaders;
use OCA\OpenRegister\Service\Audit\ReadableAuditTrailLister;
use OCA\OpenRegister\Service\AuditHashService;
use OCA\OpenRegister\Service\LogService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\AuditTrailControllerFactory;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AuditTrailController::class)]
final class AuditTrailControllerArchiveTest extends TestCase {

	/**
	 * A controller for an administrator or a non-administrator, with the given archive.
	 *
	 * @param bool                   $admin   Whether the caller is an administrator.
	 * @param array<string, mixed>   $params  The request parameters.
	 * @param AuditArchiveStore|null $archive The archive reads.
	 *
	 * @return AuditTrailController
	 */
	private function controller(bool $admin, array $params, ?AuditArchiveStore $archive): AuditTrailController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn($params);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('someone');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($admin);

		return AuditTrailControllerFactory::create(
			'openregister',
			$request,
			$this->createMock(LogService::class),
			$this->createMock(AuditTrailMapper::class),
			$this->createMock(AuditHashService::class),
			$session,
			$groups,
			$this->createMock(ReadableAuditTrailLister::class),
			$this->createMock(AuditTrailPageService::class),
			$this->createMock(ObjectHistoryForReaders::class),
			null,
			null,
			null,
			$archive
		);
	}//end controller()

	/**
	 * An administrator reads the archive page with the filters and the cursor passed on.
	 *
	 * @return void
	 */
	public function testAnAdministratorReadsAnArchivePage(): void {
		$page    = ['results' => [['id' => 9]], 'limit' => 20, 'cursor' => 30, 'nextCursor' => 9];
		$archive = $this->createMock(AuditArchiveStore::class);
		$archive->expects($this->once())->method('archivePage')
			->with(['register' => '3', 'action' => 'update'], ['limit' => 20, 'cursor' => 30])
			->willReturn($page);

		$response = $this->controller(admin: true, params: ['register' => '3', 'action' => 'update', 'limit' => '20', 'cursor' => '30', 'other' => 'x'], archive: $archive)->archive();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: $page, actual: $response->getData());
	}//end testAnAdministratorReadsAnArchivePage()

	/**
	 * Someone who is neither administrator nor auditor is refused and nothing is read.
	 *
	 * @return void
	 */
	public function testANonAdministratorIsRefused(): void {
		$archive = $this->createMock(AuditArchiveStore::class);
		$archive->expects($this->never())->method('archivePage');

		$response = $this->controller(admin: false, params: [], archive: $archive)->archive();

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
	}//end testANonAdministratorIsRefused()

	/**
	 * Without an archive store the endpoint says so instead of failing.
	 *
	 * @return void
	 */
	public function testWithoutAnArchiveTheEndpointIsUnavailable(): void {
		$response = $this->controller(admin: true, params: [], archive: null)->archive();

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
	}//end testWithoutAnArchiveTheEndpointIsUnavailable()
}//end class
