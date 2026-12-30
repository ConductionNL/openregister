<?php

/**
 * The quiet edges of the request metrics: no APCu, nothing to add, a counter that
 * holds no number, a blank label, a slow query without a table, and a query
 * metrics family whose store fails.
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

use OCA\OpenRegister\AppHost\Observability\MetricSample;
use OCA\OpenRegister\Service\Observability\ApcuCounters;
use OCA\OpenRegister\Service\Observability\DatabaseQueryTimer;
use OCA\OpenRegister\Service\Observability\RequestMetricsProvider;
use OCA\OpenRegister\Service\Observability\RequestMetricsRecorder;
use OCA\OpenRegister\Service\Observability\RequestMetricsStore;
use OCA\OpenRegister\Service\Observability\RouteTemplates;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Observability\ApcuCounters::class)]
#[CoversClass(\OCA\OpenRegister\Service\Observability\RequestMetricsRecorder::class)]
#[CoversClass(\OCA\OpenRegister\Service\Observability\DatabaseQueryTimer::class)]
#[CoversClass(\OCA\OpenRegister\Service\Observability\RequestMetricsProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\Observability\RouteTemplates::class)]
#[UsesClass(\OCA\OpenRegister\Service\Observability\HistogramPoints::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Observability\MetricSample::class)]
final class ObservabilityQuietEdgesTest extends TestCase {

	/**
	 * The keys this test may leave in APCu.
	 *
	 * @var array<int, string>
	 */
	private const KEYS = ['or_quiet:zero', 'or_quiet:text', 'or_quiet:marker'];

	/**
	 * Remove the test keys after each test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ((new ApcuCounters())->available() === true) {
			foreach (self::KEYS as $key) {
				apcu_delete($key);
			}
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * Without APCu nothing is written, no marker is claimed and nothing is listed,
	 * even when a counter of that name is in the cache.
	 *
	 * @return void
	 */
	public function testWithoutApcuEveryCallIsANoOp(): void {
		$real = new ApcuCounters();
		if ($real->available() === false) {
			$this->markTestSkipped(message: 'APCu is not enabled for the CLI.');
		}

		apcu_store('or_quiet:zero', 5);
		$off = new class extends ApcuCounters {
			/**
			 * APCu is switched off for this double.
			 *
			 * @return bool
			 */
			public function available(): bool {
				return false;
			}
		};

		$off->increment(key: 'or_quiet:zero', amount: 3);
		$off->subtract(key: 'or_quiet:zero', amount: 2);

		$this->assertSame(expected: 5, actual: apcu_fetch('or_quiet:zero'));
		$this->assertFalse(condition: $off->claim(key: 'or_quiet:marker', ttl: 60));
		$this->assertFalse(condition: apcu_exists('or_quiet:marker'));
		$this->assertSame(expected: [], actual: $off->entries(prefix: 'or_quiet:'));
		$this->assertSame(expected: ['or_quiet:zero' => 5], actual: $real->entries(prefix: 'or_quiet:'));
	}//end testWithoutApcuEveryCallIsANoOp()

	/**
	 * An amount below 1 neither adds nor subtracts, and does not create the counter.
	 *
	 * @return void
	 */
	public function testAnAmountBelowOneChangesNothing(): void {
		$apcu = new ApcuCounters();
		if ($apcu->available() === false) {
			$this->markTestSkipped(message: 'APCu is not enabled for the CLI.');
		}

		$apcu->increment(key: 'or_quiet:zero', amount: 0);
		$this->assertFalse(condition: apcu_exists('or_quiet:zero'));

		apcu_store('or_quiet:zero', 4);
		$apcu->increment(key: 'or_quiet:zero', amount: -2);
		$apcu->subtract(key: 'or_quiet:zero', amount: 0);
		$apcu->subtract(key: 'or_quiet:zero', amount: -3);

		$this->assertSame(expected: 4, actual: apcu_fetch('or_quiet:zero'));
	}//end testAnAmountBelowOneChangesNothing()

	/**
	 * A key that holds no number cannot be added to and cannot be created again:
	 * the increment leaves it as it is and does not throw.
	 *
	 * @return void
	 */
	public function testAKeyHoldingTextIsLeftAlone(): void {
		$apcu = new ApcuCounters();
		if ($apcu->available() === false) {
			$this->markTestSkipped(message: 'APCu is not enabled for the CLI.');
		}

		apcu_store('or_quiet:text', 'not a counter');
		$apcu->increment(key: 'or_quiet:text', amount: 2);

		$this->assertSame(expected: 'not a counter', actual: apcu_fetch('or_quiet:text'));
		$this->assertSame(expected: [], actual: $apcu->entries(prefix: 'or_quiet:'));
	}//end testAKeyHoldingTextIsLeftAlone()

	/**
	 * Without APCu a timed query is not counted at all.
	 *
	 * @return void
	 */
	public function testWithoutApcuAQueryIsNotCounted(): void {
		$apcu = $this->createMock(originalClassName: ApcuCounters::class);
		$apcu->method('available')->willReturn(false);
		$apcu->expects($this->never())->method('increment');

		$this->recorder(apcu: $apcu)->recordQuery(operation: 'select', durationMs: 2000, slow: true);
	}//end testWithoutApcuAQueryIsNotCounted()

	/**
	 * A blank error type, cache name or query operation is counted under `unknown`.
	 *
	 * @return void
	 */
	public function testABlankLabelIsCountedAsUnknown(): void {
		$keys = [];
		$apcu = $this->createMock(originalClassName: ApcuCounters::class);
		$apcu->method('available')->willReturn(true);
		$apcu->method('increment')->willReturnCallback(
			static function (string $key) use (&$keys): void {
				$keys[] = $key;
			}
		);

		$recorder = $this->recorder(apcu: $apcu);
		$recorder->recordError(type: '');
		$recorder->recordQuery(operation: '', durationMs: 5, slow: false);

		$this->assertSame(expected: 'openregister_reqm:e|unknown', actual: $keys[0]);
		$this->assertSame(expected: 'openregister_reqm:q|unknown', actual: $keys[1]);
		$this->assertSame(expected: 'openregister_reqm:qt|unknown', actual: $keys[2]);
	}//end testABlankLabelIsCountedAsUnknown()

	/**
	 * A slow query whose caller gave no table is logged with the table `unknown`.
	 *
	 * @return void
	 */
	public function testASlowQueryWithoutATableIsLoggedAsUnknown(): void {
		$recorder = $this->createMock(originalClassName: RequestMetricsRecorder::class);
		$recorder->expects($this->once())->method('recordQuery')->with('select', 1500, true);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[Observability] slow database query',
			['duration_ms' => 1500, 'query_type' => 'select', 'table' => 'unknown']
		);

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueInt')->willReturn(1000);
		$timer = new DatabaseQueryTimer(recorder: $recorder, appConfig: $appConfig, logger: $logger);

		$timer->record(operation: 'select', durationMs: 1500);
	}//end testASlowQueryWithoutATableIsLoggedAsUnknown()

	/**
	 * When the query totals cannot be read, only the two query families are left
	 * out: the request and error families are still answered, and the fault is logged.
	 *
	 * @return void
	 */
	public function testAFailingQueryStoreDropsOnlyTheQueryFamilies(): void {
		$store = $this->createMock(originalClassName: RequestMetricsStore::class);
		$store->method('requestTotals')->willReturn([]);
		$store->method('bucketTotals')->willReturn([]);
		$store->method('errorTotals')->willReturn([]);
		$store->method('dbQueryTotals')->willThrowException(new RuntimeException('table gone'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('[Observability] database query metrics unavailable: table gone');

		$metrics = (new RequestMetricsProvider(store: $store, templates: new RouteTemplates(), logger: $logger))->metrics();

		$this->assertSame(
			expected: ['requests_total', 'request_duration_seconds', 'errors_total'],
			actual: array_map(static fn (MetricSample $sample): string => $sample->name, $metrics)
		);
	}//end testAFailingQueryStoreDropsOnlyTheQueryFamilies()

	/**
	 * A recorder over the given APCu wrapper.
	 *
	 * @param ApcuCounters $apcu The wrapper.
	 *
	 * @return RequestMetricsRecorder
	 */
	private function recorder(ApcuCounters $apcu): RequestMetricsRecorder {
		return new RequestMetricsRecorder(
			apcu: $apcu,
			store: $this->createMock(originalClassName: RequestMetricsStore::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end recorder()
}//end class
