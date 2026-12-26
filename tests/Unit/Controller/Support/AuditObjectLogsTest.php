<?php

/**
 * AuditObjectLogs: a reader who is not an administrator gets an object's history
 * through the reader-scoped history, with its refusals and misses as answers.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\AuditObjectLogs;
use OCA\OpenRegister\Controller\Support\AuditTrailControllerServices;
use OCA\OpenRegister\Controller\Support\AuditTrailLog;
use OCA\OpenRegister\Controller\Support\AuditTrailMappers;
use OCA\OpenRegister\Controller\Support\AuditTrailPlatform;
use OCA\OpenRegister\Controller\Support\AuditTrailReaders;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Audit\AuditTrailPageServiceInterface;
use OCA\OpenRegister\Service\Audit\ObjectHistoryForReadersInterface;
use OCA\OpenRegister\Service\Audit\PurposeRefusedException;
use OCA\OpenRegister\Service\Audit\ReadableAuditTrailListerInterface;
use OCA\OpenRegister\Service\AuditHashServiceInterface;
use OCA\OpenRegister\Service\LogService;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-history-of-one-object-is-readable-by-whoever-may-read-that-object
 */
class AuditObjectLogsTest extends TestCase {

	/**
	 * The reader-scoped history, mocked.
	 *
	 * @var ObjectHistoryForReadersInterface&MockObject
	 */
	private ObjectHistoryForReadersInterface&MockObject $history;

	/**
	 * The user session, mocked.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $session;

	/**
	 * The group manager, mocked.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groups;

	/**
	 * The log service, mocked.
	 *
	 * @var LogService&MockObject
	 */
	private LogService&MockObject $logs;

	/**
	 * The logger, mocked.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->history = $this->createMock(ObjectHistoryForReadersInterface::class);
		$this->session = $this->createMock(IUserSession::class);
		$this->groups = $this->createMock(IGroupManager::class);
		$this->logs = $this->createMock(LogService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	private function services(): AuditTrailControllerServices {
		return new AuditTrailControllerServices(
			mappers: new AuditTrailMappers(auditTrailMapper: $this->createMock(AuditTrailMapper::class)),
			log: new AuditTrailLog(
				logService: $this->logs,
				auditHashService: $this->createMock(AuditHashServiceInterface::class),
				readableLister: $this->createMock(ReadableAuditTrailListerInterface::class),
				auditPage: $this->createMock(AuditTrailPageServiceInterface::class),
				logger: $this->logger
			),
			readers: new AuditTrailReaders(
				historyForReaders: $this->history,
				revealMasker: null
			),
			platform: new AuditTrailPlatform(
				userSession: $this->session,
				groupManager: $this->groups
			)
		);
	}

	private function logsFor(?string $uid): AuditObjectLogs {
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}
		$this->session->method('getUser')->willReturn($user);
		$this->groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => $uid === 'admin');
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn([]);
		return new AuditObjectLogs(services: $this->services(), request: $request);
	}

	private function ref(): ObjectRef {
		return new ObjectRef(register: 'zaken', schema: 'zaak', id: 'case-1');
	}

	public function testAReaderGetsTheReaderScopedPageOfTheObject(): void {
		$page = ['results' => [['id' => 7]], 'total' => 1];
		$this->history->expects($this->once())->method('page')
			->with($this->identicalTo($ref = $this->ref()), $this->isType('array'))
			->willReturn($page);

		$response = $this->logsFor(uid: 'reader')->forObject($ref, $this->createMock(ObjectOperationsInterface::class));

		$this->assertSame(200, $response->getStatus());
		$this->assertSame($page, $response->getData());
	}

	public function testWithoutASessionTheReaderPathIsTaken(): void {
		$this->groups->expects($this->never())->method('isAdmin');
		$this->history->expects($this->once())->method('page')->willReturn([]);

		$this->logsFor(uid: null)->forObject($this->ref(), $this->createMock(ObjectOperationsInterface::class));
	}

	public function testAnObjectTheReaderCannotSeeIsNotFound(): void {
		$this->history->method('page')->willReturn(null);

		$response = $this->logsFor(uid: 'reader')->forObject($this->ref(), $this->createMock(ObjectOperationsInterface::class));

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['message' => 'Object not found'], $response->getData());
	}

	public function testARefusedPurposeAnswersWithTheRefusal(): void {
		$this->history->method('page')->willThrowException(new PurposeRefusedException(rule: 'bsn-read', reason: 'No purpose given.'));

		$response = $this->logsFor(uid: 'reader')->forObject($this->ref(), $this->createMock(ObjectOperationsInterface::class));

		$this->assertSame(403, $response->getStatus());
		$this->assertSame('PURPOSE_REFUSED', $response->getData()['error']);
		$this->assertSame('bsn-read', $response->getData()['rule']);
	}

	public function testAnAmbiguousIdentifierIsAConflict(): void {
		$this->history->method('page')->willThrowException(new MultipleObjectsReturnedException('two'));

		$response = $this->logsFor(uid: 'reader')->forObject($this->ref(), $this->createMock(ObjectOperationsInterface::class));

		$this->assertSame(409, $response->getStatus());
	}
	public function testAnAdministratorLooksTheObjectUpDirectlyInsteadOfThroughTheReaderScopedHistory(): void {
		$this->history->expects($this->never())->method('page');
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn(null);

		$response = $this->logsFor(uid: 'admin')->forObject($this->ref(), $objects);

		// The administrator's path looks the object up in its own register and schema; it is missing here.
		$this->assertSame(404, $response->getStatus());
	}
}
