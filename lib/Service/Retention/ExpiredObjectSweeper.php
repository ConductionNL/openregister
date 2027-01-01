<?php

/**
 * ExpiredObjectSweeper: deletes, anonymises, archives or keeps the expired objects of opted-in schemas.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Retention
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/expired-object-sweep/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Retention;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\RetentionServiceInterface;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * For every schema that declares `x-openregister.expiry`, deletes,
 * anonymises, archives or keeps each object whose expiry has passed (its
 * disposition, openregister#2743), skips objects under an
 * active legal hold, writes one audit entry per object and one log line per
 * schema. A dry run counts what a run would do and changes nothing.
 *
 * @psalm-type SweepReport = array{register: string, schema: string, deleted: int, anonymised: int,
 *     archived: int, kept: int, held: int, failed: int, left: int}
 * @phpstan-type SweepReport array{register: string, schema: string, deleted: int, anonymised: int,
 *     archived: int, kept: int, held: int, failed: int, left: int}
 */
class ExpiredObjectSweeper {

	public const AUDIT_DELETED = 'expiry.deleted';

	public const AUDIT_ANONYMISED = 'expiry.anonymised';

	public const AUDIT_ARCHIVED = 'expiry.archived';

	public const AUDIT_KEPT = 'expiry.kept';

	/**
	 * The reason an archive by the sweep carries on its marker.
	 */
	public const ARCHIVE_REASON = 'Retention period ended: archived by the expiry sweep.';

	/**
	 * The report key each action counts under.
	 */
	private const OUTCOMES = [
		ExpiryDeclaration::ACTION_DELETE => 'deleted',
		ExpiryDeclaration::ACTION_ANONYMISE => 'anonymised',
		ExpiryDeclaration::ACTION_ARCHIVE => 'archived',
		ExpiryDeclaration::ACTION_KEEP => 'kept',
	];

	/**
	 * The job a trail redaction's act entry names.
	 */
	public const TRAIL_JOB = 'expiry-sweep';

	public const CONFIG_ENABLED = 'expiry_sweep_enabled';

	public const CONFIG_BATCH = 'expiry_sweep_batch';

	public const DEFAULT_BATCH = 500;

	/**
	 * Constructor.
	 *
	 * @param ExpiredSweepOutcomes      $outcomes  Applies the actions and shapes the report they are
	 *                                             counted in; its store is where the objects live.
	 * @param RetentionServiceInterface $retention The legal-hold check.
	 * @param IAppConfig                $appConfig The app configuration.
	 * @param LoggerInterface           $logger    The logger.
	 */
	public function __construct(
		private readonly ExpiredSweepOutcomes $outcomes,
		private readonly RetentionServiceInterface $retention,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether the daily sweep is switched on (default on).
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md
	 */
	public function isEnabled(): bool {
		return $this->appConfig->getValueBool('openregister', self::CONFIG_ENABLED, true);
	}//end isEnabled()

	/**
	 * How many objects one run handles per schema (default 500, at least 1).
	 *
	 * @return int
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md
	 */
	public function batchSize(): int {
		return max(1, $this->appConfig->getValueInt('openregister', self::CONFIG_BATCH, self::DEFAULT_BATCH));
	}//end batchSize()

	/**
	 * Run the sweep, or with $dryRun count what it would do.
	 *
	 * @param DateTimeImmutable $now    The moment of the run.
	 * @param bool              $dryRun Count only, change nothing.
	 *
	 * @return array<int, array{register: string, schema: string, deleted: int, anonymised: int, archived: int, kept: int,
	 *     held: int, failed: int, left: int}>
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md
	 */
	public function sweep(DateTimeImmutable $now, bool $dryRun=false): array {
		$reports = [];
		$run     = new ExpiredSweepRun(now: $now, dryRun: $dryRun);
		foreach ($this->outcomes->store->optedInTables() as $table) {
			$report    = $this->sweepTable(table: $table, run: $run);
			$reports[] = $report;
			if ($dryRun === false) {
				$this->logReport(report: $report);
			}
		}

		return $reports;
	}//end sweep()

	/**
	 * Write the one log line a schema's run leaves.
	 *
	 * @param SweepReport $report The schema's report.
	 *
	 * @return void
	 */
	private function logReport(array $report): void {
		$this->logger->info(
			vsprintf(
				'[ExpiredObjectSweep] %s/%s deleted=%d anonymised=%d archived=%d kept=%d held=%d failed=%d left=%d',
				array_values($report)
			),
			['app' => 'openregister'] + $report
		);
	}//end logReport()

	/**
	 * Sweep one table.
	 *
	 * @param array{register: \OCA\OpenRegister\Db\Register, schema: \OCA\OpenRegister\Db\Schema} $table The register and schema.
	 * @param ExpiredSweepRun                          $run   The moment of the run and whether it only counts.
	 *
	 * @return array{register: string, schema: string, deleted: int, anonymised: int, archived: int, kept: int, held: int, failed: int, left: int}
	 */
	private function sweepTable(array $table, ExpiredSweepRun $run): array {
		$report      = $this->outcomes->emptyReport(register: $table['register'], schema: $table['schema']);
		$declaration = ExpiryDeclaration::of(schema: $table['schema']);
		if ($declaration === null) {
			return $report;
		}

		$sweep = new ExpiredTableSweep(register: $table['register'], schema: $table['schema'], declaration: $declaration, dryRun: $run->dryRun);
		$total = $this->outcomes->store->countExpired(register: $sweep->register, schema: $sweep->schema, now: $run->now);
		$batch = $this->outcomes->store->expired(register: $sweep->register, schema: $sweep->schema, now: $run->now, limit: $this->batchSize());
		$report = $this->tallyBatch(sweep: $sweep, batch: $batch, report: $report);
		$report['left'] = max(0, $total - count($batch));

		return $report;
	}//end sweepTable()

	/**
	 * Handle each object of a batch and count its outcome in the report.
	 *
	 * @param ExpiredTableSweep    $sweep  The register, schema and expiry, and whether the run only counts.
	 * @param array<ObjectEntity>  $batch  The expired objects of this pass.
	 * @param array<string, mixed> $report The table's report so far.
	 *
	 * @return array<string, mixed> The report with each outcome counted.
	 */
	private function tallyBatch(ExpiredTableSweep $sweep, array $batch, array $report): array {
		foreach ($batch as $object) {
			$outcome          = $this->handle(sweep: $sweep, object: $object);
			$report[$outcome] = ((int) $report[$outcome] + 1);
		}

		return $report;
	}//end tallyBatch()

	/**
	 * Handle one expired object and say what happened: deleted, anonymised, archived, kept, held or failed.
	 *
	 * @param ExpiredTableSweep $sweep  The register, schema and expiry, and whether the run only counts.
	 * @param ObjectEntity      $object The object.
	 *
	 * @return string
	 */
	private function handle(ExpiredTableSweep $sweep, ObjectEntity $object): string {
		if ($this->retention->hasActiveLegalHold(object: $object) === true) {
			return 'held';
		}

		$action = $sweep->declaration->actionFor(data: $object->getObject());
		if ($sweep->dryRun === true) {
			return self::OUTCOMES[$action];
		}

		try {
			return $this->outcomes->apply(sweep: $sweep, object: $object);
		} catch (Throwable $error) {
			$this->logFailure(what: $action.' failed for object '.(string)$object->getUuid(), error: $error);
			return 'failed';
		}
	}//end handle()

	/**
	 * Log an action that threw on one object.
	 *
	 * @param string    $what  The action that failed and on which object.
	 * @param Throwable $error What it threw.
	 *
	 * @return void
	 */
	private function logFailure(string $what, Throwable $error): void {
		$this->logger->error(
			'[ExpiredObjectSweep] '.$what.': '.$error->getMessage(),
			['app' => 'openregister', 'exception' => $error]
		);
	}//end logFailure()
}//end class
