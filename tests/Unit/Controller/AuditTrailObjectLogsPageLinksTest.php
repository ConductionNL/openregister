<?php

/**
 * The next and previous links of an object's audit-log page.
 *
 * A page that is not the last links to the next one, a page that is not the
 * first links to the previous one. The link is the request's own address
 * with its page number changed (`page` or `_page`, whichever it used), or,
 * when it named none, with `page=` added after `?` or `&` as the address needs.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\AuditTrailController;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Audit\AuditTrailPageService;
use OCA\OpenRegister\Service\Audit\ObjectHistoryForReaders;
use OCA\OpenRegister\Service\Audit\ReadableAuditTrailLister;
use OCA\OpenRegister\Service\AuditHashService;
use OCA\OpenRegister\Service\LogService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\AuditTrailControllerFactory;
use OCA\OpenRegister\Tests\Unit\Support\AdminFollowsGroups;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Page links on AuditTrailController::objectLogs() for an administrator.
 */
#[CoversClass(\OCA\OpenRegister\Controller\AuditTrailController::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailLog::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailMappers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailReaders::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ResultWindow::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\TrailPageOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditExports::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditHistoryObject::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditListParams::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditLookupFailure::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditObjectLogPages::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditObjectLogs::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditObjectTrails::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditOffsetPages::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailDesks::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailReads::class)]
class AuditTrailObjectLogsPageLinksTest extends TestCase {
	use AdminFollowsGroups;

	/**
	 * The request, mocked.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * The object service, mocked; the object lives at register 1, schema 2 and has twelve log entries.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objectService;

	/**
	 * The controller under test.
	 *
	 * @var AuditTrailController
	 */
	private AuditTrailController $controller;

	/**
	 * Build the controller with an administrator signed in.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->request       = $this->createMock(IRequest::class);
		$this->objectService = $this->createMock(ObjectService::class);
		$userSession         = $this->createMock(IUserSession::class);
		$groupManager        = $this->createMock(IGroupManager::class);
		$this->adminFollowsGroups(groupManager: $groupManager);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$userSession->method('getUser')->willReturn($user);
		$groupManager->method('getUserGroupIds')->willReturn(['admin']);

		$object = new ObjectEntity();
		$object->setUuid('uuid-1');
		$object->setRegister('1');
		$object->setSchema('2');
		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setSchema')->willReturnSelf();
		$this->objectService->method('find')->willReturn($object);
		$logs = [];
		for ($n = 1; $n <= 12; $n++) {
			$logs[] = ['action' => 'update', 'id' => $n];
		}

		$this->objectService->method('getLogs')->willReturn($logs);

		$this->controller = AuditTrailControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(LogService::class),
			$this->createMock(AuditTrailMapper::class),
			$this->createMock(AuditHashService::class),
			$userSession,
			$groupManager,
			$this->createMock(ReadableAuditTrailLister::class),
			$this->createMock(AuditTrailPageService::class),
			$this->createMock(ObjectHistoryForReaders::class),
			null,
			$this->createMock(LoggerInterface::class)
		);
	}//end setUp()

	/**
	 * The page for these parameters at this address.
	 *
	 * @param array<string, string> $params The request parameters.
	 * @param string                $uri    The request address.
	 *
	 * @return array<string, mixed> The response body.
	 */
	private function page(array $params, string $uri): array {
		$this->request->method('getParams')->willReturn($params);
		$this->request->method('getRequestUri')->willReturn($uri);

		$response = $this->controller->objectLogs('uuid-1', '1', '2', $this->objectService);
		$this->assertSame(200, $response->getStatus());

		return $response->getData();
	}//end page()

	/**
	 * The first page of an address without a query adds `?page=2` and has no previous link.
	 *
	 * @return void
	 */
	public function testTheFirstPageLinksOnlyToTheNext(): void {
		$data = $this->page(params: ['_limit' => '5'], uri: '/api/objects/1/2/uuid-1/audit-trails');

		$this->assertSame('/api/objects/1/2/uuid-1/audit-trails?page=2', $data['next']);
		$this->assertArrayNotHasKey('prev', $data);
	}//end testTheFirstPageLinksOnlyToTheNext()

	/**
	 * An address that already has a query gets `&page=`.
	 *
	 * @return void
	 */
	public function testAnAddressWithAQueryGetsAnAmpersand(): void {
		$data = $this->page(params: ['_limit' => '5'], uri: '/logs?_limit=5');

		$this->assertSame('/logs?_limit=5&page=2', $data['next']);
	}//end testAnAddressWithAQueryGetsAnAmpersand()

	/**
	 * A middle page changes the `_page` it was asked with, both ways.
	 *
	 * @return void
	 */
	public function testAMiddlePageChangesItsOwnPageNumber(): void {
		$data = $this->page(params: ['_limit' => '5', '_page' => '2'], uri: '/logs?_limit=5&_page=2');

		$this->assertSame('/logs?_limit=5&_page=3', $data['next']);
		$this->assertSame('/logs?_limit=5&_page=1', $data['prev']);
	}//end testAMiddlePageChangesItsOwnPageNumber()

	/**
	 * The last page links only to the previous one.
	 *
	 * @return void
	 */
	public function testTheLastPageLinksOnlyToThePrevious(): void {
		$data = $this->page(params: ['_limit' => '5', 'page' => '3'], uri: '/logs?page=3');

		$this->assertArrayNotHasKey('next', $data);
		$this->assertSame('/logs?page=2', $data['prev']);
	}//end testTheLastPageLinksOnlyToThePrevious()
}//end class
