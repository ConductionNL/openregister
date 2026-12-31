<?php

declare(strict_types=1);

/**
 * IndexReconciliationReport Unit Tests.
 *
 * The run keeps only the index probes, cuts each probe rows to the sample size and stores the
 * report with its run time; the stored report is read back, or null when none is usable.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Operations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Operations;

use DateTimeImmutable;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Operations\ConsistencyCheckService;
use OCA\OpenRegister\Service\Operations\IndexReconciliationReport;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for IndexReconciliationReport.
 */
class IndexReconciliationReportTest extends TestCase {

	/**
	 * The probes' service.
	 *
	 * @var ConsistencyCheckService&MockObject
	 */
	private ConsistencyCheckService $check;

	/**
	 * The app config the report is stored in.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig $appConfig;

	/**
	 * Build the report over mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->check     = $this->createMock(originalClassName: ConsistencyCheckService::class);
		$this->appConfig = $this->createMock(originalClassName: IAppConfig::class);
	}//end setUp()

	/**
	 * The report under test.
	 *
	 * @return IndexReconciliationReport The report.
	 */
	private function report(): IndexReconciliationReport {
		return new IndexReconciliationReport(check: $this->check, appConfig: $this->appConfig);
	}//end report()

	/**
	 * Only index probes run, long sample lists are cut, and the report is stored with its run time.
	 *
	 * @return void
	 */
	public function testRunKeepsIndexProbesCutsSamplesAndStoresTheReport(): void {
		$this->check->method('slugs')->willReturn(['orphan-objects', 'index-missing', 'index-stale']);
		$this->check->expects($this->exactly(count: 2))->method('checkOne')->willReturnCallback(
			static fn (string $slug): ?array => match ($slug) {
				'index-missing' => [
					'slug'    => 'index-missing',
					'title'   => 'Missing from the index',
					'count'   => '25',
					'objects' => range(1, 25),
				],
				default => null,
			}
		);

		$stored = null;
		$this->appConfig->expects($this->once())->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value) use (&$stored): bool {
				$this->assertSame(expected: AppIdentity::APP_ID, actual: $app);
				$this->assertSame(expected: IndexReconciliationReport::CONFIG_KEY, actual: $key);
				$stored = $value;
				return true;
			}
		);

		$report = $this->report()->run(ranAt: new DateTimeImmutable('2026-12-29T10:00:00+00:00'));

		$this->assertSame(expected: '2026-12-29T10:00:00+00:00', actual: $report['ranAt']);
		$this->assertCount(expectedCount: 1, haystack: $report['findings']);
		$this->assertSame(expected: 25, actual: $report['findings'][0]['count']);
		$this->assertSame(expected: range(1, IndexReconciliationReport::SAMPLE_SIZE), actual: $report['findings'][0]['samples']);
		$this->assertNull(actual: $report['findings'][0]['unavailable']);
		$this->assertSame(expected: $report, actual: json_decode((string) $stored, true));
	}//end testRunKeepsIndexProbesCutsSamplesAndStoresTheReport()

	/**
	 * Three missing files and two orphaned chunks are reported with their counts, their ids and the run time.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-an-administrator-sees-what-the-index-is-missing
	 */
	public function testAnAdministratorSeesWhatTheIndexIsMissing(): void {
		$this->check->method('slugs')->willReturn(['index-file-missing', 'index-chunk-orphaned']);
		$this->check->method('checkOne')->willReturnCallback(
			static fn (string $slug): ?array => match ($slug) {
				'index-file-missing' => ['slug' => $slug, 'title' => 'Files the index never read', 'count' => 3, 'objects' => [101, 102, 103]],
				'index-chunk-orphaned' => ['slug' => $slug, 'title' => 'Chunks of a file that is gone', 'count' => 2, 'objects' => [7, 8]],
				default => null,
			}
		);

		$stored = null;
		$this->appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value) use (&$stored): bool {
				$stored = $value;
				return true;
			}
		);
		$this->appConfig->method('getValueString')->willReturnCallback(
			function () use (&$stored): string {
				return (string) $stored;
			}
		);

		$this->report()->run(ranAt: new DateTimeImmutable('2026-12-29T03:00:00+00:00'));
		$shown = $this->report()->latest();

		$this->assertSame(expected: '2026-12-29T03:00:00+00:00', actual: $shown['ranAt']);
		$this->assertSame(expected: [3, 2], actual: array_column(array: $shown['findings'], column_key: 'count'));
		$this->assertSame(expected: [101, 102, 103], actual: $shown['findings'][0]['samples']);
		$this->assertSame(expected: [7, 8], actual: $shown['findings'][1]['samples']);
	}//end testAnAdministratorSeesWhatTheIndexIsMissing()

	/**
	 * A probe that could not run keeps its reason and has no samples.
	 *
	 * @return void
	 */
	public function testRunKeepsTheReasonOfAProbeThatCouldNotRun(): void {
		$this->check->method('slugs')->willReturn(['index-missing']);
		$this->check->method('checkOne')->willReturn(
			['slug' => 'index-missing', 'title' => 'Missing', 'count' => 0, 'unavailable' => 'search backend down']
		);

		$report = $this->report()->run(ranAt: new DateTimeImmutable('2026-12-29T10:00:00+00:00'));

		$this->assertSame(expected: [], actual: $report['findings'][0]['samples']);
		$this->assertSame(expected: 'search backend down', actual: $report['findings'][0]['unavailable']);
	}//end testRunKeepsTheReasonOfAProbeThatCouldNotRun()

	/**
	 * A stored report is read back with its findings re-indexed.
	 *
	 * @return void
	 */
	public function testLatestReadsTheStoredReport(): void {
		$stored = (string) json_encode(['ranAt' => '2026-12-29T10:00:00+00:00', 'findings' => [5 => ['slug' => 'index-stale']]]);
		$this->appConfig->method('getValueString')->with(AppIdentity::APP_ID, IndexReconciliationReport::CONFIG_KEY, '')->willReturn($stored);

		$this->assertSame(
			expected: ['ranAt' => '2026-12-29T10:00:00+00:00', 'findings' => [['slug' => 'index-stale']]],
			actual: $this->report()->latest()
		);
	}//end testLatestReadsTheStoredReport()

	/**
	 * Nothing stored, unreadable or incomplete reports all read as no report.
	 *
	 * @return void
	 */
	public function testLatestIsNullWithoutAUsableReport(): void {
		$this->appConfig->method('getValueString')->willReturnOnConsecutiveCalls(
			'',
			'not json',
			'{"ranAt":"2026-12-29T10:00:00+00:00"}',
			'{"ranAt":5,"findings":[]}'
		);
		$report = $this->report();

		$this->assertNull(actual: $report->latest());
		$this->assertNull(actual: $report->latest());
		$this->assertNull(actual: $report->latest());
		$this->assertNull(actual: $report->latest());
	}//end testLatestIsNullWithoutAUsableReport()
}//end class
