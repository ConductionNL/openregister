<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\BackgroundJob\AuditExportSource;
use OCA\OpenRegister\Db\AuditTrail\AuditPageRequest;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailCriteria;
use OCA\OpenRegister\Tests\Unit\Controller\Support\AuditTrailControllerFactory;
use OCA\OpenRegister\Controller\AuditTrailController;
use OCA\OpenRegister\Controller\Support\AuditListParams;
use OCA\OpenRegister\BackgroundJob\AuditTrailExportJob;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\AuditTrailPageQuery;
use OCP\BackgroundJob\IJobList;
use OCA\OpenRegister\Service\Audit\AuditTrailQuery;
use OCA\OpenRegister\Service\Audit\ReadableAuditTrailLister;
use OCA\OpenRegister\Service\Audit\TrailPageOptions;
use OCA\OpenRegister\Service\AuditHashService;
use OCA\OpenRegister\Service\Export\ExportRunRecorder;
use OCA\OpenRegister\Service\LogService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class AuditTrailControllerTest extends TestCase {
	private AuditTrailController $controller;
	private IRequest&MockObject $request;
	private LogService&MockObject $logService;
	private AuditTrailMapper&MockObject $auditTrailMapper;
	private AuditHashService&MockObject $auditHashService;
	private IUserSession&MockObject $userSession;
	private IGroupManager&MockObject $groupManager;
	private AuditTrailPageQuery&MockObject $pageQuery;
	private IJobList&MockObject $jobList;

	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->logService = $this->createMock(LogService::class);
		$this->auditTrailMapper = $this->createMock(AuditTrailMapper::class);
		$this->auditHashService = $this->createMock(AuditHashService::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->pageQuery = $this->createMock(AuditTrailPageQuery::class);
		$this->jobList = $this->createMock(IJobList::class);
		// The masking of explicit-reveal values has its own test; here it passes the entries through.
		$this->logService->method('maskExplicitReveal')->willReturnArgument(0);

		// Default: an authenticated admin so the requireAdmin() gate on
		// export()/clearAll() lets the happy-path assertions through. Tests
		// that exercise non-admin rejection can override these expectations.
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->with('admin')->willReturn(true);

		$this->controller = AuditTrailControllerFactory::create(
			'openregister',
			$this->request,
			$this->logService,
			$this->auditTrailMapper,
			$this->auditHashService,
			$this->userSession,
			$this->groupManager,
			$this->createMock(ReadableAuditTrailLister::class),
			new \OCA\OpenRegister\Service\Audit\AuditTrailPageService(new AuditExportSource($this->pageQuery, $this->logService), $this->jobList),
			$this->createMock(\OCA\OpenRegister\Service\Audit\ObjectHistoryForReaders::class)
		);
	}

	public function testIndexSuccess(): void {
		$this->request->method('getParams')->willReturn([]);
		$this->logService->method('getAllLogs')->willReturn([]);
		$this->logService->method('countAllLogs')->willReturn(0);

		$result = $this->controller->index();

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertArrayHasKey('results', $data);
		$this->assertArrayHasKey('total', $data);
	}

	/**
	 * The audit page's register, schema and period reach the list query.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-the-audit-trail-page-browses-filters-and-exports-entries-req-ads-001
	 */
	public function testIndexFiltersOnRegisterSchemaAndPeriod(): void {
		$this->request->method('getParams')->willReturn([
			'limit' => '50',
			'action' => 'update',
			'register' => '32',
			'schema' => '46',
			'dateFrom' => '2026-11-25T08:00:00.000+01:00',
			'dateTo' => '2026-11-26',
		]);
		$expected = [
			'action' => 'update',
			'register' => 32,
			'schema' => 46,
			'created' => ['gte' => '2026-11-25 07:00:00', 'lte' => '2026-11-26 23:59:59'],
			// REQ-HSA-011: record history unless another category is asked.
			'category' => 'domain',
		];
		$this->logService->expects($this->once())->method('getAllLogs')
			->with($this->callback(fn (array $params): bool => $params['filters'] === $expected))
			->willReturn([]);
		$this->logService->expects($this->once())->method('countAllLogs')->with($expected)->willReturn(0);

		$this->assertSame(200, $this->controller->index()->getStatus());
	}

	/**
	 * `from`/`to` name the period as well; a register or schema that is not an id is no filter.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-the-audit-trail-page-browses-filters-and-exports-entries-req-ads-001
	 */
	public function testIndexReadsFromAndToAndIgnoresAScopeThatIsNotAnId(): void {
		$this->request->method('getParams')->willReturn([
			'register' => 'my-register',
			'schema' => '',
			'from' => '2026-11-25',
		]);
		$this->logService->expects($this->once())->method('countAllLogs')
			->with(['created' => ['gte' => '2026-11-25 00:00:00'], 'category' => 'domain'])
			->willReturn(0);
		$this->logService->method('getAllLogs')->willReturn([]);

		$this->assertSame(200, $this->controller->index()->getStatus());
	}

	/**
	 * A bound that is not a date is refused, not dropped: a dropped bound answers the whole trail.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-the-audit-trail-page-browses-filters-and-exports-entries-req-ads-001
	 */
	public function testIndexRefusesAPeriodThatIsNotADate(): void {
		$this->request->method('getParams')->willReturn([
			'dateFrom' => 'Wed Nov 25 2026 01:30:31 GMT+0000 (Coordinated Universal Time)',
		]);
		$this->logService->expects($this->never())->method('getAllLogs');

		$result = $this->controller->index();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $result->getStatus());
		$this->assertStringContainsString('is not a date', $result->getData()['error']);
	}

	public function testShowSuccess(): void {
		$log = ['id' => 1, 'action' => 'create'];
		$this->logService->method('getLog')->willReturn($log);

		$result = $this->controller->show(1);

		$this->assertEquals(200, $result->getStatus());
	}

	public function testShowNotFound(): void {
		$this->logService->method('getLog')
			->willThrowException(new DoesNotExistException('Not found'));

		$result = $this->controller->show(999);

		$this->assertEquals(404, $result->getStatus());
		$data = $result->getData();
		$this->assertEquals('Audit trail not found', $data['error']);
	}

	public function testObjectsSuccess(): void {
		$this->request->method('getParams')->willReturn([]);
		$this->logService->method('getLogs')->willReturn([]);
		$this->logService->method('count')->willReturn(0);

		$result = $this->controller->objects('reg1', 'schema1', 'obj1');

		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertArrayHasKey('results', $data);
		$this->assertArrayHasKey('total', $data);
	}

	/**
	 * #3976: an administrator's read of a purpose-bound object's history needs the purpose the object GET needs.
	 *
	 * @return void
	 */
	public function testObjectsRefusesAnAdministratorWithoutAPurpose(): void {
		$this->request->method('getParams')->willReturn([]);
		$history = $this->createMock(\OCA\OpenRegister\Service\Audit\ObjectHistoryForReaders::class);
		$history->expects($this->once())->method('enforcePurposeOnRoute')->with('reg1', 'schema1')
			->willThrowException(new \OCA\OpenRegister\Service\Audit\PurposeRefusedException(rule: 'purpose-missing', reason: 'Name a purpose.'));
		$this->logService->expects($this->never())->method('getLogs');
		$controller = AuditTrailControllerFactory::create(
			'openregister',
			$this->request,
			$this->logService,
			$this->auditTrailMapper,
			$this->auditHashService,
			$this->userSession,
			$this->groupManager,
			$this->createMock(ReadableAuditTrailLister::class),
			new \OCA\OpenRegister\Service\Audit\AuditTrailPageService(new AuditExportSource($this->pageQuery, $this->logService), $this->jobList),
			$history
		);

		$result = $controller->objects('reg1', 'schema1', 'obj1');

		$this->assertEquals(403, $result->getStatus());
	}//end testObjectsRefusesAnAdministratorWithoutAPurpose()

	public function testObjectsInvalidArgument(): void {
		$this->request->method('getParams')->willReturn([]);
		$this->logService->method('getLogs')
			->willThrowException(new \InvalidArgumentException('Bad input'));

		$result = $this->controller->objects('reg1', 'schema1', 'obj1');

		$this->assertEquals(400, $result->getStatus());
	}

	public function testObjectsNotFound(): void {
		$this->request->method('getParams')->willReturn([]);
		$this->logService->method('getLogs')
			->willThrowException(new DoesNotExistException('Not found'));

		$result = $this->controller->objects('reg1', 'schema1', 'obj1');

		$this->assertEquals(404, $result->getStatus());
	}

	public function testObjectsReturns409ForAnAmbiguousIdentifier(): void {
		// #4037: a slug two objects of the register and schema hold answers 409 like the
		// object routes, and names neither object.
		$this->request->method('getParams')->willReturn([]);
		$this->logService->method('getLogs')
			->willThrowException(new \OCP\AppFramework\Db\MultipleObjectsReturnedException('two objects'));

		$result = $this->controller->objects('28', '68', 'dubbel');

		$this->assertEquals(409, $result->getStatus());
		$this->assertEquals('ambiguous-identifier', $result->getData()['error']);
		$this->assertEquals('Identifier "dubbel" matches more than one object in this register and schema', $result->getData()['message']);
	}

	public function testExportSuccess(): void {
		$this->request->method('getParams')->willReturn([]);
		$this->request->method('getParam')
			->willReturnMap([
				['format', 'csv', 'csv'],
				['includeChanges', true, true],
				['includeMetadata', false, false],
			]);

		$this->logService->method('exportLogs')->willReturn([
			'content' => 'csv-content',
			'filename' => 'export.csv',
			'contentType' => 'text/csv',
		]);

		$result = $this->controller->export();

		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertTrue($data['success']);
	}

	/**
	 * The whole-list export answers the file inline: content, filename, contentType and size, in that order,
	 * and a size of 0 when the content is not a string.
	 *
	 * @return void
	 */
	public function testTheWholeListExportAnswersTheFileFieldsInOrder(): void {
		$this->request->method('getParams')->willReturn([]);
		$this->request->method('getParam')
			->willReturnMap([
				['format', 'csv', 'csv'],
				['includeChanges', true, true],
				['includeMetadata', false, false],
			]);
		$this->logService->method('exportLogs')->willReturnOnConsecutiveCalls(
			['content' => 'csv-content', 'filename' => 'export.csv', 'contentType' => 'text/csv'],
			['content' => null, 'filename' => 'empty.csv', 'contentType' => 'text/csv']
		);

		$this->assertSame(
			['success' => true, 'data' => ['content' => 'csv-content', 'filename' => 'export.csv', 'contentType' => 'text/csv', 'size' => 11]],
			$this->controller->export()->getData()
		);
		$this->assertSame(0, $this->controller->export()->getData()['data']['size']);
	}

	/**
	 * Request parameters that steer paging, routing or the category never reach the list as filters.
	 *
	 * @return void
	 */
	public function testSystemParametersAreNotFilters(): void {
		$params = ['_limit' => 5, 'page' => 2, 'action' => 'update', 'cursor' => 'x', 'category' => 'domain', 'user' => 'anna', 0 => 'zero'];

		$this->assertSame(
			['action' => 'update', 'user' => 'anna', 0 => 'zero'],
			(new AuditListParams(request: $this->request, dates: new \OCA\OpenRegister\Service\DateTimeNormalizer(new \Psr\Log\NullLogger())))->buildFiltersFromParams(params: $params)
		);
	}

	public function testExportInvalidFormat(): void {
		$this->request->method('getParams')->willReturn([]);
		$this->request->method('getParam')
			->willReturnMap([
				['format', 'csv', 'invalid'],
				['includeChanges', true, true],
				['includeMetadata', false, false],
			]);

		$this->logService->method('exportLogs')
			->willThrowException(new \InvalidArgumentException('Bad format'));

		$result = $this->controller->export();

		$this->assertEquals(400, $result->getStatus());
	}

	public function testExportGeneralException(): void {
		$this->request->method('getParams')->willReturn([]);
		$this->request->method('getParam')
			->willReturnMap([
				['format', 'csv', 'csv'],
				['includeChanges', true, true],
				['includeMetadata', false, false],
			]);

		$this->logService->method('exportLogs')
			->willThrowException(new \Exception('Export error'));

		$result = $this->controller->export();

		$this->assertEquals(500, $result->getStatus());
	}

	// ── Immutability enforcement tests ──

	/**
	 * A PUT on an audit entry is refused with 405 and its message, and the entry is not touched.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#reject-audit-trail-modification-via-put
	 */
	public function testUpdateReturns405(): void {
		$this->auditTrailMapper->expects($this->never())->method('update');
		$this->auditTrailMapper->expects($this->never())->method('insert');

		$result = $this->controller->update(1);

		$this->assertEquals(Http::STATUS_METHOD_NOT_ALLOWED, $result->getStatus());
		$data = $result->getData();
		$this->assertEquals('Audit trail entries cannot be modified', $data['error']);
	}

	/**
	 * A DELETE on an audit entry is refused with 405 and its message, and the entry is not touched.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#reject-audit-trail-deletion-via-api
	 */
	public function testDestroyReturns405(): void {
		$this->auditTrailMapper->expects($this->never())->method('delete');
		$this->auditTrailMapper->expects($this->never())->method('update');

		$result = $this->controller->destroy(1);

		$this->assertEquals(Http::STATUS_METHOD_NOT_ALLOWED, $result->getStatus());
		$data = $result->getData();
		$this->assertEquals('Audit trail entries cannot be deleted', $data['error']);
	}

	// ── Verification endpoint tests ──

	public function testVerifySuccess(): void {
		$this->request->method('getParam')
			->willReturnMap([
				['from', null, null],
				['to', null, null],
			]);

		$this->auditHashService->method('verifyChain')->willReturn([
			'valid' => true,
			'entriesVerified' => 50,
			'brokenAt' => null,
			'skippedNullHashes' => 0,
		]);

		$result = $this->controller->verify();

		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertTrue($data['valid']);
		$this->assertEquals(50, $data['entriesVerified']);
	}

	public function testVerifyTypedFailureKeepsItsStatus(): void {
		$this->request->method('getParam')
			->willReturnMap([
				['from', null, null],
				['to', null, null],
			]);
		$this->auditHashService->method('verifyChain')
			->willThrowException(new \InvalidArgumentException('from must not be after to'));

		$result = $this->controller->verify();

		$this->assertSame(400, $result->getStatus());
		$this->assertSame(['message' => 'from must not be after to', 'error' => 'invalid-argument'], $result->getData());
	}

	public function testIntegrityUntypedFailureIsAGeneric500(): void {
		$this->auditHashService->method('getIntegrityStatus')
			->willThrowException(new \RuntimeException('hash table missing'));

		$result = $this->controller->integrity();

		$this->assertSame(500, $result->getStatus());
		$this->assertSame(['error' => 'Internal server error'], $result->getData());
	}

	public function testVerifyWithRange(): void {
		$this->request->method('getParam')
			->willReturnMap([
				['from', null, '10'],
				['to', null, '20'],
			]);

		$this->auditHashService->method('verifyChain')->willReturn([
			'valid' => true,
			'entriesVerified' => 11,
			'brokenAt' => null,
			'skippedNullHashes' => 0,
			'range' => ['from' => 10, 'to' => 20],
		]);

		$result = $this->controller->verify();

		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertTrue($data['valid']);
	}

	public function testVerifyDetectsTamper(): void {
		$this->request->method('getParam')
			->willReturnMap([
				['from', null, null],
				['to', null, null],
			]);

		$this->auditHashService->method('verifyChain')->willReturn([
			'valid' => false,
			'entriesVerified' => 49,
			'brokenAt' => 50,
			'skippedNullHashes' => 0,
		]);

		$result = $this->controller->verify();

		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertFalse($data['valid']);
		$this->assertEquals(50, $data['brokenAt']);
	}

	// ── ProcessingActivities tests ──

	public function testProcessingActivitiesSuccess(): void {
		$this->request->method('getParam')
			->willReturnMap([
				['organisationId', null, null],
			]);

		$activities = [
			[
				'processingActivityId' => 'pa-001',
				'entryCount' => 10,
				'firstSeen' => '2025-01-01',
				'lastSeen' => '2025-12-31',
			],
		];

		$this->auditTrailMapper->method('getProcessingActivities')->willReturn($activities);

		$result = $this->controller->processingActivities();

		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertCount(1, $data);
		$this->assertEquals('pa-001', $data[0]['processingActivityId']);
	}

	public function testProcessingActivitiesEmpty(): void {
		$this->request->method('getParam')
			->willReturnMap([
				['organisationId', null, null],
			]);

		$this->auditTrailMapper->method('getProcessingActivities')->willReturn([]);

		$result = $this->controller->processingActivities();

		$this->assertEquals(200, $result->getStatus());
		$this->assertSame([], $result->getData());
	}

	// ── SubjectAuditTrail tests ──

	public function testSubjectAuditTrailSuccess(): void {
		$this->request->method('getParam')
			->willReturnMap([
				['identifier', null, '123456789'],
			]);

		$this->auditTrailMapper->method('findByIdentifier')->willReturn([
			'results' => [['schemaUuid' => 'schema-1', 'entries' => []]],
			'totalEntries' => 5,
		]);

		$result = $this->controller->subjectAuditTrail();

		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertEquals(5, $data['totalEntries']);
	}

	public function testSubjectAuditTrailMissingIdentifier(): void {
		$this->request->method('getParam')
			->willReturnMap([
				['identifier', null, null],
			]);

		$result = $this->controller->subjectAuditTrail();

		$this->assertEquals(400, $result->getStatus());
		$data = $result->getData();
		$this->assertEquals('identifier parameter is required', $data['error']);
	}

	public function testSubjectAuditTrailEmptyIdentifier(): void {
		$this->request->method('getParam')
			->willReturnMap([
				['identifier', null, ''],
			]);

		$result = $this->controller->subjectAuditTrail();

		$this->assertEquals(400, $result->getStatus());
	}

	// ── extractRequestParameters branch coverage ──

	public function testIndexWithUnderscoreLimitAndOffset(): void {
		$this->request->method('getParams')->willReturn([
			'_limit' => '5',
			'_offset' => '10',
		]);
		$this->logService->method('getAllLogs')->willReturn([]);
		$this->logService->method('countAllLogs')->willReturn(0);

		$result = $this->controller->index();

		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertEquals(5, $data['limit']);
		$this->assertEquals(10, $data['offset']);
	}

	public function testIndexWithPageCalculatesOffset(): void {
		$this->request->method('getParams')->willReturn([
			'page' => '3',
		]);
		$this->logService->method('getAllLogs')->willReturn([]);
		$this->logService->method('countAllLogs')->willReturn(0);

		$result = $this->controller->index();

		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertEquals(40, $data['offset']);
		$this->assertEquals(3, $data['page']);
	}

	public function testIndexWithUnderscorePageParam(): void {
		$this->request->method('getParams')->willReturn([
			'_page' => '2',
		]);
		$this->logService->method('getAllLogs')->willReturn([]);
		$this->logService->method('countAllLogs')->willReturn(0);

		$result = $this->controller->index();

		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertEquals(20, $data['offset']);
	}

	public function testIndexWithSortParam(): void {
		$this->request->method('getParams')->willReturn([
			'sort' => 'updated',
			'order' => 'ASC',
		]);
		$this->logService->method('getAllLogs')->willReturn([]);
		$this->logService->method('countAllLogs')->willReturn(0);

		$result = $this->controller->index();

		$this->assertEquals(200, $result->getStatus());
	}

	public function testIndexWithUnderscoreSortParam(): void {
		$this->request->method('getParams')->willReturn([
			'_sort' => 'action',
			'_order' => 'DESC',
		]);
		$this->logService->method('getAllLogs')->willReturn([]);
		$this->logService->method('countAllLogs')->willReturn(0);

		$result = $this->controller->index();

		$this->assertEquals(200, $result->getStatus());
	}

	public function testIndexWithSearchParam(): void {
		$this->request->method('getParams')->willReturn([
			'_search' => 'create',
		]);
		$this->logService->method('getAllLogs')->willReturn([]);
		$this->logService->method('countAllLogs')->willReturn(0);

		$result = $this->controller->index();

		$this->assertEquals(200, $result->getStatus());
	}

	public function testDestroyMultipleAlwaysReturns405Immutable(): void {
		// Audit trails are immutable: bulk-delete endpoint must return
		// 405 regardless of input. Replaces the legacy success/exception
		// tests that asserted 200/500 — production was changed to enforce
		// immutability per retrofit-annotate-openregister-2026-04-23 task 8.
		$this->request->method('getParams')->willReturn([]);
		$this->request->method('getParam')
			->willReturnMap([
				['ids', null, '1,2,3'],
			]);

		$result = $this->controller->destroyMultiple();

		$this->assertEquals(405, $result->getStatus());
		$this->assertArrayHasKey('error', $result->getData());
	}

	public function testStatisticsSuccess(): void {
		$counts = [
			'total' => 7,
			'create' => 4,
			'update' => 2,
			'delete' => 1,
			'read' => 0,
		];
		$this->auditTrailMapper->expects($this->once())
			->method('getActionCounts')
			->with(null, null)
			->willReturn($counts);

		$result = $this->controller->statistics();

		$this->assertEquals(200, $result->getStatus());
		$this->assertEquals($counts, $result->getData());
	}

	public function testStatisticsPassesRegisterAndSchemaScope(): void {
		$this->auditTrailMapper->expects($this->once())
			->method('getActionCounts')
			->with(3, 5)
			->willReturn(
				[
					'total' => 0,
					'create' => 0,
					'update' => 0,
					'delete' => 0,
					'read' => 0,
				]
			);

		$result = $this->controller->statistics(3, 5);

		$this->assertEquals(200, $result->getStatus());
	}

	public function testClearAllIsRefusedWith405(): void {
		// #1774: the audit trail is never cleared, like destroy() and destroyMultiple().
		$result = $this->controller->clearAll();

		$this->assertEquals(405, $result->getStatus());
		$this->assertSame(['error' => 'Audit trail entries cannot be deleted'], $result->getData());
	}

	public function testDestroyMultipleWithArrayIds(): void {
		// Same immutability semantics — array form ids[] also gets 405.
		$this->request->method('getParams')->willReturn([]);
		$this->request->method('getParam')
			->willReturnMap([
				['ids', null, ['1', '2', '3']],
			]);

		$result = $this->controller->destroyMultiple();

		$this->assertEquals(405, $result->getStatus());
	}

	// ── Wave-3 C6 admin-only gate (cross-tenant audit-trail leak) ──

	/**
	 * Build a fresh controller with a non-admin user for gate tests.
	 *
	 * The shared `setUp()` wires an admin user so the rest of the suite
	 * exercises the happy path. C6 tests need a non-admin (or anon)
	 * user, so we rebuild the controller with overridden mocks rather
	 * than fight the sticky `willReturn` already wired in setUp().
	 *
	 * @param IUser|null $user The user the session returns; null => anon.
	 * @param bool $isAdmin Whether $user is in the admin group.
	 */
	private function makeControllerWithUser(?IUser $user, bool $isAdmin): AuditTrailController {
		$session = $this->createMock(IUserSession::class);
		$groupMgr = $this->createMock(IGroupManager::class);
		$session->method('getUser')->willReturn($user);
		if ($user !== null) {
			$groupMgr->method('isAdmin')->with($user->getUID())->willReturn($isAdmin);
		}

		return AuditTrailControllerFactory::create(
			'openregister',
			$this->request,
			$this->logService,
			$this->auditTrailMapper,
			$this->auditHashService,
			$session,
			$groupMgr,
			$this->createMock(ReadableAuditTrailLister::class),
			new \OCA\OpenRegister\Service\Audit\AuditTrailPageService(new AuditExportSource($this->pageQuery, $this->logService), $this->jobList),
			$this->createMock(\OCA\OpenRegister\Service\Audit\ObjectHistoryForReaders::class)
		);
	}

	/**
	 * The caller's own readable trail needs a session: anonymous is 401 before anything is read.
	 *
	 * @return void
	 */
	public function testReadableReturns401WhenAnonymous(): void {
		$this->request->expects($this->never())->method('getParams');
		$controller = $this->makeControllerWithUser(null, false);

		$result = $controller->readable();

		$this->assertSame([401, ['error' => 'Authentication required']], [$result->getStatus(), $result->getData()]);
	}

	public function testIndexReturns401WhenAnonymous(): void {
		$controller = $this->makeControllerWithUser(null, false);

		$result = $controller->index();

		$this->assertEquals(401, $result->getStatus());
		$this->assertEquals('Authentication required', $result->getData()['error']);
	}

	/**
	 * @spec openspec/specs/audit-trail-immutable/spec.md#scenario-the-instance-wide-listings-stay-admin-only
	 */
	public function testIndexReturns403WhenNonAdmin(): void {
		$bob = $this->createMock(IUser::class);
		$bob->method('getUID')->willReturn('bob');
		$controller = $this->makeControllerWithUser($bob, false);

		$result = $controller->index();

		$this->assertEquals(403, $result->getStatus());
		$this->assertStringContainsString('for administrators and the auditor group', $result->getData()['error']);
	}

	public function testStatisticsReturns401WhenAnonymous(): void {
		$controller = $this->makeControllerWithUser(null, false);

		$result = $controller->statistics();

		$this->assertEquals(401, $result->getStatus());
	}

	/**
	 * @spec openspec/specs/audit-trail-immutable/spec.md#scenario-the-instance-wide-listings-stay-admin-only
	 */
	public function testStatisticsReturns403WhenNonAdmin(): void {
		$bob = $this->createMock(IUser::class);
		$bob->method('getUID')->willReturn('bob');
		$controller = $this->makeControllerWithUser($bob, false);

		$result = $controller->statistics();

		$this->assertEquals(403, $result->getStatus());
	}

	public function testStatisticsDoesNotInvokeMapperWhenForbidden(): void {
		$bob = $this->createMock(IUser::class);
		$bob->method('getUID')->willReturn('bob');
		$controller = $this->makeControllerWithUser($bob, false);

		$this->auditTrailMapper->expects($this->never())->method('getActionCounts');

		$controller->statistics();
	}

	public function testShowReturns401WhenAnonymous(): void {
		$controller = $this->makeControllerWithUser(null, false);

		$result = $controller->show(1);

		$this->assertEquals(401, $result->getStatus());
	}

	/**
	 * @spec openspec/specs/audit-trail-immutable/spec.md#scenario-the-instance-wide-listings-stay-admin-only
	 */
	public function testShowReturns403WhenNonAdmin(): void {
		$bob = $this->createMock(IUser::class);
		$bob->method('getUID')->willReturn('bob');
		$controller = $this->makeControllerWithUser($bob, false);

		$result = $controller->show(42);

		$this->assertEquals(403, $result->getStatus());
	}

	public function testShowDoesNotInvokeServiceWhenForbidden(): void {
		// Defence-in-depth check: a non-admin call must short-circuit
		// before the service is touched (no DB hit, no log read).
		$bob = $this->createMock(IUser::class);
		$bob->method('getUID')->willReturn('bob');
		$controller = $this->makeControllerWithUser($bob, false);

		$this->logService->expects($this->never())->method('getLog');

		$controller->show(42);
	}

	// ── IDOR gate: a non-admin reads an object's history only when they may read the object ──

	public function testObjectsReturns401WhenAnonymous(): void {
		$controller = $this->makeControllerWithUser(null, false);

		$result = $controller->objects('reg', 'schema', 'obj-uuid');

		$this->assertEquals(401, $result->getStatus());
	}

	public function testObjectsReturns404WhenNonAdminMayNotReadTheObject(): void {
		// The reader service is a mock answering null (object not readable),
		// which the controller must answer with the object GET's 404.
		$bob = $this->createMock(IUser::class);
		$bob->method('getUID')->willReturn('bob');
		$controller = $this->makeControllerWithUser($bob, false);

		$result = $controller->objects('reg', 'schema', 'obj-uuid');

		$this->assertEquals(404, $result->getStatus());
	}

	public function testObjectsDoesNotInvokeServiceWhenForbidden(): void {
		// A non-admin must be rejected before any audit log is read —
		// this is the IDOR fix: arbitrary object ids never reach the service.
		$bob = $this->createMock(IUser::class);
		$bob->method('getUID')->willReturn('bob');
		$controller = $this->makeControllerWithUser($bob, false);

		$this->logService->expects($this->never())->method('getLogs');

		$controller->objects('reg', 'schema', 'obj-uuid');
	}

	// ── IDOR gate: audit hash-chain verify is admin-only ──

	public function testVerifyReturns401WhenAnonymous(): void {
		$controller = $this->makeControllerWithUser(null, false);

		$result = $controller->verify();

		$this->assertEquals(401, $result->getStatus());
	}

	public function testVerifyReturns403WhenNonAdmin(): void {
		$bob = $this->createMock(IUser::class);
		$bob->method('getUID')->willReturn('bob');
		$controller = $this->makeControllerWithUser($bob, false);

		$result = $controller->verify();

		$this->assertEquals(403, $result->getStatus());
	}

	/**
	 * Nobody clears the audit trail: anonymous, a member and an admin all get 405 (#1774).
	 *
	 * @return void
	 */
	public function testClearAllIsRefusedToEveryCaller(): void {
		$bob = $this->createMock(IUser::class);
		$bob->method('getUID')->willReturn('bob');

		$this->assertSame(405, $this->makeControllerWithUser(null, false)->clearAll()->getStatus());
		$this->assertSame(405, $this->makeControllerWithUser($bob, false)->clearAll()->getStatus());
		$this->assertSame(405, $this->makeControllerWithUser($bob, true)->clearAll()->getStatus());
	}

	/**
	 * The chain's integrity status is admin-only too: anonymous is 401, a member 403, and the chain is not read.
	 *
	 * @return void
	 */
	public function testIntegrityIsRefusedToAnonymousAndNonAdminWithoutReadingTheChain(): void {
		$bob = $this->createMock(IUser::class);
		$bob->method('getUID')->willReturn('bob');
		$this->auditHashService->expects($this->never())->method('getIntegrityStatus');

		$this->assertSame(401, $this->makeControllerWithUser(null, false)->integrity()->getStatus());
		$this->assertSame(403, $this->makeControllerWithUser($bob, false)->integrity()->getStatus());
	}

	public function testVerifyDoesNotInvokeServiceWhenForbidden(): void {
		$bob = $this->createMock(IUser::class);
		$bob->method('getUID')->willReturn('bob');
		$controller = $this->makeControllerWithUser($bob, false);

		$this->auditHashService->expects($this->never())->method('verifyChain');

		$controller->verify();
	}

	/**
	 * With a cursor the list pages by keyset over the six filters and never
	 * counts: the page query is asked, the legacy count is not.
	 *
	 * @return void
	 */
	public function testIndexWithACursorPagesByKeysetOverTheFilters(): void {
		$this->request->method('getParams')->willReturn(
			['cursor' => '', 'actor' => 'anna', 'from' => '2026-10-07', 'to' => '2026-10-09', 'register' => '1', 'limit' => '2']
		);
		$entry = new AuditTrail();
		$entry->setId(2);
		$this->pageQuery->expects($this->once())->method('page')
			// REQ-HSA-011: the list reads record history unless asked for the administrative changes.
			->with(new AuditPageRequest(new AuditTrailCriteria(['actor' => 'anna', 'from' => '2026-10-07', 'to' => '2026-10-09', 'register' => '1', 'category' => 'domain'], null), 2, 0))
			->willReturn(['results' => [$entry], 'nextCursor' => 2]);
		$this->logService->expects($this->never())->method('countAllLogs');

		$response = $this->controller->index();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(2, $response->getData()['nextCursor']);
		$this->assertArrayNotHasKey('total', $response->getData());
	}

	/**
	 * A period that is not a date answers 400, not the unfiltered trail.
	 *
	 * @return void
	 */
	public function testIndexWithABadPeriodAnswers400(): void {
		$this->request->method('getParams')->willReturn(['cursor' => '', 'from' => 'gisteren']);
		$this->pageQuery->method('page')->willThrowException(new \InvalidArgumentException('"gisteren" is not a date.'));

		$this->assertSame(400, $this->controller->index()->getStatus());
	}

	/**
	 * A filtered export up to the inline limit answers the file in the request
	 * from exactly the selected rows.
	 *
	 * @return void
	 */
	public function testAFilteredExportAnswersTheSelectedRows(): void {
		$this->request->method('getParams')->willReturn(['actor' => 'anna']);
		$this->request->method('getParam')->willReturnCallback(static fn ($key, $default = null) => ($key === 'format' ? 'csv' : $default));
		$rows = [new AuditTrail(), new AuditTrail()];
		$this->pageQuery->method('collect')->willReturn(['results' => $rows, 'truncated' => false]);
		$this->logService->expects($this->once())->method('exportRows')
			->with('csv', $rows, ['includeChanges' => true])
			->willReturn(['content' => "id,hash,previousHash\n", 'filename' => 'audit.csv', 'contentType' => 'text/csv']);
		$this->jobList->expects($this->never())->method('add');

		$response = $this->controller->export();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(2, $response->getData()['data']['rows']);
		$this->assertSame(['content', 'filename', 'contentType', 'size', 'rows'], array_keys($response->getData()['data']));
		$this->assertSame(strlen("id,hash,previousHash\n"), $response->getData()['data']['size']);
	}

	/**
	 * The audit page names its period dateFrom/dateTo; the export reads them as from/to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-the-audit-trail-page-browses-filters-and-exports-entries-req-ads-001
	 */
	public function testAnExportReadsThePagesDateRange(): void {
		$this->request->method('getParams')->willReturn(['schema' => '46', 'action' => 'update', 'dateFrom' => '2026-11-25T00:00:00.000Z', 'dateTo' => '2026-11-26T23:00:00.000Z']);
		$this->request->method('getParam')->willReturnCallback(static fn ($key, $default = null) => ($key === 'format' ? 'csv' : $default));
		$this->pageQuery->expects($this->once())->method('collect')
			->with($this->callback(static fn ($criteria): bool => $criteria->filters === ['from' => '2026-11-25T00:00:00.000Z', 'to' => '2026-11-26T23:00:00.000Z', 'action' => 'update', 'schema' => '46']))
			->willReturn(['results' => [], 'truncated' => false]);
		$this->logService->method('exportRows')->willReturn(['content' => '', 'filename' => 'audit.csv', 'contentType' => 'text/csv']);

		$this->assertSame(200, $this->controller->export()->getStatus());
	}

	/**
	 * The settings view exports its own rows: the administrative category and
	 * the settings.* actions, read by the page query as a prefix.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-settings-change-audit/specs/apphost-settings-plane/spec.md#requirement-the-audit-page-lists-settings-changes
	 */
	public function testTheSettingsViewExportsOnlySettingsChanges(): void {
		$this->request->method('getParams')->willReturn(['category' => 'administrative', 'action' => 'settings.*']);
		$this->request->method('getParam')->willReturnCallback(static fn ($key, $default = null) => ($key === 'format' ? 'csv' : $default));
		$this->pageQuery->expects($this->once())->method('collect')
			->with($this->callback(static fn ($criteria): bool => $criteria->filters === ['actionPrefix' => 'settings.', 'category' => 'administrative']))
			->willReturn(['results' => [], 'truncated' => false]);
		$this->logService->method('exportRows')->willReturn(['content' => '', 'filename' => 'audit.csv', 'contentType' => 'text/csv']);

		$this->assertSame(200, $this->controller->export()->getStatus());
	}

	/**
	 * An unknown category does not narrow the export to anything.
	 *
	 * @return void
	 */
	public function testAnUnknownCategoryIsNotAnExportFilter(): void {
		$this->request->method('getParams')->willReturn(['category' => 'everything', 'actor' => 'anna']);
		$this->request->method('getParam')->willReturnCallback(static fn ($key, $default = null) => ($key === 'format' ? 'csv' : $default));
		$this->pageQuery->expects($this->once())->method('collect')
			->with($this->callback(static fn ($criteria): bool => $criteria->filters === ['actor' => 'anna']))
			->willReturn(['results' => [], 'truncated' => false]);
		$this->logService->method('exportRows')->willReturn(['content' => '', 'filename' => 'audit.csv', 'contentType' => 'text/csv']);

		$this->assertSame(200, $this->controller->export()->getStatus());
	}

	/**
	 * Past the inline limit the export is queued for the requester (202).
	 *
	 * @return void
	 */
	public function testALargeExportIsQueuedForTheRequester(): void {
		$this->request->method('getParams')->willReturn(['actor' => 'anna']);
		$this->request->method('getParam')->willReturnCallback(static fn ($key, $default = null) => ($key === 'format' ? 'json' : $default));
		$this->pageQuery->method('collect')->willReturn(['results' => [], 'truncated' => true]);
		$this->logService->expects($this->never())->method('exportRows');
		$this->jobList->expects($this->once())->method('add')->with(
			AuditTrailExportJob::class,
			$this->callback(static fn (array $arg): bool => $arg['actor'] === 'admin' && $arg['format'] === 'json' && $arg['filters'] === ['actor' => 'anna'])
		);

		$response = $this->controller->export();

		$this->assertSame(202, $response->getStatus());
		$this->assertTrue($response->getData()['queued']);
	}

	/**
	 * The scoped list's controller for a non-admin, over a lister that records its cursor.
	 *
	 * @param array      $params   The request parameters.
	 * @param array|null $captured Filled with the cursor the lister was handed.
	 *
	 * @return AuditTrailController The controller.
	 */
	private function readableController(array $params, ?array &$captured): AuditTrailController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn($params);
		$request->method('getParam')->willReturnCallback(static fn (string $key, $default = null) => ($params[$key] ?? $default));

		$lister = $this->createMock(ReadableAuditTrailLister::class);
		$lister->method('query')->willReturnCallback(static fn (array $filters = [], ?string $search = null): AuditTrailQuery => new AuditTrailQuery($filters, $search));
		$lister->method('page')->willReturnCallback(
			static function (?string $userId, TrailPageOptions $options) use (&$captured): array {
				$captured = ['cursor' => $options->cursor, 'filters' => $options->query->filters];

				return ['results' => [], 'limit' => $options->limit, 'cursor' => $options->cursor, 'nextCursor' => null];
			}
		);

		$bob = $this->createMock(IUser::class);
		$bob->method('getUID')->willReturn('bob');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($bob);

		return AuditTrailControllerFactory::create(
			'openregister',
			$request,
			$this->logService,
			$this->auditTrailMapper,
			$this->auditHashService,
			$session,
			$this->createMock(IGroupManager::class),
			$lister,
			new \OCA\OpenRegister\Service\Audit\AuditTrailPageService(new AuditExportSource($this->pageQuery, $this->logService), $this->jobList),
			$this->createMock(\OCA\OpenRegister\Service\Audit\ObjectHistoryForReaders::class)
		);
	}

	public function testTheScopedListIsHandedTheSealedCursorAsGiven(): void {
		$captured = null;
		$this->readableController(params: ['cursor' => 'sealed-abc'], captured: $captured)->readable();

		$this->assertSame('sealed-abc', $captured['cursor']);
	}

	public function testTheScopedListTakesNoOffsetAsTheStart(): void {
		$captured = null;
		$this->readableController(params: ['offset' => '40'], captured: $captured)->readable();

		$this->assertNull($captured['cursor']);
	}

	public function testTheScopedListStartsAtTheTopWithoutACursor(): void {
		$captured = null;
		$this->readableController(params: [], captured: $captured)->readable();

		$this->assertNull($captured['cursor']);
	}

	public function testTheCursorIsNotAlsoAFilter(): void {
		$captured = null;
		$this->readableController(params: ['cursor' => 'sealed-abc', '_cursor' => 'sealed-abc', 'object_uuid' => 'u1'], captured: $captured)->readable();

		$this->assertSame(['object_uuid' => 'u1'], $captured['filters']);
	}

	public function testAnObjectFilterReachesTheScopedList(): void {
		$captured = null;
		$this->readableController(params: ['object_uuid' => 'u1'], captured: $captured)->readable();

		$this->assertSame(['object_uuid' => 'u1'], $captured['filters']);
	}
}
