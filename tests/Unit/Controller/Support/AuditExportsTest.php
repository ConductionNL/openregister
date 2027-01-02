<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\AuditExports;
use OCA\OpenRegister\Controller\Support\AuditTrailControllerServices;
use OCA\OpenRegister\Controller\Support\AuditTrailLog;
use OCA\OpenRegister\Controller\Support\AuditTrailLogHashing;
use OCA\OpenRegister\Controller\Support\AuditTrailLogging;
use OCA\OpenRegister\Controller\Support\AuditTrailReading;
use OCA\OpenRegister\Controller\Support\AuditTrailMappers;
use OCA\OpenRegister\Controller\Support\AuditTrailPlatform;
use OCA\OpenRegister\Controller\Support\AuditTrailReaders;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Service\Audit\AuditTrailPageService;
use OCA\OpenRegister\Service\Audit\AuditTrailQuery;
use OCA\OpenRegister\Service\Audit\ObjectHistoryForReaders;
use OCA\OpenRegister\Service\Audit\ReadableAuditTrailLister;
use OCA\OpenRegister\Service\AuditHashService;
use OCA\OpenRegister\Service\LogService;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The audit export answers: the whole log, a file, a queued job and the refusals.
 */
class AuditExportsTest extends TestCase {

	/** @var LogService&MockObject */
	private $logService;

	/** @var AuditTrailPageService&MockObject */
	private $auditPage;

	/** @var IRequest&MockObject */
	private $request;

	/** @var IUserSession&MockObject */
	private $userSession;

	private AuditExports $exports;

	protected function setUp(): void {
		parent::setUp();
		$this->logService = $this->createMock(LogService::class);
		$this->auditPage = $this->createMock(AuditTrailPageService::class);
		$this->request = $this->createMock(IRequest::class);
		$this->userSession = $this->createMock(IUserSession::class);

		$services = new AuditTrailControllerServices(
			mappers: new AuditTrailMappers(auditTrailMapper: $this->createMock(AuditTrailMapper::class)),
			log: new AuditTrailLog(
				reading: new AuditTrailReading(
					readableLister: $this->createMock(ReadableAuditTrailLister::class),
					auditPage: $this->auditPage
				),
				logging: new AuditTrailLogging(
					log: new AuditTrailLogHashing(
						logService: $this->logService,
						auditHashService: $this->createMock(AuditHashService::class)
					),
					logger: new NullLogger()
				)
			),
			readers: new AuditTrailReaders(historyForReaders: $this->createMock(ObjectHistoryForReaders::class), revealMasker: null),
			platform: new AuditTrailPlatform(userSession: $this->userSession, groupManager: $this->createMock(IGroupManager::class)),
		);
		$this->exports = new AuditExports(services: $services, request: $this->request);
	}

	public function testAllAnswersTheContentWithItsSize(): void {
		$this->request->method('getParams')->willReturn(['search' => 'login']);
		$this->request->method('getParam')->willReturn(false);
		$this->logService->expects($this->once())->method('exportLogs')
			->with('csv', $this->callback(static fn (array $c): bool => $c['search'] === 'login' && $c['includeChanges'] === true && $c['includeMetadata'] === false))
			->willReturn(['content' => 'abcd', 'filename' => 'a.csv', 'contentType' => 'text/csv']);

		$response = $this->exports->all(format: 'csv', includeChanges: true);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['success' => true, 'data' => ['content' => 'abcd', 'filename' => 'a.csv', 'contentType' => 'text/csv', 'size' => 4]], $response->getData());
	}

	public function testAllRefusesAnUnknownFormatWith400(): void {
		$this->request->method('getParams')->willReturn([]);
		$this->logService->method('exportLogs')->willThrowException(new \InvalidArgumentException('nope'));

		$response = $this->exports->all(format: 'zip', includeChanges: true);

		$this->assertSame(400, $response->getStatus());
		$this->assertSame('Invalid export format: nope', $response->getData()['error']);
	}

	public function testAllLetsOtherFailuresThrough(): void {
		$this->request->method('getParams')->willReturn([]);
		$this->logService->method('exportLogs')->willThrowException(new \RuntimeException('boom'));

		$this->expectException(\RuntimeException::class);
		$this->exports->all(format: 'csv', includeChanges: true);
	}

	public function testPageAnswersTheFileInline(): void {
		$this->request->method('getParams')->willReturn([]);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession->method('getUser')->willReturn($user);
		$this->auditPage->method('query')->willReturn(new AuditTrailQuery());
		$this->auditPage->expects($this->once())->method('export')
			->with($this->anything(), 'json', false, 'alice')
			->willReturn(['queued' => false, 'rows' => 3, 'file' => ['content' => 'xyz', 'filename' => 'f.json', 'contentType' => 'application/json']]);

		$response = $this->exports->page(format: 'json', includeChanges: false);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['content' => 'xyz', 'filename' => 'f.json', 'contentType' => 'application/json', 'size' => 3, 'rows' => 3], $response->getData()['data']);
	}

	public function testPageQueuesALargeExportWith202(): void {
		$this->request->method('getParams')->willReturn([]);
		$this->auditPage->method('query')->willReturn(new AuditTrailQuery());
		$this->auditPage->method('export')->willReturn(['queued' => true, 'rows' => 0, 'file' => null]);

		$response = $this->exports->page(format: 'csv', includeChanges: true);

		$this->assertSame(202, $response->getStatus());
		$this->assertTrue($response->getData()['queued']);
		$this->assertStringContainsString('The export runs in the background', $response->getData()['message']);
	}

	public function testPageRefusesAnUnknownFormatWith400(): void {
		$this->request->method('getParams')->willReturn([]);
		$this->auditPage->method('query')->willReturn(new AuditTrailQuery());
		$this->auditPage->method('export')->willThrowException(new \InvalidArgumentException('bad format'));

		$response = $this->exports->page(format: 'zip', includeChanges: true);

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'bad format'], $response->getData());
	}
}
