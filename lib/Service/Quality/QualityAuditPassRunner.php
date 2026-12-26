<?php

/**
 * QualityAuditPassRunner — runs one pass of a quality audit over its population.
 *
 * Reads the population a page at a time, hands the members to
 * {@see QualityAuditEvaluator} and writes the failing records in batches.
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
 * @spec openspec/specs/data-quality-scoring/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Quality;

use Generator;
use OCA\OpenRegister\Db\QualityAudit;
use OCA\OpenRegister\Db\QualityAuditRun;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use DateTime;
use DateTimeImmutable;

/**
 * Evaluates an audit's population into a run, writing failures in batches.
 *
 * @spec openspec/specs/data-quality-scoring/spec.md#requirement-a-quality-audit-run-is-kept-with-its-failures-and-the-tolerance-it-was-judged-against-req-rcn-004
 */
class QualityAuditPassRunner {

	private const PAGE = 200;

	private const FAILURE_BATCH = 100;

	/**
	 * @param QualityAuditEvaluator    $evaluator Evaluates a pass over the population.
	 * @param QualityAuditStores       $stores    Stores the failures.
	 * @param ObjectOperationsInterface $objects  Reads the population.
	 */
	public function __construct(
		private readonly QualityAuditEvaluator $evaluator,
		private readonly QualityAuditStores $stores,
		private readonly ObjectOperationsInterface $objects,
	) {
	}//end __construct()

	/**
	 * A point in time as the entities store it.
	 *
	 * @param DateTimeImmutable $at The moment.
	 *
	 * @return DateTime The same moment, mutable.
	 *
	 * @spec openspec/specs/data-quality-scoring/spec.md#requirement-a-quality-audit-run-is-kept-with-its-failures-and-the-tolerance-it-was-judged-against-req-rcn-004
	 */
	public function moment(DateTimeImmutable $at): DateTime {
		return DateTime::createFromImmutable($at);
	}//end moment()

	/**
	 * Evaluate the population into a stored run, writing its failures in batches.
	 *
	 * @param QualityAudit      $audit The audit.
	 * @param QualityAuditRun   $run   The stored run.
	 * @param DateTimeImmutable $now   The moment of the run.
	 *
	 * @return array{evaluated: int, score: float, verdict: string, failed: int} The outcome.
	 *
	 * @spec openspec/specs/data-quality-scoring/spec.md#requirement-a-quality-audit-run-is-kept-with-its-failures-and-the-tolerance-it-was-judged-against-req-rcn-004
	 */
	public function evaluated(QualityAudit $audit, QualityAuditRun $run, DateTimeImmutable $now): array {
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
