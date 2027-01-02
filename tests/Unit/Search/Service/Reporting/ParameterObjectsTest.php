<?php

/**
 * The parameter objects that keep the Talk sender, the report render service, the template generator and the Woo
 * report request within four constructor parameters carry what they are given to the class that reads them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use DateTimeImmutable;
use OCA\OpenRegister\Notifications\Service\Notification\TalkHost;
use OCA\OpenRegister\Search\Service\GraphQL\GraphQLService;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailCounts;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupedExtras;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionExtras;
use OCA\OpenRegister\Search\Service\Reporting\ReportWidgetSources;
use OCA\OpenRegister\Search\Service\Reporting\TransparencyReportFields;
use OCA\OpenRegister\Search\Service\Reporting\TransparencyReportRequest;
use OCA\OpenRegister\Search\Service\Reporting\TransparencyReportTarget;
use OCA\OpenRegister\Service\Aggregation\AggregationRunnerInterface;
use OCP\IConfig;
use OCP\IServerContainer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TalkHost::class)]
#[CoversClass(ReportWidgetSources::class)]
#[CoversClass(ReportSectionExtras::class)]
#[CoversClass(TransparencyReportTarget::class)]
#[CoversClass(TransparencyReportRequest::class)]
final class ParameterObjectsTest extends TestCase {
	public function testTheRequestReadsItsRegisterAndSchemaFromTheTarget(): void {
		$today   = new DateTimeImmutable('2026-12-05');
		$request = new TransparencyReportRequest(new TransparencyReportTarget('woo', 'besluit'), 2026, new TransparencyReportFields(), $today);

		$this->assertSame(['woo', 'besluit', 2026, $today], [$request->registerRef, $request->schemaRef, $request->year, $request->today]);
		$this->assertSame('', (new TransparencyReportTarget('woo'))->schemaRef);
	}//end testTheRequestReadsItsRegisterAndSchemaFromTheTarget()

	public function testTheSectionExtrasDefaultToNoAuditReadersAndEmptyGroupedHelpers(): void {
		$extras = new ReportSectionExtras();
		$this->assertNull($extras->auditChain);
		$this->assertNull($extras->auditTrail);
		$this->assertNull($extras->grouped->rollUps);

		$trail   = $this->createMock(ReportAuditTrailCounts::class);
		$grouped = new ReportGroupedExtras();
		$given   = new ReportSectionExtras(grouped: $grouped, auditTrail: $trail);
		$this->assertSame([$grouped, $trail], [$given->grouped, $given->auditTrail]);
	}//end testTheSectionExtrasDefaultToNoAuditReadersAndEmptyGroupedHelpers()

	public function testTheWidgetSourcesAndTalkHostKeepWhatTheyAreGiven(): void {
		$runner  = $this->createMock(AggregationRunnerInterface::class);
		$graphql = $this->createMock(GraphQLService::class);
		$sources = new ReportWidgetSources($runner, $graphql);
		$this->assertSame([$runner, $graphql, null], [$sources->aggregationRunner, $sources->graphqlService, $sources->statistics]);

		$config    = $this->createMock(IConfig::class);
		$container = $this->createMock(IServerContainer::class);
		$host      = new TalkHost(config: $config, serverContainer: $container);
		$this->assertSame([$config, $container], [$host->config, $host->serverContainer]);
		$this->assertSame([null, null], [(new TalkHost())->config, (new TalkHost())->serverContainer]);
	}//end testTheWidgetSourcesAndTalkHostKeepWhatTheyAreGiven()
}//end class
