<?php

/**
 * One DMN rule while its cells are read: its id, the cells read so far and the output columns that name them.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Dmn\Interchange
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
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Dmn\Interchange;

/**
 * A rule being read by {@see DmnImportColumns::rule()}: it names the place of the
 * next cell for a refusal, takes the cells in order and answers the rule as the
 * evaluator stores it.
 *
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
 */
final class DmnRuleDraft {

	/**
	 * The input cells read so far.
	 *
	 * @var array<int, string>
	 */
	private array $inputEntries = [];

	/**
	 * The output cells read so far.
	 *
	 * @var array<int, mixed>
	 */
	private array $outputEntries = [];

	/**
	 * The rule's description, null while it has none.
	 *
	 * @var string|null
	 */
	private ?string $description = null;

	/**
	 * Constructor.
	 *
	 * @param string                           $id      The rule id, without the prefix an export wrote.
	 * @param array<int, array<string, mixed>> $outputs The output columns read so far, to name a cell's column.
	 */
	public function __construct(
		public readonly string $id,
		private readonly array $outputs,
	) {
	}//end __construct()

	/**
	 * Where the next input cell sits, for a refusal.
	 *
	 * @return string "rule <id>, input <position>", counted from 1.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function inputWhere(): string {
		return sprintf('rule %s, input %d', $this->id, (count($this->inputEntries) + 1));
	}//end inputWhere()

	/**
	 * Where the next output cell sits, for a refusal: its column's name, its position when the column has none.
	 *
	 * @return string "rule <id>, output <column>".
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function outputWhere(): string {
		$index = count($this->outputEntries);

		return sprintf('rule %s, output %s', $this->id, (string)($this->outputs[$index]['name'] ?? $index));
	}//end outputWhere()

	/**
	 * Take the next input cell.
	 *
	 * @param string $entry The cell's test.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function addInput(string $entry): void {
		$this->inputEntries[] = $entry;
	}//end addInput()

	/**
	 * Take the next output cell.
	 *
	 * @param mixed $entry The cell's value.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function addOutput(mixed $entry): void {
		$this->outputEntries[] = $entry;
	}//end addOutput()

	/**
	 * Take the rule's description; a later one replaces an earlier one.
	 *
	 * @param string $text The description.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function describe(string $text): void {
		$this->description = $text;
	}//end describe()

	/**
	 * The rule as the evaluator stores it.
	 *
	 * @return array<string, mixed> id, inputEntries, outputEntries, and the description when there is one.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function toArray(): array {
		$rule = ['id' => $this->id, 'inputEntries' => $this->inputEntries, 'outputEntries' => $this->outputEntries];
		if ($this->description !== null) {
			$rule['description'] = $this->description;
		}

		return $rule;
	}//end toArray()
}//end class
