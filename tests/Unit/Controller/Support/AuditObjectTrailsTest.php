<?php

/**
 * AuditObjectTrails: one object's audit trail, for an administrator and for any other reader.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\AuditListParams;
use OCA\OpenRegister\Controller\Support\AuditObjectRef;
use OCA\OpenRegister\Controller\Support\AuditObjectTrails;
use OCA\OpenRegister\Controller\Support\AuditTrailControllerServices;
use OCA\OpenRegister\Controller\Support\AuditTrailLog;
use OCA\OpenRegister\Controller\Support\AuditTrailMappers;
use OCA\OpenRegister\Controller\Support\AuditTrailPlatform;
use OCA\OpenRegister\Controller\Support\AuditTrailReaders;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Audit\AuditTrailPageService;
use OCA\OpenRegister\Service\Audit\ObjectHistoryForReaders;
use OCA\OpenRegister\Service\Audit\PurposeRefusedException;
use OCA\OpenRegister\Service\Audit\ReadableAuditTrailLister;
use OCA\OpenRegister\Service\AuditHashService;
use OCA\OpenRegister\Service\LogService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\TrailPageOptions::class)]
#[UsesClass(\OCA\OpenRegister\Support\NameList::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditHistoryObject::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditLookupFailure::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditListParams::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailLog::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailMappers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailReaders::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\PurposeRefusedException::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\AuditObjectTrails::class)]
final class AuditObjectTrailsTest extends TestCase {

	/** @var LogService&MockObject */
	private LogService $logService;

	/** @var ObjectHistoryForReaders&MockObject */
	private ObjectHistoryForReaders $history;

	/** @var IUserSession&MockObject */
	private IUserSession $userSession;

	/** @var IGroupManager&MockObject */
	private IGroupManager $groupManager;

	/** @var IRequest&MockObject */
	private IRequest $request;

	private AuditObjectTrails $trails;

	private AuditObjectRef $object;

	/**
	 * The trails over mocked services; the request asks for page 2 of 10.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->logService = $this->createMock(LogService::class);
		$this->history = $this->createMock(ObjectHistoryForReaders::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getParams')->willReturn(['limit' => '10', 'page' => '2']);

		$services = new AuditTrailControllerServices(
			mappers: new AuditTrailMappers(auditTrailMapper: $this->createMock(AuditTrailMapper::class)),
			log: new AuditTrailLog(
				logService: $this->logService,
				auditHashService: $this->createMock(AuditHashService::class),
				readableLister: $this->createMock(ReadableAuditTrailLister::class),
				auditPage: $this->createMock(AuditTrailPageService::class),
				logger: new NullLogger(),
			),
			readers: new AuditTrailReaders(historyForReaders: $this->history),
			platform: new AuditTrailPlatform(userSession: $this->userSession, groupManager: $this->groupManager),
		);
		$this->trails = new AuditObjectTrails($services, new AuditListParams($this->request));
		$this->object = new AuditObjectRef(register: 'r1', schema: 's1', id: 'obj-1');
	}//end setUp()

	/**
	 * Sign in a user, administrator or not.
	 *
	 * @param bool $admin Whether the user is an administrator.
	 *
	 * @return void
	 */
	private function signIn(bool $admin): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->with('alice')->willReturn($admin);
	}//end signIn()

	/**
	 * Without a session the route asks for authentication.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerIsAskedToAuthenticate(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->history->expects($this->never())->method('page');

		$response = $this->trails->trailOfObject($this->object);

		$this->assertSame(401, $response->getStatus());
		$this->assertSame(['error' => 'Authentication required'], $response->getData());
	}//end testAnAnonymousCallerIsAskedToAuthenticate()

	/**
	 * A reader gets the page the reader history builds for the object, with the request's paging.
	 *
	 * @return void
	 */
	public function testAReaderGetsTheReaderHistoryPage(): void {
		$this->signIn(false);
		$this->history->expects($this->once())->method('page')->with(
			$this->callback(static fn (ObjectRef $ref): bool => $ref->register === 'r1' && $ref->schema === 's1' && $ref->id === 'obj-1'),
			$this->callback(static fn (array $params): bool => $params['limit'] === 10 && $params['page'] === 2 && $params['offset'] === 10)
		)->willReturn(['results' => [['id' => 1]], 'total' => 1]);
		$this->logService->expects($this->never())->method('getLogs');

		$response = $this->trails->trailOfObject($this->object);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['results' => [['id' => 1]], 'total' => 1], $response->getData());
	}//end testAReaderGetsTheReaderHistoryPage()

	/**
	 * A reader who may not read the object gets the object GET's 404, not a confirmation it exists.
	 *
	 * @return void
	 */
	public function testAReaderWithoutAccessGetsNotFound(): void {
		$this->signIn(false);
		$this->history->method('page')->willReturn(null);

		$response = $this->trails->trailOfObject($this->object);

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Object not found'], $response->getData());
	}//end testAReaderWithoutAccessGetsNotFound()

	/**
	 * A reader refused for purpose gets the refusal body and its status.
	 *
	 * @return void
	 */
	public function testAReaderRefusedForPurposeGetsTheRefusal(): void {
		$this->signIn(false);
		$this->history->method('page')->willThrowException(new PurposeRefusedException(rule: 'doelbinding', reason: 'No purpose'));

		$response = $this->trails->trailOfObject($this->object);

		$this->assertSame(403, $response->getStatus());
		$this->assertSame('PURPOSE_REFUSED', $response->getData()['error']);
		$this->assertSame('doelbinding', $response->getData()['rule']);
	}//end testAReaderRefusedForPurposeGetsTheRefusal()

	/**
	 * An ambiguous identifier is a 409 for a reader too.
	 *
	 * @return void
	 */
	public function testAnAmbiguousIdentifierIsAConflictForAReader(): void {
		$this->signIn(false);
		$this->history->method('page')->willThrowException(new MultipleObjectsReturnedException('two'));

		$response = $this->trails->trailOfObject($this->object);

		$this->assertSame(409, $response->getStatus());
		$this->assertSame('ambiguous-identifier', $response->getData()['error']);
		$this->assertStringContainsString('"obj-1"', $response->getData()['message']);
	}//end testAnAmbiguousIdentifierIsAConflictForAReader()

	/**
	 * An administrator without the object's purpose is refused before any log is read.
	 *
	 * @return void
	 */
	public function testAnAdministratorWithoutThePurposeIsRefused(): void {
		$this->signIn(true);
		$this->history->expects($this->once())->method('enforcePurposeOnRoute')->with('r1', 's1')
			->willThrowException(new PurposeRefusedException(rule: 'doelbinding', reason: 'No purpose'));
		$this->logService->expects($this->never())->method('getLogs');

		$response = $this->trails->trailOfObject($this->object);

		$this->assertSame(403, $response->getStatus());
	}//end testAnAdministratorWithoutThePurposeIsRefused()

	/**
	 * An administrator gets the masked logs, a total under the same parameters, paging and read events.
	 *
	 * @return void
	 */
	public function testAnAdministratorGetsTheMaskedPagedLogs(): void {
		$this->signIn(true);
		$scope = static fn (array $config): bool => $config['limit'] === 10 && $config['offset'] === 10 && $config['page'] === 2;
		$this->logService->expects($this->once())->method('getLogs')->with('r1', 's1', 'obj-1', $this->callback($scope))->willReturn(['raw']);
		$this->logService->expects($this->once())->method('count')->with('r1', 's1', 'obj-1', $this->callback($scope))->willReturn(25);
		$this->logService->expects($this->once())->method('maskExplicitReveal')->with(['raw'])->willReturn(['masked']);
		$this->history->expects($this->never())->method('page');

		$response = $this->trails->trailOfObject($this->object);

		$this->assertSame(200, $response->getStatus());
		$this->assertEquals(
			['results' => ['masked'], 'total' => 25, 'page' => 2, 'pages' => 3, 'limit' => 10, 'offset' => 10, 'readEventsVisible' => true],
			$response->getData()
		);
	}//end testAnAdministratorGetsTheMaskedPagedLogs()

	/**
	 * The administrator's lookups map to 400, 404 and 409.
	 *
	 * @return void
	 */
	public function testAnAdministratorsLookupFailuresMapToTheirStatus(): void {
		$this->signIn(true);
		$this->logService->method('getLogs')->willReturnOnConsecutiveCalls(
			$this->throwException(new \InvalidArgumentException('bad filter')),
			$this->throwException(new DoesNotExistException('none')),
			$this->throwException(new MultipleObjectsReturnedException('two'))
		);

		$bad = $this->trails->trailOfObject($this->object);
		$this->assertSame(400, $bad->getStatus());
		$this->assertSame(['error' => 'bad filter'], $bad->getData());

		$missing = $this->trails->trailOfObject($this->object);
		$this->assertSame(404, $missing->getStatus());
		$this->assertSame(['error' => 'Object not found'], $missing->getData());

		$this->assertSame(409, $this->trails->trailOfObject($this->object)->getStatus());
	}//end testAnAdministratorsLookupFailuresMapToTheirStatus()
}//end class
