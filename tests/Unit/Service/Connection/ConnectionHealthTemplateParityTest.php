<?php
/**
 * Parity between the old connection health report and the connection-health-report template.
 *
 * One fixture of connections and synchronization runs goes through ConnectionHealthReportBuilder,
 * and through the template's sections the way the report engine reads them: each section's
 * condition (ReportCondition), the period from the template's dateField, the grouping key and
 * the missing-keys rule (ReportSectionPeriods::missingFromPeriod). Every figure the old report
 * shows must come out the same.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Connection
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/connection-health-report-engine-template/specs/scheduled-report-jobs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Connection;

use DateTimeImmutable;
use OCA\OpenRegister\Search\Service\Reporting\ReportCondition;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupedTable;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionPeriods;
use OCA\OpenRegister\Service\Connection\ConnectionHealthReportBuilder;
use OCA\OpenRegister\Service\Connection\ConnectionRegistryReader;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * The template gives the same figures as the old builder on one fixture.
 */
final class ConnectionHealthTemplateParityTest extends TestCase {

	private const NOW = '2026-11-13T07:00:00+00:00';

	private const LOOKBACK_HOURS = 24;

	/**
	 * The template's sections by key.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $sections = [];

	/**
	 * The fixture rows by schema slug.
	 *
	 * @var array<string, list<array<string, mixed>>>
	 */
	private array $rows = [];

	/**
	 * Read the seeded template and build the fixture.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../../lib/Settings/report_templates_register.json'), true, 512, JSON_THROW_ON_ERROR);
		$templates = array_column($register['x-openregister']['seedData']['objects']['report-templates'], null, 'slug');
		$this->sections = array_column($templates['connection-health-report']['sections'], null, 'key');
		$this->rows = $this->fixture();
	}//end setUp()

	/**
	 * The connections the template lists as needing attention are the ones the old report lists.
	 *
	 * @return void
	 */
	public function testTheConnectionsThatNeedAttentionAreTheSame(): void {
		$condition = new ReportCondition($this->sections['attention-connections']['condition']);
		$picked = array_values(
			array_filter(
				$this->rows['app_connection'],
				fn (array $row): bool => $condition->matches($row, $this->now())
			)
		);

		$old = array_values(
			array_filter(
				$this->oldRows('attention'),
				static fn (array $row): bool => in_array($row['status'], ['error', 'unavailable', 'limited', 'simulated'], true)
			)
		);

		$this->assertSame(
			array_column($old, 'status'),
			array_column($picked, 'status')
		);
		$this->assertCount(4, $picked);
	}//end testTheConnectionsThatNeedAttentionAreTheSame()

	/**
	 * The synchronizations with a failed run in the period are the same.
	 *
	 * @return void
	 */
	public function testTheSynchronizationsWithAFailedRunAreTheSame(): void {
		$groups = $this->grouped($this->periodRuns(0), $this->sections['attention-failed']['condition']);

		$old = array_filter($this->oldRows('attention'), static fn (array $row): bool => str_contains($row['status'], 'runs failed'));

		$this->assertEqualsCanonicalizing($this->namesOf(array_keys($groups)), array_column($old, 'name'));
		$this->assertSame(['sync-a' => 2], $groups);
	}//end testTheSynchronizationsWithAFailedRunAreTheSame()

	/**
	 * The synchronizations that ran in the previous period and not in this one are the same.
	 *
	 * @return void
	 */
	public function testTheSynchronizationsThatStoppedRunningAreTheSame(): void {
		$current = $this->asGroups($this->grouped($this->periodRuns(0), null));
		$previous = $this->asGroups($this->grouped($this->periodRuns(1), null));
		$missing = (new ReportSectionPeriods())->missingFromPeriod($current, $previous);

		$old = array_filter($this->oldRows('attention'), static fn (array $row): bool => $row['status'] === 'stopped running');

		$this->assertEqualsCanonicalizing($this->namesOf(array_column($missing, 'key')), array_column($old, 'name'));
		$this->assertCount(1, $missing);
	}//end testTheSynchronizationsThatStoppedRunningAreTheSame()

	/**
	 * The runs still running after 6 hours are the same.
	 *
	 * @return void
	 */
	public function testTheStuckRunsAreTheSame(): void {
		$condition = new ReportCondition($this->sections['attention-stuck']['condition']);
		$picked = array_values(
			array_filter(
				$this->periodRuns(0),
				fn (array $row): bool => $condition->matches($row, $this->now())
			)
		);

		$old = array_values(array_filter($this->oldRows('attention'), static fn (array $row): bool => $row['status'] === 'stuck'));

		$this->assertSame(array_column($old, 'last'), array_column($picked, 'startedAt'));
		$this->assertCount(1, $picked);
	}//end testTheStuckRunsAreTheSame()

	/**
	 * The runs per synchronization in the period, and the found, created, updated and invalid
	 * totals, are the figures of the section's metrics.
	 *
	 * @return void
	 */
	public function testTheRunsPerSynchronizationAreTheSame(): void {
		$metrics = ReportGroupedTable::metrics(section: $this->sections['runs-per-source']);
		$this->assertSame(['runs', 'found', 'created', 'updated', 'invalid'], array_column($metrics, 'as'));

		$template = [];
		foreach ($this->periodRuns(0) as $run) {
			$name = $this->namesOf([(string)$run['synchronizationId']])[0];
			foreach ($metrics as $metric) {
				$value = 1;
				if ($metric['metric'] === 'sum') {
					$value = (int)($run[$metric['field']] ?? 0);
				}

				$template[$name][$metric['as']] = (($template[$name][$metric['as']] ?? 0) + $value);
			}
		}

		$old = [];
		foreach ($this->oldRows('runs') as $row) {
			foreach ($metrics as $metric) {
				$old[$row['name']][$metric['as']] = (int)$row[$metric['as']];
			}
		}

		$this->assertCount(3, $old);
		ksort($old);
		ksort($template);
		$this->assertSame($old, $template);
		$this->assertSame(['runs' => 2, 'found' => 4, 'created' => 0, 'updated' => 0, 'invalid' => 0], $old['Pull B']);
		$this->assertSame(['runs' => 4, 'found' => 0, 'created' => 10, 'updated' => 0, 'invalid' => 1], $old['Pull A']);
	}//end testTheRunsPerSynchronizationAreTheSame()

	/**
	 * The succeeded and failed runs per synchronization are the counts of the two conditional
	 * grouped sections.
	 *
	 * @return void
	 */
	public function testTheSucceededAndFailedRunsPerSynchronizationAreTheSame(): void {
		$succeeded = $this->grouped($this->periodRuns(0), $this->sections['runs-succeeded']['condition']);
		$failed = $this->grouped($this->periodRuns(0), $this->sections['attention-failed']['condition']);

		$old = [];
		$template = [];
		foreach ($this->oldRows('runs') as $row) {
			$old[$row['name']] = [(int)$row['succeeded'], (int)$row['failed']];
		}

		foreach ($this->rows['synchronization'] as $sync) {
			if (isset($old[$sync['name']]) === true) {
				$template[$sync['name']] = [($succeeded[$sync['id']] ?? 0), ($failed[$sync['id']] ?? 0)];
			}
		}

		ksort($old);
		ksort($template);
		$this->assertSame($old, $template);
		$this->assertSame(['Pull A' => [2, 2], 'Pull B' => [2, 0], 'Pull D' => [0, 0]], $old);
	}//end testTheSucceededAndFailedRunsPerSynchronizationAreTheSame()

	/**
	 * Every connection is listed, sorted by app, as in the old report.
	 *
	 * @return void
	 */
	public function testEveryConnectionIsListedInTheSameOrder(): void {
		$sort = $this->sections['connections']['sort'];
		$rows = $this->rows['app_connection'];
		usort($rows, static fn (array $a, array $b): int => strcmp((string)$a[$sort], (string)$b[$sort]));

		$old = $this->oldRows('connections');
		$this->assertCount(6, $old);

		$this->assertSame(array_column($old, 'app'), array_column($rows, 'app'));
		$this->assertSame(array_column($old, 'status'), array_column($rows, 'status'));
	}//end testEveryConnectionIsListedInTheSameOrder()

	/**
	 * The report's moment.
	 *
	 * @return DateTimeImmutable
	 */
	private function now(): DateTimeImmutable {
		return new DateTimeImmutable(self::NOW);
	}//end now()

	/**
	 * The runs whose dateField falls in a period: 0 is the report's period, 1 the one before it.
	 *
	 * @param int $periodsBack How many periods back.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function periodRuns(int $periodsBack): array {
		$to = ($this->now()->getTimestamp() - ($periodsBack * self::LOOKBACK_HOURS * 3600));
		$from = ($to - (self::LOOKBACK_HOURS * 3600));
		return array_values(
			array_filter(
				$this->rows['synchronization_run'],
				static function (array $run) use ($from, $to): bool {
					$started = strtotime((string)$run['startedAt']);
					return $started >= $from && $started < $to;
				}
			)
		);
	}//end periodRuns()

	/**
	 * Count rows per synchronizationId, after an optional condition.
	 *
	 * @param list<array<string, mixed>> $runs      The rows.
	 * @param string|null                $condition The section's condition.
	 *
	 * @return array<string, int>
	 */
	private function grouped(array $runs, ?string $condition): array {
		$matcher = null;
		if ($condition !== null) {
			$matcher = new ReportCondition($condition);
		}

		$groups = [];
		foreach ($runs as $run) {
			if ($matcher !== null && $matcher->matches($run, $this->now()) === false) {
				continue;
			}

			$key = (string)$run['synchronizationId'];
			$groups[$key] = (($groups[$key] ?? 0) + 1);
		}

		return $groups;
	}//end grouped()

	/**
	 * Groups as the engine hands them to missingFromPeriod.
	 *
	 * @param array<string, int> $groups Counts per key.
	 *
	 * @return list<array{key: string, value: int}>
	 */
	private function asGroups(array $groups): array {
		$out = [];
		foreach ($groups as $key => $value) {
			$out[] = ['key' => (string)$key, 'value' => $value];
		}

		return $out;
	}//end asGroups()

	/**
	 * The synchronization names the old report shows for these ids.
	 *
	 * @param list<string> $ids The synchronization ids.
	 *
	 * @return list<string>
	 */
	private function namesOf(array $ids): array {
		$names = array_column($this->rows['synchronization'], 'name', 'id');
		return array_map(static fn (string $id): string => ($names[$id] ?? $id), array_map('strval', $ids));
	}//end namesOf()

	/**
	 * The old builder's CSV rows of one section, keyed by column.
	 *
	 * @param string $section attention, runs or connections.
	 *
	 * @return list<array<string, string>>
	 */
	private function oldRows(string $section): array {
		$reader = $this->createMock(ConnectionRegistryReader::class);
		$rows = $this->rows;
		$reader->method('rows')->willReturnCallback(
			static fn (string $schemaSlug, int $limit, array $sort = []): array => array_slice(($rows[$schemaSlug] ?? []), 0, $limit)
		);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));

		$report = (new ConnectionHealthReportBuilder(reader: $reader, l10n: $l10n))->build(lookbackHours: self::LOOKBACK_HOURS, now: $this->now());

		$lines = array_values(array_filter(explode("\n", substr($report->csv, 3)), static fn (string $line): bool => $line !== ''));
		$header = str_getcsv(array_shift($lines), ',', '"', '');
		$out = [];
		foreach ($lines as $line) {
			$row = array_combine($header, str_getcsv($line, ',', '"', ''));
			if ($row['section'] === $section) {
				$out[] = $row;
			}
		}

		return $out;
	}//end oldRows()

	/**
	 * Connections with every status, and runs over two periods: sync-a fails twice, sync-b
	 * runs well, sync-c ran only in the previous period, sync-d has one run stuck.
	 *
	 * @return array<string, list<array<string, mixed>>>
	 */
	private function fixture(): array {
		$runs = [];
		$now = $this->now()->getTimestamp();
		$at = static fn (int $hoursAgo): string => gmdate('Y-m-d\TH:i:sP', ($now - ($hoursAgo * 3600)));
		foreach ([2, 5, 9, 13] as $index => $hoursAgo) {
			$status = 'success';
			if ($index < 2) {
				$status = 'failed';
			}

			$runs[] = [
				'synchronizationId' => 'sync-a', 'status' => $status, 'startedAt' => $at($hoursAgo), 'finishedAt' => $at($hoursAgo),
				'message' => '401',
				'created' => ($index + 1),
				'invalid' => (int)($index === 3),
			];
		}

		foreach ([1, 4, 30] as $hoursAgo) {
			$runs[] = ['synchronizationId' => 'sync-b', 'status' => 'success', 'startedAt' => $at($hoursAgo), 'finishedAt' => $at($hoursAgo), 'found' => 2];
		}

		foreach ([26, 40] as $hoursAgo) {
			$runs[] = ['synchronizationId' => 'sync-c', 'status' => 'success', 'startedAt' => $at($hoursAgo), 'finishedAt' => $at($hoursAgo)];
		}

		$runs[] = ['synchronizationId' => 'sync-d', 'status' => 'running', 'startedAt' => $at(8)];
		$runs[] = ['synchronizationId' => 'sync-d', 'status' => 'running', 'startedAt' => $at(3)];
		$runs[] = ['synchronizationId' => 'sync-d', 'status' => 'success', 'startedAt' => $at(28), 'finishedAt' => $at(28)];

		usort($runs, static fn (array $a, array $b): int => strcmp((string)$b['startedAt'], (string)$a['startedAt']));

		return [
			'source' => [['id' => 'src-1', 'name' => 'Zaaksysteem']],
			'synchronization' => [
				['id' => 'sync-a', 'name' => 'Pull A', 'sourceId' => 'src-1'],
				['id' => 'sync-b', 'name' => 'Pull B', 'sourceId' => 'src-1'],
				['id' => 'sync-c', 'name' => 'Pull C', 'sourceId' => 'src-1'],
				['id' => 'sync-d', 'name' => 'Pull D', 'sourceId' => 'src-1'],
			],
			'synchronization_run' => $runs,
			'app_connection' => [
				['app' => 'a-app', 'key' => 'one', 'title' => 'One', 'status' => 'error', 'statusMessage' => 'down'],
				['app' => 'b-app', 'key' => 'two', 'title' => 'Two', 'status' => 'configured'],
				['app' => 'c-app', 'key' => 'three', 'title' => 'Three', 'status' => 'unavailable'],
				['app' => 'd-app', 'key' => 'four', 'title' => 'Four', 'status' => 'limited'],
				['app' => 'e-app', 'key' => 'five', 'title' => 'Five', 'status' => 'simulated'],
				['app' => 'f-app', 'key' => 'six', 'title' => 'Six', 'status' => 'simulated', 'reportedOnly' => true],
			],
		];
	}//end fixture()
}//end class
