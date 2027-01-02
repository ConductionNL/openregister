<?php

/**
 * OpenRegister DmnImport
 *
 * Reads a DMN 1.3 decision table into a stored decision table.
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

use DOMDocument;
use DOMElement;
use OCA\OpenRegister\Service\Dmn\DecisionTableValidator;

/**
 * DMN 1.3 in, a stored table out, or a report of what could not be taken.
 *
 * Takes the subset the evaluator runs: one decision holding one decision
 * table, hit policies UNIQUE, FIRST, PRIORITY, ANY and COLLECT without
 * aggregation, unary-test inputs, literal outputs, typed columns. Every other
 * construct is refused by name, never dropped. The diagram layout (DMNDI) is
 * skipped with a note: it is drawing, not decision.
 *
 * When the file carries the round-trip copy written by `DmnExport` and the
 * decision table still matches it, the copy is the result, so export then
 * import reproduces the table exactly. A table edited in another modeler no
 * longer matches its copy; then the DMN elements are read and the copy is set
 * aside with a note.
 *
 * The result passes through `DecisionTableValidator`, so import refuses exactly
 * what a save refuses. No network, no DTD, no external entities.
 *
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
 */
final class DmnImport {

	/**
	 * The hit policies the evaluator runs.
	 *
	 * @var array<int, string>
	 */
	private const HIT_POLICIES = ['UNIQUE', 'FIRST', 'PRIORITY', 'ANY', 'COLLECT'];

	/**
	 * DMN and FEEL type names to the evaluator's column types.
	 *
	 * @var array<string, string>
	 */
	private const TYPES = [
		'string'  => 'string',
		'number'  => 'number',
		'double'  => 'number',
		'integer' => 'integer',
		'long'    => 'integer',
		'boolean' => 'boolean',
		'date'    => 'date',
	];

	/**
	 * The DMN children of a decision that are read, by the part they are; a second
	 * decision table, and every other child, is refused.
	 *
	 * @var array<string, array<int, string>>
	 */
	private const DECISION_PARTS = [
		'table'       => ['decisionTable'],
		'copy'        => ['extensionElements'],
		'description' => ['description'],
		'ignored'     => ['question', 'allowedAnswers', 'variable'],
	];

	/**
	 * DOM reads.
	 *
	 * @var DmnElements
	 */
	private readonly DmnElements $dom;

	/**
	 * Reads and compares the round-trip copy.
	 *
	 * @var DmnRoundTripCopy
	 */
	private readonly DmnRoundTripCopy $copies;

	/**
	 * Constructor.
	 *
	 * @param DecisionTableValidator $validator Refuses what a save refuses.
	 * @param DmnExport              $export    Re-exports the round-trip copy, to tell whether the table still matches it.
	 */
	public function __construct(
		private readonly DecisionTableValidator $validator,
		DmnExport $export,
	) {
		$this->dom    = new DmnElements();
		$this->copies = new DmnRoundTripCopy(export: $export, dom: $this->dom);
	}//end __construct()

	/**
	 * Read a DMN document.
	 *
	 * @param string      $xml      The DMN 1.3 XML.
	 * @param string|null $decision The id or name of the decision to take, required when the file holds more than one.
	 *
	 * @return array{table: array<string, mixed>|null, report: DmnMappingReport} The table, null when anything was refused.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function import(string $xml, ?string $decision=null): array {
		$report = new DmnMappingReport();
		$table  = $this->tableIn(xml: $xml, wanted: $decision, report: $report);
		if ($table !== null && $report->refused() === false) {
			$this->validate(table: $table, report: $report);
		}

		if ($report->refused() === true) {
			$table = null;
		}

		return ['table' => $table, 'report' => $report];
	}//end import()

	/**
	 * The table read from the chosen decision of a document.
	 *
	 * @param string           $xml    The DMN 1.3 XML.
	 * @param string|null      $wanted The id or name of the decision to take.
	 * @param DmnMappingReport $report Takes refusals and notes.
	 *
	 * @return array<string, mixed>|null The table, null when no decision could be read.
	 */
	private function tableIn(string $xml, ?string $wanted, DmnMappingReport $report): ?array {
		$root = $this->definitions(xml: $xml, report: $report);
		if ($root === null) {
			return null;
		}

		$chosen = (new DmnDecisionChoice(dom: $this->dom, report: $report))->choose(root: $root, wanted: $wanted);
		if ($chosen === null) {
			return null;
		}

		return $this->mapDecision(decision: $chosen, report: $report);
	}//end tableIn()

	/**
	 * Refuse what a save refuses.
	 *
	 * @param array<string, mixed> $table  The table read.
	 * @param DmnMappingReport     $report Takes the refusals.
	 *
	 * @return void
	 */
	private function validate(array $table, DmnMappingReport $report): void {
		foreach ($this->validator->validate(table: $table) as $problem) {
			$report->refuse(element: 'decisionTable', reason: $problem);
		}
	}//end validate()

	/**
	 * Parse the document and return its `definitions` root.
	 *
	 * @param string           $xml    The XML.
	 * @param DmnMappingReport $report Takes the refusal.
	 *
	 * @return DOMElement|null The root, null when refused.
	 */
	private function definitions(string $xml, DmnMappingReport $report): ?DOMElement {
		$root = $this->rootOf(xml: $xml, report: $report);
		if ($root === null) {
			return null;
		}

		if ($this->isDefinitions(root: $root) === false) {
			self::refuseNotDefinitions(root: $root, report: $report);
			return null;
		}

		return $root;
	}//end definitions()

	/**
	 * The document element of a well-formed file without a DOCTYPE; anything else is refused.
	 *
	 * @param string           $xml    The file.
	 * @param DmnMappingReport $report Collects the refusal.
	 *
	 * @return DOMElement|null The root, or null when refused.
	 */
	private function rootOf(string $xml, DmnMappingReport $report): ?DOMElement {
		if (preg_match('/<!DOCTYPE/i', $xml) === 1) {
			$report->refuse(element: 'DOCTYPE', reason: 'A DMN file with a document type declaration is not read: no DTDs, no external entities.');
			return null;
		}

		$root = $this->documentElement(xml: $xml);
		if ($root === null) {
			$report->refuse(element: 'document', reason: 'The file is not well-formed XML.');
		}

		return $root;
	}//end rootOf()

	/**
	 * Refuse a root that is not DMN 1.3 definitions, naming what it is.
	 *
	 * @param DOMElement       $root   The document element.
	 * @param DmnMappingReport $report Collects the refusal.
	 *
	 * @return void
	 */
	private static function refuseNotDefinitions(DOMElement $root, DmnMappingReport $report): void {
		$report->refuse(
			element: (string)$root->localName,
			reason: sprintf(
				'Not a DMN 1.3 document: the root must be definitions in %s, this is %s in %s.',
				DmnExport::NS_DMN,
				(string)$root->localName,
				(string)($root->namespaceURI ?? 'no namespace')
			)
		);
	}//end refuseNotDefinitions()

	/**
	 * Whether a document element is a DMN 1.3 `definitions`.
	 *
	 * @param DOMElement $root The document element.
	 *
	 * @return bool
	 */
	private function isDefinitions(DOMElement $root): bool {
		return $root->localName === 'definitions' && $root->namespaceURI === DmnExport::NS_DMN;
	}//end isDefinitions()

	/**
	 * Parse the XML without network access.
	 *
	 * @param string $xml The XML.
	 *
	 * @return DOMElement|null The document element, null when the XML is empty or not well-formed.
	 */
	private function documentElement(string $xml): ?DOMElement {
		if (trim($xml) === '') {
			return null;
		}

		$doc = new DOMDocument();
		$doc->preserveWhiteSpace = false;
		$previous = libxml_use_internal_errors(true);
		$loaded   = $doc->loadXML($xml, LIBXML_NONET);
		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		if ($loaded !== true) {
			return null;
		}

		return $doc->documentElement;
	}//end documentElement()

	/**
	 * The stored table for one decision.
	 *
	 * The elements are read into a report of their own: a copy that still
	 * matches the table wins, and then what only the copy can carry (an output
	 * that is a list) is no refusal.
	 *
	 * @param DOMElement       $decision The decision.
	 * @param DmnMappingReport $report   Takes refusals and notes.
	 *
	 * @return array<string, mixed>|null The table, null when the decision holds no decision table.
	 */
	private function mapDecision(DOMElement $decision, DmnMappingReport $report): ?array {
		$parts = $this->decisionParts(decision: $decision, report: $report);
		if ($parts['table'] === null) {
			$report->refuse(element: $this->dom->named(element: $decision), reason: 'The decision holds no decision table.');
			return null;
		}

		[$table, $elements] = $this->tableFromElements(decision: $decision, parts: $parts);
		if ($parts['copy'] !== null && $this->copies->matches(decision: $decision, copy: $parts['copy']) === true) {
			return $parts['copy'];
		}

		// A copy that no longer matches is set aside: the DMN elements win.
		self::noteCopySetAside(elements: $elements, copy: $parts['copy']);
		$report->absorb(other: $elements);

		return $table;
	}//end mapDecision()

	/**
	 * The decision table as its DMN elements describe it, with what reading them reported.
	 *
	 * @param DOMElement                                                       $decision The decision.
	 * @param array{table: DOMElement, copy: array|null, description: string} $parts    Its parts.
	 *
	 * @return array{0: array, 1: DmnMappingReport} The table and its own report.
	 */
	private function tableFromElements(DOMElement $decision, array $parts): array {
		$elements = new DmnMappingReport();
		$table    = $this->described(
			table: $this->mapTable(decision: $decision, decisionTable: $parts['table'], report: $elements),
			description: $parts['description']
		);

		return [$table, $elements];
	}//end tableFromElements()

	/**
	 * Note that an OpenRegister copy that no longer matches the DMN elements is set aside.
	 *
	 * @param DmnMappingReport $elements The decision's own report.
	 * @param array|null       $copy     The copy, or null when the decision carried none.
	 *
	 * @return void
	 */
	private static function noteCopySetAside(DmnMappingReport $elements, ?array $copy): void {
		if ($copy === null) {
			return;
		}

		$elements->note(
			element: 'extensionElements',
			note: 'The decision was changed after it was exported here; it is read from the DMN elements and the OpenRegister copy is set aside.'
		);
	}//end noteCopySetAside()

	/**
	 * The table with the decision's description, when it has one.
	 *
	 * @param array<string, mixed> $table       The table read from the elements.
	 * @param string               $description The decision's description.
	 *
	 * @return array<string, mixed> The table.
	 */
	private function described(array $table, string $description): array {
		if ($description !== '') {
			$table['description'] = $description;
		}

		return $table;
	}//end described()

	/**
	 * A decision's table, copy and description; anything else in it is refused.
	 *
	 * @param DOMElement       $decision The decision.
	 * @param DmnMappingReport $report   Takes refusals.
	 *
	 * @return array{table: DOMElement|null, copy: array<string, mixed>|null, description: string} The parts.
	 */
	private function decisionParts(DOMElement $decision, DmnMappingReport $report): array {
		$parts = ['table' => null, 'copy' => null, 'description' => ''];
		foreach ($this->dom->children(parent: $decision) as $child) {
			match ($this->newPartOf(child: $child, parts: $parts)) {
				'table' => $parts['table'] = $child,
				'copy' => $parts['copy'] = $this->copies->read(extension: $child),
				'description' => $parts['description'] = trim((string)$child->textContent),
				'ignored' => null,
				default => $report->refuse(element: $this->dom->named(element: $child), reason: 'Only the decision table of a decision is imported.'),
			};
		}

		return $parts;
	}//end decisionParts()

	/**
	 * Which part of a decision a child is, given the parts already found: a second table counts as none.
	 *
	 * @param DOMElement                                                     $child A child of the decision.
	 * @param array{table: DOMElement|null, copy: mixed, description: string} $parts The parts found so far.
	 *
	 * @return string|null The part.
	 */
	private function newPartOf(DOMElement $child, array $parts): ?string {
		$part = $this->partOf(child: $child);
		if ($part === 'table' && $parts['table'] !== null) {
			// Only the first decision table is imported; a second one is refused.
			return null;
		}

		return $part;
	}//end newPartOf()

	/**
	 * Which part of a decision a child is (see DECISION_PARTS), null when it is none.
	 *
	 * @param DOMElement $child A child of the decision.
	 *
	 * @return string|null The part.
	 */
	private function partOf(DOMElement $child): ?string {
		foreach (self::DECISION_PARTS as $part => $names) {
			if ($this->dom->isDmn(element: $child, names: $names) === true) {
				return $part;
			}
		}

		return null;
	}//end partOf()

	/**
	 * The stored table read from a decision table's elements.
	 *
	 * @param DOMElement       $decision      The decision.
	 * @param DOMElement       $decisionTable Its decision table.
	 * @param DmnMappingReport $report        Takes refusals.
	 *
	 * @return array<string, mixed> The table.
	 */
	private function mapTable(DOMElement $decision, DOMElement $decisionTable, DmnMappingReport $report): array {
		$key   = trim($decision->getAttribute('id'));
		$table = [
			'key'       => $key,
			'name'      => self::decisionName(decision: $decision, key: $key),
			'hitPolicy' => $this->hitPolicy(decisionTable: $decisionTable, report: $report),
			'inputs'    => [],
			'outputs'   => [],
			'rules'     => [],
		];

		return $this->tableColumns(table: $table, decisionTable: $decisionTable, report: $report);
	}//end mapTable()

	/**
	 * The table with the inputs, outputs and rules read from the decision table's children, in document order.
	 *
	 * A rule is read against the columns read before it; any other child the
	 * evaluator does not run is refused on the report.
	 *
	 * @param array<string, mixed> $table         The table so far, with empty inputs, outputs and rules.
	 * @param DOMElement           $decisionTable The decision table.
	 * @param DmnMappingReport     $report        Takes refusals.
	 *
	 * @return array<string, mixed> The table.
	 */
	private function tableColumns(array $table, DOMElement $decisionTable, DmnMappingReport $report): array {
		$columns = new DmnImportColumns(report: $report, types: self::TYPES, dom: $this->dom);
		foreach ($this->dom->children(parent: $decisionTable) as $child) {
			match (true) {
				$this->dom->isDmn(element: $child, names: ['input']) => $table['inputs'][] = $columns->input(input: $child),
				$this->dom->isDmn(element: $child, names: ['output']) => $table['outputs'][] = $columns->output(output: $child),
				$this->dom->isDmn(element: $child, names: ['rule']) => $table['rules'][] = $columns->rule(rule: $child, table: $table),
				$this->dom->isDmn(element: $child, names: ['description', 'extensionElements']) => null,
				default => $report->refuse(element: $this->dom->named(element: $child), reason: 'Not part of the decision table the evaluator runs.'),
			};
		}

		return $table;
	}//end tableColumns()

	/**
	 * The decision's name, else its id.
	 *
	 * @param DOMElement $decision The decision.
	 * @param string     $key      Its id.
	 *
	 * @return string The name.
	 */
	private static function decisionName(DOMElement $decision, string $key): string {
		$name = trim($decision->getAttribute('name'));
		if ($name === '') {
			return $key;
		}

		return $name;
	}//end decisionName()

	/**
	 * The hit policy; one the evaluator does not run, or an aggregation, is refused.
	 *
	 * @param DOMElement       $decisionTable The decision table.
	 * @param DmnMappingReport $report        Takes refusals.
	 *
	 * @return string The hit policy, UNIQUE when none is declared.
	 */
	private function hitPolicy(DOMElement $decisionTable, DmnMappingReport $report): string {
		$hitPolicy = strtoupper(trim($decisionTable->getAttribute('hitPolicy')));
		if ($hitPolicy === '') {
			$hitPolicy = 'UNIQUE';
		}

		if (in_array($hitPolicy, self::HIT_POLICIES, true) === false) {
			$report->refuse(
				element: 'decisionTable@hitPolicy',
				reason: sprintf('The hit policy %s is not one the evaluator runs (%s).', $hitPolicy, implode(', ', self::HIT_POLICIES))
			);
		}

		self::refuseAggregation(decisionTable: $decisionTable, report: $report);

		return $hitPolicy;
	}//end hitPolicy()

	/**
	 * Refuse a COLLECT aggregation: the evaluator has none.
	 *
	 * @param DOMElement       $decisionTable The decision table.
	 * @param DmnMappingReport $report        Collects the refusal.
	 *
	 * @return void
	 */
	private static function refuseAggregation(DOMElement $decisionTable, DmnMappingReport $report): void {
		if ($decisionTable->hasAttribute('aggregation') === true) {
			$report->refuse(
				element: 'decisionTable@aggregation',
				reason: sprintf('COLLECT with aggregation %s is not in the evaluator.', $decisionTable->getAttribute('aggregation'))
			);
		}
	}//end refuseAggregation()
}//end class
