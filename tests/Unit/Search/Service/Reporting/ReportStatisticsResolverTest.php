<?php

/**
 * ReportStatisticsResolver: `statistics`-mode report widgets in server-side renders (#1372).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Db\AuditTrail\AuditStatisticsScope;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Search\Service\GraphQL\GraphQLService;
use OCA\OpenRegister\Search\Service\Reporting\HtmlReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\PdfReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\ReportRenderService;
use OCA\OpenRegister\Search\Service\Reporting\ReportStatisticsResolver;
use OCA\OpenRegister\Search\Service\Reporting\ReportWriters;
use OCA\OpenRegister\Search\Service\Reporting\SpreadsheetReportWriter;
use OCA\OpenRegister\Service\Aggregation\AggregationRunnerInterface;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Covers the two audit-trail endpoints, the administrator rule, the scope and the per-request memo.
 */
class ReportStatisticsResolverTest extends TestCase {
	private AuditTrailMapperInterface&MockObject $auditTrails;

	private IUserSession&MockObject $session;

	private IGroupManager&MockObject $groups;

	protected function setUp(): void {
		$this->auditTrails = $this->createMock(AuditTrailMapperInterface::class);
		$this->session     = $this->createMock(IUserSession::class);
		$this->groups      = $this->createMock(IGroupManager::class);
	}

	private function signedIn(string $uid, bool $admin): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->session->method('getUser')->willReturn($user);
		$this->groups->method('isAdmin')->with($uid)->willReturn($admin);
	}

	private function resolver(): ReportStatisticsResolver {
		return new ReportStatisticsResolver($this->auditTrails, $this->session, $this->groups);
	}

	public function testAnAdministratorGetsTheActionCounts(): void {
		$this->signedIn('admin', true);
		$counts = ['total' => 12, 'create' => 5, 'update' => 4, 'delete' => 1, 'read' => 2];
		$this->auditTrails->expects($this->once())->method('getActionCounts')->with(3, null)->willReturn($counts);

		$this->assertSame($counts, $this->resolver()->resolve(['mode' => 'statistics', 'endpoint' => 'audit-trail/statistics', 'register' => '3']));
	}

	public function testTheActionChartBecomesOneGroupPerActionAtItsTotal(): void {
		$this->signedIn('admin', true);
		$this->auditTrails->expects($this->once())->method('actionChartData')
			->with($this->callback(static fn (AuditStatisticsScope $scope): bool => $scope->registerId === null && $scope->schemaId === 7))
			->willReturn([
				'labels' => ['2026-12-01', '2026-12-02'],
				'series' => [['name' => 'create', 'data' => [2, 3]], ['name' => 'delete', 'data' => [0, 1]]],
			]);

		$this->assertSame(
			['groups' => [['key' => 'create', 'value' => 5], ['key' => 'delete', 'value' => 1]]],
			$this->resolver()->resolve(['endpoint' => 'audit-trail/action-chart-data', 'schema' => 7])
		);
	}

	public function testANonAdministratorGetsNothingAsInTheLiveView(): void {
		$this->signedIn('ann', false);
		$this->auditTrails->expects($this->never())->method('getActionCounts');

		$this->assertNull($this->resolver()->resolve(['endpoint' => 'audit-trail/statistics']));
	}

	public function testARenderWithoutAUserGetsNothing(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->groups->expects($this->never())->method('isAdmin');
		$this->auditTrails->expects($this->never())->method('getActionCounts');

		$this->assertNull($this->resolver()->resolve(['endpoint' => 'audit-trail/statistics']));
	}

	public function testASlugScopeIsNotWidenedToEveryRegister(): void {
		$this->signedIn('admin', true);
		$this->auditTrails->expects($this->never())->method('getActionCounts');

		$this->assertNull($this->resolver()->resolve(['endpoint' => 'audit-trail/statistics', 'register' => 'zaken']));
	}

	public function testAnUnknownEndpointGetsNothing(): void {
		$this->signedIn('admin', true);

		$this->assertNull($this->resolver()->resolve(['endpoint' => 'audit-trail/most-active-objects']));
		$this->assertNull($this->resolver()->resolve([]));
	}

	public function testTheSameStatisticsAreReadOncePerRequest(): void {
		$this->signedIn('admin', true);
		$this->auditTrails->expects($this->once())->method('getActionCounts')->willReturn(['total' => 1]);
		$resolver = $this->resolver();

		$resolver->resolve(['endpoint' => 'audit-trail/statistics']);
		$this->assertSame(['total' => 1], $resolver->resolve(['endpoint' => 'audit-trail/statistics']));
	}

	public function testTheRenderServiceHandsStatisticsWidgetsToTheResolver(): void {
		$this->signedIn('admin', true);
		$this->auditTrails->method('getActionCounts')->willReturn(['total' => 42, 'create' => 42, 'update' => 0, 'delete' => 0, 'read' => 0]);
		$render = new ReportRenderService(
			$this->createMock(AggregationRunnerInterface::class),
			$this->createMock(GraphQLService::class),
			new ReportWriters(new SpreadsheetReportWriter(), new HtmlReportWriter(), $this->createMock(PdfReportWriter::class)),
			$this->createMock(LoggerInterface::class),
			$this->resolver()
		);

		$out = $render->render([
			'titel'   => 'Audit',
			'widgets' => [[
				'type'       => 'kpi',
				'title'      => 'Events totaal',
				'dataSource' => ['mode' => 'statistics', 'endpoint' => 'audit-trail/statistics'],
				'options'    => ['valueField' => 'total'],
			]],
		], 'html');

		$this->assertStringContainsString('<div class="widget-headline">42</div>', $out['bytes']);
	}
}
