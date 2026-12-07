<?php

/**
 * OpenRegister DmnMappingReport
 *
 * What a DMN import could not take, element by element.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Dmn\Interchange
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Dmn\Interchange;

use JsonSerializable;

/**
 * The refusals and notes of one DMN import.
 *
 * A refusal names the element and the reason; any refusal means nothing is
 * stored. A note records something the import did that the author should
 * know about but that loses nothing (a diagram layout skipped, the round-trip
 * copy set aside because the table was edited elsewhere).
 *
 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
 */
final class DmnMappingReport implements JsonSerializable {

	/**
	 * The refusals.
	 *
	 * @var array<int, array{element: string, reason: string}>
	 */
	private array $refusals = [];

	/**
	 * The notes.
	 *
	 * @var array<int, array{element: string, note: string}>
	 */
	private array $notes = [];

	/**
	 * Refuse an element.
	 *
	 * @param string $element Where: the element, with its id when it has one.
	 * @param string $reason  Why it cannot be imported.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function refuse(string $element, string $reason): void {
		$this->refusals[] = ['element' => $element, 'reason' => $reason];
	}//end refuse()

	/**
	 * Note something that loses nothing.
	 *
	 * @param string $element Where.
	 * @param string $note    What happened.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function note(string $element, string $note): void {
		$this->notes[] = ['element' => $element, 'note' => $note];
	}//end note()

	/**
	 * Take over another report's refusals and notes.
	 *
	 * @param DmnMappingReport $other The report to take from.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function absorb(DmnMappingReport $other): void {
		array_push($this->refusals, ...$other->refusals());
		array_push($this->notes, ...$other->notes());
	}//end absorb()

	/**
	 * Whether anything was refused.
	 *
	 * @return bool True when the import must store nothing.
	 *
	 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function refused(): bool {
		return $this->refusals !== [];
	}//end refused()

	/**
	 * The refusals.
	 *
	 * @return array<int, array{element: string, reason: string}>
	 *
	 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function refusals(): array {
		return $this->refusals;
	}//end refusals()

	/**
	 * The notes.
	 *
	 * @return array<int, array{element: string, note: string}>
	 *
	 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function notes(): array {
		return $this->notes;
	}//end notes()

	/**
	 * The report as JSON.
	 *
	 * @return array{refusals: array<int, array{element: string, reason: string}>, notes: array<int, array{element: string, note: string}>}
	 *
	 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function jsonSerialize(): array {
		return ['refusals' => $this->refusals, 'notes' => $this->notes];
	}//end jsonSerialize()
}//end class
