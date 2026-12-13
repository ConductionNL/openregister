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
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Archival\ObjectTrailRedaction;
use OCA\OpenRegister\Service\Archival\TrailRedactionRequest;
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
	 * @param ExpiredObjectStoreInterface $store     Where the objects live.
	 * @param RetentionServiceInterface   $retention The legal-hold check.
	 * @param IAppConfig                  $appConfig The app configuration.
	 * @param LoggerInterface             $logger    The logger.
	 * @param ObjectTrailRedaction        $trail     Takes removed values out of the audit trail.
	 */
	public function __construct(
		private readonly ExpiredObjectStoreInterface $store,
		private readonly RetentionServiceInterface $retention,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly ObjectTrailRedaction $trail,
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
		foreach ($this->store->optedInTables() as $table) {
			$report    = $this->sweepTable(register: $table['register'], schema: $table['schema'], now: $now, dryRun: $dryRun);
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
	 * @param array{register: string, schema: string, deleted: int, anonymised: int, archived: int, kept: int, held: int, failed: int, left: int} $report The schema's report.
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
	 * @param Register          $register The register.
	 * @param Schema            $schema   The schema.
	 * @param DateTimeImmutable $now      The moment of the run.
	 * @param bool              $dryRun   Count only.
	 *
	 * @return array{register: string, schema: string, deleted: int, anonymised: int, archived: int, kept: int, held: int, failed: int, left: int}
	 */
	private function sweepTable(Register $register, Schema $schema, DateTimeImmutable $now, bool $dryRun): array {
		$report      = self::emptyReport(register: $register, schema: $schema);
		$declaration = ExpiryDeclaration::of(schema: $schema);
		if ($declaration === null) {
			return $report;
		}

		$total = $this->store->countExpired(register: $register, schema: $schema, now: $now);
		$batch = $this->store->expired(register: $register, schema: $schema, now: $now, limit: $this->batchSize());
		foreach ($batch as $object) {
			$outcome = $this->handle(table: [$register, $schema], declaration: $declaration, object: $object, dryRun: $dryRun);
			$report[$outcome]++;
		}

		$report['left'] = max(0, $total - count($batch));

		return $report;
	}//end sweepTable()

	/**
	 * A report for one table with every count at zero.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return array{register: string, schema: string, deleted: int, anonymised: int, archived: int, kept: int, held: int, failed: int, left: int}
	 */
	private static function emptyReport(Register $register, Schema $schema): array {
		$counts = array_fill_keys(['deleted', 'anonymised', 'archived', 'kept', 'held', 'failed', 'left'], 0);
		return [
			'register' => (string)($register->getSlug() ?? $register->getId()),
			'schema' => (string)($schema->getSlug() ?? $schema->getId()),
		] + $counts;
	}//end emptyReport()

	/**
	 * Handle one expired object and say what happened: deleted, anonymised, archived, kept, held or failed.
	 *
	 * @param array{0: Register, 1: Schema} $table       The register and schema.
	 * @param ExpiryDeclaration             $declaration The schema's expiry.
	 * @param ObjectEntity                  $object      The object.
	 * @param bool                          $dryRun      Count only.
	 *
	 * @return string
	 */
	private function handle(array $table, ExpiryDeclaration $declaration, ObjectEntity $object, bool $dryRun): string {
		if ($this->retention->hasActiveLegalHold(object: $object) === true) {
			return 'held';
		}

		$action = $declaration->actionFor(data: $object->getObject());
		if ($dryRun === true) {
			return self::OUTCOMES[$action];
		}

		try {
			return $this->apply(table: $table, declaration: $declaration, object: $object, action: $action);
		} catch (Throwable $error) {
			$this->logFailure(action: $action, object: $object, error: $error);
			return 'failed';
		}
	}//end handle()

	/**
	 * Log an action that threw on one object.
	 *
	 * @param string       $action The action that failed.
	 * @param ObjectEntity $object The object.
	 * @param Throwable    $error  What it threw.
	 *
	 * @return void
	 */
	private function logFailure(string $action, ObjectEntity $object, Throwable $error): void {
		$this->logger->error(
			'[ExpiredObjectSweep] '.$action.' failed for object '.(string)$object->getUuid().': '.$error->getMessage(),
			['app' => 'openregister', 'exception' => $error]
		);
	}//end logFailure()

	/**
	 * Delete, anonymise, archive or keep one object and write its audit entry.
	 *
	 * @param array{0: Register, 1: Schema} $table       The register and schema.
	 * @param ExpiryDeclaration             $declaration The schema's expiry.
	 * @param ObjectEntity                  $object      The object.
	 * @param string                        $action      One of ExpiryDeclaration::ACTIONS.
	 *
	 * @return string deleted, anonymised, archived, kept or failed.
	 */
	private function apply(array $table, ExpiryDeclaration $declaration, ObjectEntity $object, string $action): string {
		return match ($action) {
			ExpiryDeclaration::ACTION_DELETE => $this->delete(table: $table, object: $object),
			ExpiryDeclaration::ACTION_ARCHIVE => $this->archive(table: $table, object: $object),
			ExpiryDeclaration::ACTION_KEEP => $this->keep(table: $table, object: $object),
			default => $this->anonymise(table: $table, declaration: $declaration, object: $object),
		};
	}//end apply()

	/**
	 * The audit context every action records: the expiry the object had, read before the action clears it.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array{expires: string|null}
	 */
	private static function auditContext(ObjectEntity $object): array {
		return ['expires' => $object->getExpires()?->format(DATE_ATOM)];
	}//end auditContext()

	/**
	 * Delete one object and audit it.
	 *
	 * @param array{0: Register, 1: Schema} $table  The register and schema.
	 * @param ObjectEntity                  $object The object.
	 *
	 * @return string deleted or failed.
	 */
	private function delete(array $table, ObjectEntity $object): string {
		$context = self::auditContext(object: $object);
		if ($this->store->delete(register: $table[0], schema: $table[1], object: $object) === false) {
			return 'failed';
		}

		$this->store->audit(object: $object, action: self::AUDIT_DELETED, context: $context);
		return 'deleted';
	}//end delete()

	/**
	 * Archive one object and audit it.
	 *
	 * @param array{0: Register, 1: Schema} $table  The register and schema.
	 * @param ObjectEntity                  $object The object.
	 *
	 * @return string archived.
	 */
	private function archive(array $table, ObjectEntity $object): string {
		$context = self::auditContext(object: $object);
		$this->store->archive(register: $table[0], schema: $table[1], object: $object, reason: self::ARCHIVE_REASON);
		$this->store->audit(object: $object, action: self::AUDIT_ARCHIVED, context: $context);
		return 'archived';
	}//end archive()

	/**
	 * Keep one object (its expiry cleared) and audit it.
	 *
	 * @param array{0: Register, 1: Schema} $table  The register and schema.
	 * @param ObjectEntity                  $object The object.
	 *
	 * @return string kept.
	 */
	private function keep(array $table, ObjectEntity $object): string {
		$context = self::auditContext(object: $object);
		$this->store->keep(register: $table[0], schema: $table[1], object: $object);
		$this->store->audit(object: $object, action: self::AUDIT_KEPT, context: $context);
		return 'kept';
	}//end keep()

	/**
	 * Anonymise one object and audit it. The removed values first leave the
	 * object's earlier audit entries.
	 *
	 * @param array{0: Register, 1: Schema} $table       The register and schema.
	 * @param ExpiryDeclaration             $declaration The schema's expiry.
	 * @param ObjectEntity                  $object      The object.
	 *
	 * @return string anonymised.
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md#requirement-anonymisation-takes-the-removed-values-out-of-the-audit-trail-req-exp-004
	 */
	private function anonymise(array $table, ExpiryDeclaration $declaration, ObjectEntity $object): string {
		$context    = self::auditContext(object: $object) + ['kept' => $declaration->keep];
		$anonymised = $declaration->anonymised(data: $object->getObject());
		// The trail first: a redaction that fails leaves the object as it was, so the next run takes it again.
		$this->redactTrail(declaration: $declaration, object: $object, anonymised: $anonymised);
		$this->store->anonymise(register: $table[0], schema: $table[1], object: $object, data: $anonymised);
		$this->store->audit(object: $object, action: self::AUDIT_ANONYMISED, context: $context);

		return 'anonymised';
	}//end anonymise()

	/**
	 * Take an anonymised object's removed values out of its earlier audit entries.
	 * The object's own identity is always kept; the act entry names the sweep as the job.
	 *
	 * @param ExpiryDeclaration    $declaration The schema's expiry.
	 * @param ObjectEntity         $object      The object.
	 * @param array<string, mixed> $anonymised  The object's data after anonymisation.
	 *
	 * @return void
	 */
	private function redactTrail(ExpiryDeclaration $declaration, ObjectEntity $object, array $anonymised): void {
		$this->trail->redactTrail(
			object: $object,
			redaction: new TrailRedactionRequest(
				profile: self::AUDIT_ANONYMISED,
				keep: array_values(array_unique(array_merge($declaration->keep, ['id']))),
				after: $anonymised,
				job: self::TRAIL_JOB
			)
		);
	}//end redactTrail()
}//end class
