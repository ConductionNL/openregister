<?php

/**
 * QualityAuditPass — what one evaluation of a quality audit is asked to do.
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

/**
 * The audit definition, the moment, who started it, and where failing records go.
 *
 * @spec openspec/specs/data-quality-scoring/spec.md#requirement-a-quality-audit-run-is-kept-with-its-failures-and-the-tolerance-it-was-judged-against-req-rcn-004
 */
final class QualityAuditPass {

	/**
	 * Where each failing record goes, or null to collect them in the result.
	 *
	 * @var (callable(array{record: string, rules: array<int, string>}): void)|null
	 */
	public readonly mixed $onFailure;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $audit     The audit definition; its faults are checked by the caller.
	 * @param DateTimeImmutable    $now       The moment of the run.
	 * @param string               $startedBy The user id, or `schedule`, that started the run.
	 * @param callable|null        $onFailure Receives each failing record as `array{record, rules}`
	 *                                        instead of the result collecting it, so a large
	 *                                        population is never held in memory (ADR-009).
	 */
	public function __construct(
		public readonly array $audit,
		public readonly DateTimeImmutable $now,
		public readonly string $startedBy,
		?callable $onFailure = null,
	) {
		$this->onFailure = $onFailure;
	}//end __construct()
}//end class
