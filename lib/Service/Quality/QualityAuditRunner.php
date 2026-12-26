<?php

/**
 * QualityAuditRunner — runs a quality audit over its population and keeps the run.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Quality
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/data-quality-scoring/spec.md#requirement-a-quality-audit-run-is-kept-with-its-failures-and-the-tolerance-it-was-judged-against-req-rcn-004
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Quality;

use DateTime;
use DateTimeImmutable;
use Generator;
use OCA\OpenRegister\Db\QualityAudit;
use OCA\OpenRegister\Db\QualityAuditRun;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use Throwable;

/**
 * The run side of a quality audit: executes the population query a page at a
 * time, hands the members to {@see QualityAuditEvaluator}, and stores the run
 * with the tolerance as it stood and the failing records beside it (D-4).
 *
 * @spec openspec/specs/data-quality-scoring/spec.md#requirement-a-quality-audit-run-is-kept-with-its-failures-and-the-tolerance-it-was-judged-against-req-rcn-004
 */
class QualityAuditRunner {

	/**
	 * The population members read per page (ADR-009).
	 *
	 * @var int
	 */
	private const PAGE = 200;

	/**
	 * The failing records written per batch.
	 *
	 * @var int
	 */
	private const FAILURE_BATCH = 100;

	/**
	 * The verdict of a run that could not finish.
	 *
	 * @var string
	 */
	public const VERDICT_ERROR = 'error';

	/**
	 * Constructor.
	 *
	 * @param QualityAuditStores        $stores    The audit definitions and their runs.
	 * @param QualityAuditEvaluator     $evaluator The run, over the save-time scorer.
	 * @param ObjectOperationsInterface $objects   The population query.
	 */
	public function __construct(
		private readonly QualityAuditStores $stores,
		private readonly QualityAuditEvaluator $evaluator,
		private readonly ObjectOperationsInterface $objects,
	) {
	}//end __construct()

	/**
	 * Run an audit now and keep the run.
	 *
	 * The run row is written first and its outcome after, so its failing
	 * records can be written in batches while the population is read in pages.
	 *
	 * @param QualityAudit      $audit     The audit.
	 * @param string            $startedBy The user id, or `schedule`.
	 * @param DateTimeImmutable $now       The moment of the run.
	 *
	 * @return QualityAuditRun The kept run.
	 *
	 * @spec openspec/specs/data-quality-scoring/spec.md#requirement-a-quality-audit-run-is-kept-with-its-failures-and-the-tolerance-it-was-judged-against-req-rcn-004
	 */
	public function run(QualityAudit $audit, string $startedBy, DateTimeImmutable $now): QualityAuditRun {
		$run = self::newRun(audit: $audit, startedBy: $startedBy);
		$run->setStartedAt(DateTime::createFromImmutable($now));
		$run = $this->stores->runs->persist(run: $run);

		try {
			$result = $this->evaluated(audit: $audit, run: $run, now: $now);
		} catch (Throwable $e) {
			$this->markFailed(run: $run);
			throw $e;
		}

		$run = $this->finished(run: $run, result: $result);
		$audit->setLastRunAt(DateTime::createFromImmutable($now));
		$this->stores->audits->persist(audit: $audit);

		return $run;
	}//end run()

	/**
	 * Mark a run that could not finish, so it says so rather than sitting in the
	 * trend as a run with no verdict that reads as still going.
	 *
	 * @param QualityAuditRun $run The stored run.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-quality-scoring/spec.md#requirement-a-quality-audit-run-is-kept-with-its-failures-and-the-tolerance-it-was-judged-against-req-rcn-004
	 */
	private function markFailed(QualityAuditRun $run): void {
		$run->setVerdict(self::VERDICT_ERROR);
		$this->stores->runs->persist(run: $run);
	}//end markFailed()

	/**
	 * A new run of an audit, judged against the audit's tolerance as it is now.
	 *
	 * @param QualityAudit $audit     The audit.
	 * @param string       $startedBy The user id, or `schedule`.
	 *
	 * @return QualityAuditRun The run, not yet stored and without its start time.
	 *
	 * @spec openspec/specs/data-quality-scoring/spec.md#requirement-a-quality-audit-run-is-kept-with-its-failures-and-the-tolerance-it-was-judged-against-req-rcn-004
	 */
	private static function newRun(QualityAudit $audit, string $startedBy): QualityAuditRun {
		$run = new QualityAuditRun();
		$run->setAuditId((int)$audit->getId());
		$run->setStartedBy($startedBy);
		$run->setTolerance((float)$audit->getTolerance());

		return $run;
	}//end newRun()

	/**
	 * Store a run's outcome.
	 *
	 * @param QualityAuditRun                                                   $run    The stored run.
	 * @param array{evaluated: int, score: float, verdict: string, failed: int} $result The outcome.
	 *
	 * @return QualityAuditRun The kept run.
	 *
	 * @spec openspec/specs/data-quality-scoring/spec.md#requirement-a-quality-audit-run-is-kept-with-its-failures-and-the-tolerance-it-was-judged-against-req-rcn-004
	 */
	private function finished(QualityAuditRun $run, array $result): QualityAuditRun {
		$run->setEvaluated($result['evaluated']);
		$run->setScore($result['score']);
		$run->setVerdict($result['verdict']);
		$run->setFailed($result['failed']);

		return $this->stores->runs->persist(run: $run);
	}//end finished()

	/**
	 * Evaluate the population into a stored run, writing its failures in batches.
	 *
	 * @param QualityAudit      $audit The audit.
	 * @param QualityAuditRun   $run   The stored run.
	 * @param DateTimeImmutable $now   The moment of the run.
	 *
	 * @return array{evaluated: int, score: float, verdict: string, failed: int} The outcome.
	 */
	private function evaluated(QualityAudit $audit, QualityAuditRun $run, DateTimeImmutable $now): array {
		$runId  = (int)$run->getId();
		$buffer = [];
		$pass   = new QualityAuditPass(
			audit: $audit->definition(),
			now: $now,
			startedBy: (string)$run->getStartedBy(),
			onFailure: $this->failureSink(runId: $runId, buffer: $buffer)
		);
		$result = $this->evaluator->evaluate(pass: $pass, population: $this->population(audit: $audit));
		if ($buffer !== []) {
			$this->stores->runs->addFailures(runId: $runId, failures: $buffer);
		}

		return $result;
	}//end evaluated()

	/**
	 * The failure callback of a pass: it buffers failing records and writes them a batch at a time.
	 *
	 * @param int                           $runId  The stored run's id.
	 * @param array<int, array<mixed>>      $buffer The buffer, shared with the caller, which writes what is left.
	 *
	 * @return callable(array): void The callback.
	 *
	 * @spec openspec/specs/data-quality-scoring/spec.md#requirement-a-quality-audit-run-is-kept-with-its-failures-and-the-tolerance-it-was-judged-against-req-rcn-004
	 */
	private function failureSink(int $runId, array &$buffer): callable {
		return function (array $failure) use (&$buffer, $runId): void {
			$buffer[] = $failure;
			if (count($buffer) >= self::FAILURE_BATCH) {
				$this->stores->runs->addFailures(runId: $runId, failures: $buffer);
				$buffer = [];
			}
		};
	}//end failureSink()

	/**
	 * The population of an audit, read a page at a time.
	 *
	 * The query runs without the caller's RBAC: an audit is declared and run
	 * by an administrator over the whole population it names, and a scheduled
	 * run has no caller at all. What it returns is identities and rule labels,
	 * never the records' contents.
	 *
	 * @param QualityAudit $audit The audit.
	 *
	 * @return Generator<int, mixed> The members.
	 *
	 * @SuppressWarnings(PHPMD.CountInLoopExpression) The counted list changes on every pass, so the count cannot be hoisted.
	 */
	private function population(QualityAudit $audit): Generator {
		$filters = self::populationFilters(audit: $audit);
		$offset  = 0;
		do {
			$page = $this->objects->findAll(
				config: ['filters' => $filters, 'limit' => self::PAGE, 'offset' => $offset],
				_rbac: false,
				_multitenancy: false
			);
			foreach ($page as $member) {
				yield $member;
			}

			$offset += self::PAGE;
		} while (count($page) === self::PAGE);
	}//end population()

	/**
	 * The filters that select an audit's population: its own filters, narrowed to its register and schema.
	 *
	 * @param QualityAudit $audit The audit.
	 *
	 * @return array<string, mixed> The filters.
	 */
	private static function populationFilters(QualityAudit $audit): array {
		return array_merge(
			($audit->getFilters() ?? []),
			['register' => $audit->getRegisterRef(), 'schema' => $audit->getSchemaRef()]
		);
	}//end populationFilters()
}//end class
