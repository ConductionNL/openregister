<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Kernel\Contracts\AuditorGroupInterface;
use OCA\OpenRegister\Search\Service\DashboardAuditReads;
use OCA\OpenRegister\Search\Service\DashboardPeriod;
use OCA\OpenRegister\Search\Service\DashboardScope;
use OCA\OpenRegister\Search\Service\Reporting\HtmlReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\PdfReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\ReportRenderService;
use OCA\OpenRegister\Search\Service\Reporting\ReportStatisticsResolver;
use OCA\OpenRegister\Search\Service\Reporting\ReportWidgetSources;
use OCA\OpenRegister\Search\Service\Reporting\ReportWriters;
use OCA\OpenRegister\Search\Service\Reporting\SpreadsheetReportWriter;
use OCA\OpenRegister\Search\Service\GraphQL\GraphQLService;
use OCA\OpenRegister\Service\Aggregation\AggregationRunnerInterface;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * `statistics` report widgets render server-side for administrators and auditors (openregister#1372).
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportStatisticsResolver::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRenderService::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\DashboardScope::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportContent::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportWriters::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\DashboardPeriod::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\HtmlReportWriter::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\SpreadsheetReportWriter::class)]
class ReportStatisticsResolverTest extends TestCase {
	private DashboardAuditReads&MockObject $reads;

	protected function setUp(): void {
		$this->reads = $this->createMock(DashboardAuditReads::class);
	}

	/**
	 * A resolver whose render user is $uid (null: nobody), admin or in the auditor group as given.
	 */
	private function resolver(?string $uid, bool $admin=false, bool $auditor=false): ReportStatisticsResolver {
		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($admin);
		$auditors = $this->createMock(AuditorGroupInterface::class);
		$auditors->method('admits')->willReturn($auditor);

		return new ReportStatisticsResolver($this->reads, $session, $groups, $auditors);
	}

	public function testAnAdministratorGetsTheAuditTotalsOncePerRender(): void {
		$this->reads->expects($this->once())->method('getAuditTrailStatistics')
			->with($this->callback(static fn (DashboardScope $s): bool => $s->registerId === 3 && $s->schemaId === null), null)
			->willReturn(['total' => 42, 'creates' => 40, 'updates' => 2, 'deletes' => 0, 'reads' => 0]);
		$resolver = $this->resolver('admin', admin: true);

		$this->assertSame(42, $resolver->resolve(['mode' => 'statistics', 'endpoint' => 'audit-trail/statistics', 'register' => '3'])['total']);
		$this->assertSame(42, $resolver->resolve(['mode' => 'statistics', 'endpoint' => 'audit-trail/statistics', 'register' => 3])['total']);
	}

	public function testAnAuditorGetsTheActionChart(): void {
		$this->reads->expects($this->once())->method('getAuditTrailActionChartData')
			->with($this->isInstanceOf(DashboardPeriod::class))
			->willReturn(['labels' => ['2026-12-10'], 'series' => [['name' => 'create', 'data' => [5]]]]);

		$data = $this->resolver('anna', auditor: true)->resolve(['endpoint' => 'audit-trail/action-chart-data']);

		$this->assertSame(['2026-12-10'], $data['labels']);
	}

	public function testTheDistributionReadsItsWindow(): void {
		$this->reads->expects($this->once())->method('getAuditTrailActionDistribution')
			->with($this->isInstanceOf(DashboardScope::class), 48)
			->willReturn(['actions' => []]);

		$this->assertSame(['actions' => []], $this->resolver('admin', admin: true)->resolve(['endpoint' => 'audit-trail/action-distribution', 'hours' => 48]));
	}

	public function testAnyoneElseAnUnknownEndpointOrNobodyGetsNoData(): void {
		$this->reads->expects($this->never())->method($this->anything());

		$this->assertNull($this->resolver('bob')->resolve(['endpoint' => 'audit-trail/statistics']));
		$this->assertNull($this->resolver(null)->resolve(['endpoint' => 'audit-trail/statistics']));
		$this->assertNull($this->resolver('admin', admin: true)->resolve(['endpoint' => 'objects/everything']));
		$this->assertNull($this->resolver('admin', admin: true)->resolve([]));
	}

	public function testARenderCarriesTheStatisticsWidget(): void {
		$this->reads->method('getAuditTrailStatistics')->willReturn(['total' => 7, 'creates' => 7, 'updates' => 0, 'deletes' => 0, 'reads' => 0]);
		$pdf = $this->createMock(PdfReportWriter::class);
		$pdf->method('write')->willReturnCallback(
			static fn (array $dashboard, array $widgets): string => (string)json_encode(array_column($widgets, 'data'))
		);
		$render = new ReportRenderService(
			new ReportWidgetSources($this->createMock(AggregationRunnerInterface::class), $this->createMock(GraphQLService::class), $this->resolver('admin', admin: true)),
			new ReportWriters(new SpreadsheetReportWriter(), new HtmlReportWriter(), $pdf),
			$this->createMock(LoggerInterface::class)
		);

		$rendered = $render->render(['titel' => 'Audit', 'widgets' => [['type' => 'kpi', 'title' => 'Events', 'dataSource' => ['mode' => 'statistics', 'endpoint' => 'audit-trail/statistics']]]], 'pdf');

		$this->assertSame('[{"total":7,"creates":7,"updates":0,"deletes":0,"reads":0}]', $rendered['bytes']);
	}
	public function testAWidgetOfAnUnknownModeRendersWithoutDataAndWithoutAFailure(): void {
		$pdf = $this->createMock(PdfReportWriter::class);
		$pdf->method('write')->willReturnCallback(
			static fn (array $dashboard, array $widgets): string => (string)json_encode(array_column($widgets, 'data'))
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$logger->expects($this->never())->method('error');
		$render = new ReportRenderService(
			new ReportWidgetSources($this->createMock(AggregationRunnerInterface::class), $this->createMock(GraphQLService::class), $this->resolver('admin', admin: true)),
			new ReportWriters(new SpreadsheetReportWriter(), new HtmlReportWriter(), $pdf),
			$logger
		);

		$rendered = $render->render(['titel' => 'Audit', 'widgets' => [['type' => 'kpi', 'title' => 'Events', 'dataSource' => ['mode' => 'sparql']]]], 'pdf');

		$this->assertSame('[null]', $rendered['bytes']);
	}
}
