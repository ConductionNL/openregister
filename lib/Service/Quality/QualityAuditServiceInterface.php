<?php

/**
 * QualityAuditServiceInterface — what callers ask of the quality audits.
 *
 * Controllers, their supports and the schedule job type against this
 * interface rather than QualityAuditService, so the class can change
 * without touching them (#16979).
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

use DateTimeImmutable;
use OCA\OpenRegister\Db\QualityAudit;
use OCA\OpenRegister\Db\QualityAuditRun;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * Save, run, trend and export of quality audits.
 *
 * @spec openspec/specs/data-quality-scoring/spec.md
 */
interface QualityAuditServiceInterface {

	/**
	 * Who a scheduled run was started by.
	 *
	 * @var string
	 */
	public const STARTED_BY_SCHEDULE = 'schedule';

	/**
	 * The verdict of a run that could not finish.
	 *
	 * @var string
	 */
	public const VERDICT_ERROR = 'error';

	/**
	 * Save an audit declaration, new or changed. A faulty one is refused naming each fault.
	 *
	 * Changing an audit never touches its runs: each run keeps the tolerance
	 * it was judged against (D-4).
	 *
	 * @param array<string, mixed> $input    The declaration: name, population {register, schema, filters}, rules, tolerance, schedule.
	 * @param QualityAudit|null    $existing The audit being changed, or null for a new one.
	 * @param string|null          $actor    The user saving it.
	 *
	 * @return QualityAudit The saved audit.
	 *
	 * @throws QualityAuditRefusedException When the declaration has faults.
	 *
	 * @spec openspec/specs/data-quality-scoring/spec.md#requirement-a-quality-audit-declares-a-population-a-rule-set-and-a-tolerance-req-rcn-003
	 */
	public function save(array $input, ?QualityAudit $existing, ?string $actor): QualityAudit;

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
	public function run(QualityAudit $audit, string $startedBy, DateTimeImmutable $now): QualityAuditRun;

	/**
	 * Run every scheduled audit that is due. One audit failing does not stop the rest.
	 *
	 * @param DateTimeImmutable $now The moment of the pass.
	 *
	 * @return int The number of audits run.
	 *
	 * @spec openspec/specs/data-quality-scoring/spec.md#requirement-a-quality-audit-declares-a-population-a-rule-set-and-a-tolerance-req-rcn-003
	 */
	public function runDue(DateTimeImmutable $now): int;

	/**
	 * An audit's runs in sequence, oldest first: the trend.
	 *
	 * @param QualityAudit $audit The audit.
	 * @param ListQuery    $query The page.
	 *
	 * @return QualityAuditRun[] The runs.
	 *
	 * @spec openspec/specs/data-quality-scoring/spec.md#requirement-a-quality-audit-run-is-kept-with-its-failures-and-the-tolerance-it-was-judged-against-req-rcn-004
	 */
	public function trend(QualityAudit $audit, ListQuery $query): array;

	/**
	 * The failing records of a run as CSV, read a page at a time.
	 *
	 * @param QualityAuditRun $run The run.
	 *
	 * @return string The CSV: `record,rules`, one row per failing record.
	 *
	 * @spec openspec/specs/data-quality-scoring/spec.md#requirement-a-quality-audit-run-is-kept-with-its-failures-and-the-tolerance-it-was-judged-against-req-rcn-004
	 */
	public function failuresCsv(QualityAuditRun $run): string;

	/**
	 * Remove an audit with its runs and their failing records.
	 *
	 * @param QualityAudit $audit The audit.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-quality-scoring/spec.md#requirement-a-quality-audit-declares-a-population-a-rule-set-and-a-tolerance-req-rcn-003
	 */
	public function delete(QualityAudit $audit): void;
}//end interface
