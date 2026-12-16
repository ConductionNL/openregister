<?php

/**
 * Progress and elapsed time of the import jobs that are running.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Observability
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/production-observability/spec.md#requirement-performance-baseline-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Observability;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\AppHost\IMetricsProvider;
use OCA\OpenRegister\AppHost\Observability\MetricSample;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Publishes `import_objects_processed_total{job_id,phase}` and `import_duration_seconds{job_id}`.
 *
 * A bulk import is an `openregister_import_previews` job: it first decides every row
 * (`previewing`, progress in `processed`) and then writes the decisions (`committing`,
 * progress in `applied` + `failed`). Only jobs in one of those two states are published, so
 * the series end with the job and the label set stays as small as the number of running
 * imports. The duration is the time since the job was created. Jobs that cannot be read
 * publish no samples, with a warning.
 *
 * @spec openspec/specs/production-observability/spec.md#requirement-performance-baseline-metrics
 */
class ImportJobMetricsProvider implements IMetricsProvider {

	/**
	 * The import job table.
	 *
	 * @var string
	 */
	private const TABLE = 'openregister_import_previews';

	/**
	 * The running import states; equal to ImportPreview::STATE_PREVIEWING and STATE_COMMITTING (pinned by a test).
	 *
	 * @var string
	 */
	public const STATE_PREVIEWING = 'previewing';

	/**
	 * The committing import state.
	 *
	 * @var string
	 */
	public const STATE_COMMITTING = 'committing';

	/**
	 * The phase label of each running state.
	 *
	 * @var array<string, string>
	 */
	private const PHASES = [
		self::STATE_PREVIEWING => 'preview',
		self::STATE_COMMITTING => 'commit',
	];

	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db     Reads the running jobs.
	 * @param ITimeFactory    $time   The clock the elapsed time ends at.
	 * @param LoggerInterface $logger Logs jobs that cannot be read.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly ITimeFactory $time,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The progress counter, then the elapsed time gauge.
	 *
	 * @return array<int, MetricSample>
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-performance-baseline-metrics
	 */
	#[\Override]
	public function metrics(): array {
		$now  = $this->time->getTime();
		$jobs = $this->publishableJobs();

		return [
			self::processedMetric(jobs: $jobs),
			self::durationMetric(jobs: $jobs, now: $now),
		];
	}//end metrics()

	/**
	 * The running jobs that have an id and a known phase, each with its labels.
	 *
	 * @return list<array{jobId: string, phase: string, row: array<string, mixed>}>
	 */
	private function publishableJobs(): array {
		$jobs = [];
		foreach ($this->runningJobs() as $row) {
			$jobId = (string) ($row['uuid'] ?? '');
			$phase = (self::PHASES[(string) ($row['state'] ?? '')] ?? null);
			if ($jobId !== '' && $phase !== null) {
				$jobs[] = ['jobId' => $jobId, 'phase' => $phase, 'row' => $row];
			}
		}

		return $jobs;
	}//end publishableJobs()

	/**
	 * The progress counter: rows decided (preview) or written (commit) per job.
	 *
	 * @param list<array{jobId: string, phase: string, row: array<string, mixed>}> $jobs The publishable jobs.
	 *
	 * @return MetricSample
	 */
	private static function processedMetric(array $jobs): MetricSample {
		$samples = [];
		foreach ($jobs as $job) {
			$samples[] = ['labels' => ['job_id' => $job['jobId'], 'phase' => $job['phase']], 'value' => self::doneOf(job: $job)];
		}

		return new MetricSample(
			name: 'import_objects_processed_total',
			type: 'counter',
			help: 'Rows a running import job has decided (phase preview) or written (phase commit)',
			samples: $samples
		);
	}//end processedMetric()

	/**
	 * The rows a job has done in its phase: `processed` while previewing, `applied` + `failed` while committing.
	 *
	 * @param array{jobId: string, phase: string, row: array<string, mixed>} $job The job.
	 *
	 * @return int
	 */
	private static function doneOf(array $job): int {
		$row = $job['row'];
		if ($job['phase'] === 'commit') {
			return ((int) ($row['applied'] ?? 0) + (int) ($row['failed'] ?? 0));
		}

		return (int) ($row['processed'] ?? 0);
	}//end doneOf()

	/**
	 * The elapsed time gauge: seconds since creation per job with a readable creation time.
	 *
	 * @param list<array{jobId: string, phase: string, row: array<string, mixed>}> $jobs The publishable jobs.
	 * @param int                                                                  $now  The Unix time it ends at.
	 *
	 * @return MetricSample
	 */
	private static function durationMetric(array $jobs, int $now): MetricSample {
		$samples = [];
		foreach ($jobs as $job) {
			$started = self::timestampOf(value: ($job['row']['created'] ?? null));
			if ($started !== null) {
				$samples[] = ['labels' => ['job_id' => $job['jobId']], 'value' => max(0, ($now - $started))];
			}
		}

		return new MetricSample(name: 'import_duration_seconds', type: 'gauge', help: 'Seconds since a running import job was created', samples: $samples);
	}//end durationMetric()

	/**
	 * The jobs in a running state, or none when they cannot be read.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function runningJobs(): array {
		try {
			return $this->queryRunningJobs();
		} catch (Throwable $e) {
			$this->logger->warning('[Observability] import job progress could not be read: '.$e->getMessage());
			return [];
		}
	}//end runningJobs()

	/**
	 * Read the jobs in a running state, oldest first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function queryRunningJobs(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('uuid', 'state', 'processed', 'applied', 'failed', 'created')
			->from(self::TABLE)
			->where($qb->expr()->in('state', $qb->createNamedParameter(array_keys(self::PHASES), IQueryBuilder::PARAM_STR_ARRAY)))
			->orderBy('id');
		$result = $qb->executeQuery();
		$rows   = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end queryRunningJobs()

	/**
	 * The Unix time of a stored creation time (UTC), or null when there is none.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return int|null
	 */
	private static function timestampOf(mixed $value): ?int {
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		try {
			return (new DateTimeImmutable($value, new DateTimeZone('UTC')))->getTimestamp();
		} catch (Throwable $e) {
			return null;
		}
	}//end timestampOf()
}//end class
