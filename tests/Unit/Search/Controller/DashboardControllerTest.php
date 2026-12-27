<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Controller;

use OCA\OpenRegister\Search\Controller\DashboardController;
use DateTime;
use OCA\OpenRegister\Search\Service\ActivityWindow;
use OCA\OpenRegister\Search\Service\DashboardAuditReads;
use OCA\OpenRegister\Search\Service\DashboardPeriod;
use OCA\OpenRegister\Search\Service\DashboardScope;
use OCA\OpenRegister\Search\Service\DashboardService;
use OCA\OpenRegister\Search\Service\DashboardSizes;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class DashboardControllerTest extends TestCase {
	private DashboardController $controller;
	private IRequest&MockObject $request;
	private DashboardService&MockObject $dashboardService;
	private DashboardSizes&MockObject $sizes;
	private DashboardAuditReads&MockObject $auditReads;
	private LoggerInterface&MockObject $logger;
	private IUserSession&MockObject $userSession;
	private IGroupManager&MockObject $groupManager;

	/**
	 * The query parameters the mocked request carries, as HTTP sends them (strings).
	 *
	 * @var array<string, mixed>
	 */
	private array $params = [];

	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		// Like IRequest::getParam(): the carried value, else the default.
		$this->request->method('getParam')->willReturnCallback(
			fn (string $name, mixed $default = null): mixed => array_key_exists($name, $this->params) ? $this->params[$name] : $default
		);
		$this->dashboardService = $this->createMock(DashboardService::class);
		$this->sizes = $this->createMock(DashboardSizes::class);
		$this->auditReads = $this->createMock(DashboardAuditReads::class);
		$this->dashboardService->method('sizes')->willReturn($this->sizes);
		$this->dashboardService->method('auditReads')->willReturn($this->auditReads);
		$this->dashboardService->method('countingPairsOnce')->willReturnCallback(static fn (callable $work): mixed => $work());
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);

		// The dashboard analytics aggregate tenant-wide data and are admin-only;
		// default to an admin so the happy-path tests exercise the payloads.
		$admin = $this->createMock(IUser::class);
		$admin->method('getUID')->willReturn('admin');
		$this->userSession->method('getUser')->willReturn($admin);
		$this->groupManager->method('isAdmin')->willReturn(true);

		$this->controller = new DashboardController(
			$this->request,
			new \OCA\OpenRegister\Search\Controller\Support\DashboardControllerServices(
				$this->dashboardService,
				new \OCA\OpenRegister\Controller\Support\ControllerSession($this->userSession, $this->groupManager, $this->logger)
			)
		);
	}

	/**
	 * The dashboard counts never cover more than the caller may read: a signed-in
	 * non-admin is refused every count and chart, and nothing is aggregated for them.
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#REQ-ADS-002
	 */
	public function testAnalyticsEndpointsRejectNonAdmin(): void {
		$bob = $this->createMock(IUser::class);
		$bob->method('getUID')->willReturn('bob');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($bob);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn(false);

		$controller = new DashboardController(
			$this->request,
			new \OCA\OpenRegister\Search\Controller\Support\DashboardControllerServices(
				$this->dashboardService,
				new \OCA\OpenRegister\Controller\Support\ControllerSession($session, $groupManager, $this->logger)
			)
		);

		// None of the tenant-wide aggregations must be computed for a non-admin.
		$this->dashboardService->expects($this->never())->method($this->anything());

		$this->assertEquals(403, $controller->index()->getStatus());
		$this->assertEquals(403, $controller->calculate()->getStatus());
		$this->assertEquals(403, $controller->getAuditTrailActionChart()->getStatus());
		$this->assertEquals(403, $controller->getObjectsByRegisterChart()->getStatus());
		$this->assertEquals(403, $controller->getObjectsBySchemaChart()->getStatus());
		$this->assertEquals(403, $controller->getObjectsBySizeChart()->getStatus());
		$this->assertEquals(403, $controller->getAuditTrailStatistics()->getStatus());
		$this->assertEquals(403, $controller->getAuditTrailActionDistribution()->getStatus());
		$this->assertEquals(403, $controller->getMostActiveObjects()->getStatus());
		$this->assertEquals(403, $controller->getPanels()->getStatus());
	}

	public function testPage(): void {
		$result = $this->controller->page();
		$this->assertInstanceOf(TemplateResponse::class, $result);
		$this->assertSame('index', $result->getTemplateName());
		$this->assertSame('openregister', $result->getApp());
		$this->assertSame(
			"'self'",
			\OCA\OpenRegister\Tests\Unit\Controller\UiControllerTest::connectSources(policy: $result->getContentSecurityPolicy()->buildPolicy())
		);
	}

	/**
	 * The SPA catch-all serves the same shell as page().
	 *
	 * `dashboard#catchAll` at GET /{path} is what lets a deep link such as
	 * /registers reach the SPA at all; before it, only `/` was routed and every
	 * sub-path 404'd at the server, which is why this app ran on hash routing.
	 * Asserting equality with page() rather than merely "returns a response"
	 * pins the delegation, so a rewrite that stops delegating has to say so.
	 */
	public function testCatchAllServesTheSameShellAsPage(): void {
		$result = $this->controller->catchAll();

		$this->assertInstanceOf(TemplateResponse::class, $result);
		$this->assertEquals($this->controller->page()->getTemplateName(), $result->getTemplateName());
		$this->assertEquals($this->controller->page()->getRenderAs(), $result->getRenderAs());
	}

	public function testIndexSuccess(): void {
		$this->request->method('getParams')->willReturn([]);
		$this->dashboardService->method('getRegistersWithSchemas')->willReturn([]);

		$result = $this->controller->index();

		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertArrayHasKey('registers', $data);
	}

	/**
	 * @spec openspec/changes/archive/2026-11-30-dashboard-totals-only-read/tasks.md#task-1.2
	 */
	public function testIndexHandsTheTotalsOnlyFlagToTheService(): void {
		$this->request->method('getParams')->willReturn(['_totals' => '1', 'registerId' => 5]);
		$this->dashboardService->expects($this->never())->method('getRegistersWithSchemas');
		$this->dashboardService->expects($this->once())->method('getDashboardTotals')
			->with(5, null)->willReturn([['id' => 'totals'], ['id' => 'orphaned']]);

		$result = $this->controller->index();

		$this->assertEquals(200, $result->getStatus());
		$this->assertSame(['registers' => [['id' => 'totals'], ['id' => 'orphaned']]], $result->getData());
	}

	/**
	 * @spec openspec/changes/archive/2026-11-30-dashboard-totals-only-read/tasks.md#task-1.2
	 */
	public function testIndexWithoutTheFlagAsksForTheFullAnswer(): void {
		$this->request->method('getParams')->willReturn([]);
		$this->dashboardService->expects($this->never())->method('getDashboardTotals');
		$this->dashboardService->expects($this->once())->method('getRegistersWithSchemas')
			->with(null, null, false)->willReturn([]);

		$this->controller->index();
	}

	/**
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-dashboard-read-can-carry-schema-ids-with-their-statistics-only
	 */
	public function testIndexHandsTheSchemaStatsOnlyFlagToTheService(): void {
		$this->request->method('getParams')->willReturn(['_schemas' => 'stats', 'schemaId' => 7]);
		$this->dashboardService->expects($this->never())->method('getDashboardTotals');
		$this->dashboardService->expects($this->once())->method('getRegistersWithSchemas')
			->with(null, 7, true)->willReturn([['id' => 'totals']]);

		$result = $this->controller->index();

		$this->assertSame(['registers' => [['id' => 'totals']]], $result->getData());
	}

	/**
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-dashboard-read-can-carry-schema-ids-with-their-statistics-only
	 */
	public function testSchemaStatsOnlyAcceptsOnlyStats(): void {
		foreach (['stats', 'STATS', ' stats '] as $yes) {
			$this->assertTrue(DashboardController::isSchemaStatsOnly($yes), $yes);
		}
		foreach (['', '1', 'true', 'ids', 'full'] as $no) {
			$this->assertFalse(DashboardController::isSchemaStatsOnly($no), $no);
		}
	}

	/**
	 * @spec openspec/changes/archive/2026-11-30-dashboard-totals-only-read/tasks.md#task-1.2
	 */
	public function testTotalsOnlyAcceptsTheUsualTruthyWords(): void {
		foreach (['1', 'true', 'TRUE', 'yes', ' on '] as $yes) {
			$this->assertTrue(DashboardController::isTotalsOnly($yes), $yes);
		}
		foreach (['', '0', 'false', 'no', 'totals'] as $no) {
			$this->assertFalse(DashboardController::isTotalsOnly($no), $no);
		}
	}

	public function testIndexPassesOnlyTheScopeAndNotThePagingParameters(): void {
		$this->request->method('getParams')->willReturn(['registerId' => 3, 'schemaId' => 4, 'limit' => 5, 'offset' => 6, 'page' => 2, '_route' => 'r', 'id' => 9]);
		$this->dashboardService->expects($this->once())->method('getRegistersWithSchemas')
			->with(3, 4, false)->willReturn([['id' => 3]]);

		$this->assertSame(['registers' => [['id' => 3]]], $this->controller->index()->getData());
	}

	public function testAFailedTotalsReadAnswers500WithItsMessage(): void {
		$this->request->method('getParams')->willReturn(['_totals' => 'yes']);
		$this->dashboardService->method('getDashboardTotals')->willThrowException(new \Exception('totals down'));

		$result = $this->controller->index();

		$this->assertSame(500, $result->getStatus());
		$this->assertSame(['error' => 'totals down'], $result->getData());
	}

	public function testIndexException(): void {
		$this->request->method('getParams')->willReturn([]);
		$this->dashboardService->method('getRegistersWithSchemas')
			->willThrowException(new \Exception('Error'));

		$result = $this->controller->index();

		$this->assertEquals(500, $result->getStatus());
		$this->assertSame(['error' => 'Error'], $result->getData());
	}

	public function testCalculateSuccess(): void {
		$this->sizes->method('calculate')->willReturn(['status' => 'success']);

		$result = $this->controller->calculate(1, 2);

		$this->assertEquals(200, $result->getStatus());
		$this->assertSame(['status' => 'success'], $result->getData(), 'the calculation result is the body');
	}

	public function testCalculateException(): void {
		$this->sizes->method('calculate')
			->willThrowException(new \Exception('Error'));

		$result = $this->controller->calculate();

		$this->assertEquals(500, $result->getStatus());
		$data = $result->getData();
		$this->assertEquals('error', $data['status']);
		// The failure body is `{status, message, timestamp}`, the timestamp ISO-8601.
		$this->assertSame(['status', 'message', 'timestamp'], array_keys($data));
		$this->assertSame('Error', $data['message']);
		$this->assertNotFalse(\DateTime::createFromFormat(\DateTimeInterface::ATOM, $data['timestamp']));
	}

	public function testCalculateForAnUnknownRegisterAnswers404(): void {
		$miss = new \Exception('Register not found: no row 99', 0, new \OCP\AppFramework\Db\DoesNotExistException('no row 99'));
		$this->sizes->method('calculate')
			->willThrowException(new \Exception('Size calculation failed: ' . $miss->getMessage(), 0, $miss));

		$result = $this->controller->calculate(99);

		$this->assertEquals(404, $result->getStatus());
		$this->assertSame(['error' => 'Register not found'], $result->getData());
	}

	public function testCalculateForAnUnknownSchemaAnswers404(): void {
		$miss = new \Exception('Schema not found or invalid: no row 98', 0, new \OCP\AppFramework\Db\DoesNotExistException('no row 98'));
		$this->sizes->method('calculate')
			->willThrowException(new \Exception('Size calculation failed: ' . $miss->getMessage(), 0, $miss));

		$result = $this->controller->calculate(null, 98);

		$this->assertEquals(404, $result->getStatus());
		$this->assertSame(['error' => 'Schema not found'], $result->getData());
	}

	public function testCalculateForASchemaOfAnotherRegisterStaysAFailure(): void {
		$refusal = new \Exception('Schema not found or invalid: Schema does not belong to the specified register', 0, new \Exception('Schema does not belong to the specified register'));
		$this->sizes->method('calculate')
			->willThrowException(new \Exception('Size calculation failed: ' . $refusal->getMessage(), 0, $refusal));

		$this->assertEquals(500, $this->controller->calculate(1, 2)->getStatus());
	}

	public function testGetAuditTrailActionChartSuccess(): void {
		$this->auditReads->method('getAuditTrailActionChartData')
			->willReturn(['labels' => [], 'series' => []]);

		$result = $this->controller->getAuditTrailActionChart();

		$this->assertEquals(200, $result->getStatus());
	}

	public function testGetAuditTrailActionChartException(): void {
		$this->auditReads->method('getAuditTrailActionChartData')
			->willThrowException(new \Exception('Chart error'));

		$result = $this->controller->getAuditTrailActionChart();

		$this->assertEquals(500, $result->getStatus());
	}

	public function testGetObjectsByRegisterChartSuccess(): void {
		$this->dashboardService->method('getObjectsByRegisterChartData')
			->willReturn(['labels' => [], 'series' => []]);

		$result = $this->controller->getObjectsByRegisterChart();

		$this->assertEquals(200, $result->getStatus());
	}

	public function testGetObjectsBySchemaChartSuccess(): void {
		$this->dashboardService->method('getObjectsBySchemaChartData')
			->willReturn(['labels' => [], 'series' => []]);

		$result = $this->controller->getObjectsBySchemaChart();

		$this->assertEquals(200, $result->getStatus());
	}

	public function testGetObjectsBySizeChartSuccess(): void {
		$this->dashboardService->method('getObjectsBySizeChartData')
			->willReturn(['labels' => [], 'series' => []]);

		$result = $this->controller->getObjectsBySizeChart();

		$this->assertEquals(200, $result->getStatus());
	}

	public function testGetAuditTrailStatisticsSuccess(): void {
		$this->auditReads->method('getAuditTrailStatistics')
			->willReturn(['total' => 100]);

		$result = $this->controller->getAuditTrailStatistics();

		$this->assertEquals(200, $result->getStatus());
	}

	public function testGetAuditTrailActionDistributionSuccess(): void {
		$this->auditReads->method('getAuditTrailActionDistribution')
			->willReturn(['actions' => []]);

		$result = $this->controller->getAuditTrailActionDistribution();

		$this->assertEquals(200, $result->getStatus());
	}

	public function testAuditReadsHandTheirFiltersToTheService(): void {
		$scope = new DashboardScope(registerId: 1, schemaId: 2);
		$this->auditReads->expects($this->once())->method('getAuditTrailActionChartData')
			->with(new DashboardPeriod($scope, new DateTime('2026-01-01'), new DateTime('2026-01-31')))->willReturn([]);
		$this->auditReads->expects($this->once())->method('getAuditTrailStatistics')
			->with($scope, 48)->willReturn([]);
		$this->auditReads->expects($this->once())->method('getAuditTrailActionDistribution')
			->with($scope, 72)->willReturn([]);
		$this->auditReads->expects($this->once())->method('getMostActiveObjects')
			->with(new ActivityWindow($scope, 5, 96))->willReturn([]);

		$this->params = ['from' => '2026-01-01', 'till' => '2026-01-31', 'registerId' => '1', 'schemaId' => '2'];
		$this->controller->getAuditTrailActionChart();
		$this->params = ['registerId' => '1', 'schemaId' => '2', 'hours' => '48'];
		$this->controller->getAuditTrailStatistics();
		$this->params = ['registerId' => '1', 'schemaId' => '2', 'hours' => '72'];
		$this->controller->getAuditTrailActionDistribution();
		$this->params = ['registerId' => '1', 'schemaId' => '2', 'limit' => '5', 'hours' => '96'];
		$this->controller->getMostActiveObjects();
	}

	/**
	 * Without query parameters the reads cover every register and schema, the
	 * statistics look back 24 hours and the most-active list holds 10 objects.
	 */
	public function testAuditReadsDefaultWithoutQueryParameters(): void {
		$scope = new DashboardScope();
		$this->auditReads->expects($this->once())->method('getAuditTrailActionChartData')
			->with(new DashboardPeriod($scope, null, null))->willReturn([]);
		$this->auditReads->expects($this->once())->method('getAuditTrailStatistics')
			->with($scope, 24)->willReturn([]);
		$this->auditReads->expects($this->once())->method('getAuditTrailActionDistribution')
			->with($scope, 24)->willReturn([]);
		$this->auditReads->expects($this->once())->method('getMostActiveObjects')
			->with(new ActivityWindow($scope, 10, 24))->willReturn([]);

		$this->controller->getAuditTrailActionChart();
		$this->controller->getAuditTrailStatistics();
		$this->controller->getAuditTrailActionDistribution();
		$this->controller->getMostActiveObjects();
	}

	public function testGetMostActiveObjectsSuccess(): void {
		$this->auditReads->method('getMostActiveObjects')
			->willReturn(['objects' => []]);

		$result = $this->controller->getMostActiveObjects();

		$this->assertEquals(200, $result->getStatus());
	}

	public function testGetMostActiveObjectsException(): void {
		$this->auditReads->method('getMostActiveObjects')
			->willThrowException(new \Exception('Error'));

		$result = $this->controller->getMostActiveObjects();

		$this->assertEquals(500, $result->getStatus());
	}

	/**
	 * A failed most-active read logs the scope, the limit and the look-back, then answers 500.
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#scenario-audit-statistics-and-most-active-objects-over-a-look-back-window
	 *
	 * @return void
	 */
	public function testAFailedMostActiveReadLogsItsContextBeforeTheFiveHundred(): void {
		$this->auditReads->method('getMostActiveObjects')->willThrowException(new \Exception('Error'));
		$this->logger->expects($this->once())->method('error')->with(
			$this->stringContains('Error retrieving most active objects'),
			$this->callback(
				fn (array $context): bool => $context['register_id'] === 1
					&& $context['schema_id'] === 2
					&& $context['limit'] === 5
					&& $context['hours'] === 96
			)
		);

		$this->params = ['registerId' => '1', 'schemaId' => '2', 'limit' => '5', 'hours' => '96'];
		$result = $this->controller->getMostActiveObjects();

		$this->assertEquals(500, $result->getStatus());
	}

	/**
	 * One read answers every chart and statistics panel, each with the status
	 * and body its own endpoint answers, and hands each its filters.
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md
	 */
	public function testGetPanelsAnswersEveryPanelLikeItsOwnEndpoint(): void {
		$scope = new DashboardScope(registerId: 1, schemaId: 2);
		$this->auditReads->expects($this->once())->method('getAuditTrailActionChartData')
			->with(new DashboardPeriod($scope, new DateTime('2026-01-01'), new DateTime('2026-01-31')))
			->willReturn(['labels' => ['a'], 'series' => []]);
		$this->dashboardService->expects($this->once())->method('getObjectsByRegisterChartData')
			->with(1, 2)->willReturn(['labels' => ['r'], 'series' => [3]]);
		$this->dashboardService->expects($this->once())->method('getObjectsBySchemaChartData')
			->with(1, 2)->willReturn(['labels' => ['s'], 'series' => [4]]);
		$this->dashboardService->expects($this->once())->method('getObjectsBySizeChartData')
			->with(1, 2)->willReturn(['labels' => ['0-1 KB'], 'series' => [5]]);
		$this->auditReads->expects($this->once())->method('getAuditTrailStatistics')
			->with($scope, 48)->willReturn(['total' => 100]);
		$this->auditReads->expects($this->once())->method('getAuditTrailActionDistribution')
			->with($scope, 48)->willReturn(['actions' => []]);
		$this->auditReads->expects($this->once())->method('getMostActiveObjects')
			->with(new ActivityWindow($scope, 5, 48))->willReturn(['objects' => []]);

		$this->params = [
			'from' => '2026-01-01', 'till' => '2026-01-31', 'registerId' => '1', 'schemaId' => '2', 'hours' => '48', 'limit' => '5',
		];
		$result       = $this->controller->getPanels();

		$this->assertSame(200, $result->getStatus());
		$this->assertSame(
			[
				'auditTrailActions'  => ['status' => 200, 'data' => ['labels' => ['a'], 'series' => []]],
				'objectsByRegister'  => ['status' => 200, 'data' => ['labels' => ['r'], 'series' => [3]]],
				'objectsBySchema'    => ['status' => 200, 'data' => ['labels' => ['s'], 'series' => [4]]],
				'objectsBySize'      => ['status' => 200, 'data' => ['labels' => ['0-1 KB'], 'series' => [5]]],
				'auditTrailStats'    => ['status' => 200, 'data' => ['total' => 100]],
				'actionDistribution' => ['status' => 200, 'data' => ['actions' => []]],
				'mostActiveObjects'  => ['status' => 200, 'data' => ['objects' => []]],
			],
			$result->getData()
		);
	}

	/**
	 * A failing panel answers its own 500 and leaves the other panels alone.
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md
	 */
	public function testGetPanelsKeepsAFailingPanelToItself(): void {
		$this->dashboardService->method('getObjectsBySchemaChartData')->willThrowException(new \Exception('Chart error'));
		$this->dashboardService->method('getObjectsByRegisterChartData')->willReturn(['labels' => [], 'series' => []]);

		$data = $this->controller->getPanels()->getData();

		$this->assertSame(['status' => 500, 'data' => ['error' => 'Chart error']], $data['objectsBySchema']);
		$this->assertSame(200, $data['objectsByRegister']['status']);
		$this->assertSame(200, $data['auditTrailStats']['status']);
		$this->assertCount(7, $data);
		$others = array_diff_key($data, ['objectsBySchema' => true]);
		$this->assertCount(6, $others);
		$this->assertSame(array_fill_keys(array_keys($others), 200), array_map(static fn (array $panel): int => $panel['status'], $others), 'the other six panels answer 200');
		foreach ($others as $panel) {
			$this->assertArrayHasKey('data', $panel);
		}
	}

	/**
	 * Asked for the charts only, the answer holds the four charts and reads
	 * no statistics.
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md
	 */
	public function testGetPanelsAnswersOnlyThePanelsAskedFor(): void {
		$this->dashboardService->method('getObjectsByRegisterChartData')->willReturn(['labels' => [], 'series' => []]);
		$this->dashboardService->method('getObjectsBySchemaChartData')->willReturn(['labels' => [], 'series' => []]);
		$this->auditReads->expects($this->never())->method('getMostActiveObjects');

		$this->params = [
			'registerId' => '2',
			'panels' => ' auditTrailActions,objectsByRegister ,objectsBySchema,objectsBySize,noSuchPanel',
		];
		$data         = $this->controller->getPanels()->getData();

		$this->assertSame(['auditTrailActions', 'objectsByRegister', 'objectsBySchema', 'objectsBySize'], array_keys($data));
		$this->assertSame(200, $data['objectsByRegister']['status']);
	}

	/**
	 * An empty panel list asks for every panel, as no list does.
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md
	 */
	public function testGetPanelsWithAnEmptyListAnswersEveryPanel(): void {
		$this->params = ['panels' => ' , '];
		$this->assertCount(7, $this->controller->getPanels()->getData());
	}

	/**
	 * A date the audit chart cannot read fails that panel only.
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md
	 */
	public function testGetPanelsKeepsABadDateToTheAuditChart(): void {
		$this->params = ['from' => 'not a date'];
		$data         = $this->controller->getPanels()->getData();

		$this->assertSame(500, $data['auditTrailActions']['status']);
		$this->assertSame(200, $data['objectsBySize']['status']);
	}

	#[DataProvider('chartExceptionProvider')]
	public function testChartMethodsHandleExceptions(string $method, string $serviceMethod): void {
		$target = $this->dashboardService;
		if (method_exists(DashboardAuditReads::class, $serviceMethod) === true) {
			$target = $this->auditReads;
		}

		$target->method($serviceMethod)
			->willThrowException(new \Exception('Error'));

		$result = $this->controller->$method();

		$this->assertEquals(500, $result->getStatus());
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function chartExceptionProvider(): array {
		return [
			'objectsByRegister' => ['getObjectsByRegisterChart', 'getObjectsByRegisterChartData'],
			'objectsBySchema' => ['getObjectsBySchemaChart', 'getObjectsBySchemaChartData'],
			'objectsBySize' => ['getObjectsBySizeChart', 'getObjectsBySizeChartData'],
			'auditTrailStats' => ['getAuditTrailStatistics', 'getAuditTrailStatistics'],
			'actionDistribution' => ['getAuditTrailActionDistribution', 'getAuditTrailActionDistribution'],
		];
	}
}
