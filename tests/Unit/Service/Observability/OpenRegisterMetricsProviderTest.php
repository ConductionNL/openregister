<?php

/**
 * OpenRegister's joined metrics provider.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Observability
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Observability;

use DateTime;
use OCA\OpenRegister\AppHost\Observability\MetricSample;
use OCA\OpenRegister\Db\WebhookLogMapperInterface;
use OCA\OpenRegister\Search\Service\SearchMetricsReader;
use OCA\OpenRegister\Service\Observability\CacheMetricsProvider;
use OCA\OpenRegister\Service\Observability\DatabaseHealthMetricsProvider;
use OCA\OpenRegister\Service\Observability\ImportJobMetricsProvider;
use OCA\OpenRegister\Service\Observability\ObjectCountMetricsProvider;
use OCA\OpenRegister\Service\Observability\OpenRegisterMetricsProvider;
use OCA\OpenRegister\Service\Observability\RequestAlertMetricsProvider;
use OCA\OpenRegister\Service\Observability\JobMetricSources;
use OCA\OpenRegister\Service\Observability\LookupMetricSources;
use OCA\OpenRegister\Service\Observability\RequestMetricSources;
use OCA\OpenRegister\Service\Observability\StoreMetricSources;
use OCA\OpenRegister\Service\Observability\TrafficMetricSources;
use OCA\OpenRegister\Service\Observability\VolumeMetricSources;
use OCA\OpenRegister\Service\Observability\RequestMetricsProvider;
use OCA\OpenRegister\Service\Observability\SearchMetricsProvider;
use OCA\OpenRegister\Service\Observability\StorageGrowthMetricsProvider;
use OCA\OpenRegister\Service\Observability\WebhookDurationMetricsProvider;
use OCA\OpenRegister\Service\Observability\WebhookMetricSources;
use OCA\OpenRegister\Service\Observability\WebhookRetryMetricsProvider;
use OCA\OpenRegister\Kernel\Contracts\Integrations\TaskGaugeInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\IResult;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Observability\OpenRegisterMetricsProvider::class)]
#[CoversClass(\OCA\OpenRegister\Service\Observability\JobMetricSources::class)]
#[CoversClass(\OCA\OpenRegister\Service\Observability\TrafficMetricSources::class)]
#[CoversClass(\OCA\OpenRegister\Service\Observability\LookupMetricSources::class)]
#[CoversClass(\OCA\OpenRegister\Service\Observability\StoreMetricSources::class)]
#[CoversClass(\OCA\OpenRegister\Service\Observability\VolumeMetricSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Observability\WebhookRetryMetricsProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\Observability\WebhookMetricSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Observability\RequestMetricSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Observability\SearchMetricsProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\Observability\WebhookDurationMetricsProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\Observability\HistogramPoints::class)]
#[UsesClass(\OCA\OpenRegister\Service\Observability\DatabaseHealthMetricsProvider::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Observability\MetricSample::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
final class OpenRegisterMetricsProviderTest extends TestCase {

	/**
	 * Every joined family is published once: tasks, webhook retries, search, webhook durations, database health, storage growth, requests and errors, object counts, cache hits and misses, import progress, then the request alerts.
	 *
	 * @return void
	 */
	public function testPublishesTheTaskThenTheWebhookGauges(): void {
		$overdue = new MetricSample(name: 'tasks_overdue_total', type: 'gauge', help: 'h', samples: [['labels' => [], 'value' => 2]]);
		$tasks   = $this->createMock(TaskGaugeInterface::class);
		$tasks->expects($this->once())->method('metrics')->willReturn([$overdue]);

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime());
		$logs = $this->createMock(WebhookLogMapperInterface::class);
		$logs->expects($this->once())->method('countPendingRetries')->willReturn(5);
		$logs->expects($this->once())->method('deliveryDurationStats')->willReturn(['timed' => 0, 'sumMs' => 0.0, 'buckets' => []]);

		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->once())->method('executeQuery')->with('SELECT 1')->willReturn($this->createMock(IResult::class));

		$reader = $this->createMock(SearchMetricsReader::class);
		$reader->expects($this->once())->method('searchStats')->willReturn([]);
		$reader->expects($this->once())->method('embeddingCounts')->willReturn(['success' => 0, 'failure' => 0]);

		$growth = new MetricSample(name: 'storage_growth_exceeded', type: 'gauge', help: 'h', samples: [['labels' => [], 'value' => 0]]);
		$storage = $this->createMock(StorageGrowthMetricsProvider::class);
		$storage->expects($this->once())->method('metrics')->willReturn([$growth]);

		$errors   = new MetricSample(name: 'errors_total', type: 'counter', help: 'h', samples: [['labels' => ['type' => 'other'], 'value' => 0]]);
		$requests = $this->createMock(RequestMetricsProvider::class);
		$requests->expects($this->once())->method('metrics')->willReturn([$errors]);

		$total   = new MetricSample(name: 'objects_total', type: 'gauge', help: 'h', samples: [['labels' => ['register' => '1', 'schema' => '2'], 'value' => 3]]);
		$objects = $this->createMock(ObjectCountMetricsProvider::class);
		$objects->expects($this->once())->method('metrics')->willReturn([$total]);

		$hits   = new MetricSample(name: 'cache_hits_total', type: 'counter', help: 'h', samples: [['labels' => ['cache' => 'name'], 'value' => 1]]);
		$caches = $this->createMock(CacheMetricsProvider::class);
		$caches->expects($this->once())->method('metrics')->willReturn([$hits]);

		$progress = new MetricSample(name: 'import_duration_seconds', type: 'gauge', help: 'h', samples: []);
		$imports  = $this->createMock(ImportJobMetricsProvider::class);
		$imports->expects($this->once())->method('metrics')->willReturn([$progress]);

		$alert  = new MetricSample(name: 'error_rate_exceeded', type: 'gauge', help: 'h', samples: [['labels' => [], 'value' => 0]]);
		$alerts = $this->createMock(RequestAlertMetricsProvider::class);
		$alerts->expects($this->once())->method('metrics')->willReturn([$alert]);

		$metrics = (new OpenRegisterMetricsProvider(
			jobs: new JobMetricSources(tasks: $tasks, imports: $imports),
			traffic: new TrafficMetricSources(
				webhooks: new WebhookMetricSources(
					retries: new WebhookRetryMetricsProvider(logs: $logs, time: $time),
					durations: new WebhookDurationMetricsProvider(logs: $logs, logger: $this->createMock(LoggerInterface::class))
				),
				requests: new RequestMetricSources(requests: $requests, alerts: $alerts)
			),
			lookups: new LookupMetricSources(
				search: new SearchMetricsProvider(reader: $reader, logger: $this->createMock(LoggerInterface::class)),
				caches: $caches
			),
			store: new StoreMetricSources(
				database: new DatabaseHealthMetricsProvider(db: $db, time: $time, logger: $this->createMock(LoggerInterface::class)),
				volume: new VolumeMetricSources(storage: $storage, objects: $objects)
			)
		))->metrics();

		$this->assertSame(
			['tasks_overdue_total', 'webhook_retry_queue_depth', 'search_requests_total', 'search_duration_seconds', 'embeddings_generated_total', 'webhook_delivery_duration_seconds', 'db_connection_healthy', 'storage_growth_exceeded', 'errors_total', 'objects_total', 'cache_hits_total', 'import_duration_seconds', 'error_rate_exceeded'],
			array_map(static fn (MetricSample $m): string => $m->name, $metrics)
		);
		$this->assertSame($overdue, $metrics[0]);
		$this->assertSame([['labels' => [], 'value' => 5]], $metrics[1]->samples);
		$this->assertSame($total, $metrics[9]);
		$this->assertSame($hits, $metrics[10]);
		$this->assertSame($progress, $metrics[11]);
		$this->assertSame($alert, $metrics[12]);
	}//end testPublishesTheTaskThenTheWebhookGauges()
}//end class
