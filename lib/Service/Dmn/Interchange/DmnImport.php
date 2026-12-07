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
use JsonException;
use OCA\OpenRegister\Service\Dmn\DecisionTableValidator;
use Throwable;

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
 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
 */
final class DmnImport {

	/**
	 * The DMN diagram interchange namespace, skipped with a note.
	 *
	 * @var string
	 */
	public const NS_DMNDI = 'https://www.omg.org/spec/DMN/20191111/DMNDI/';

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
	 * Constructor.
	 *
	 * @param DecisionTableValidator $validator Refuses what a save refuses.
	 * @param DmnExport              $export    Re-exports the round-trip copy, to tell whether the table still matches it.
	 */
	public function __construct(
		private readonly DecisionTableValidator $validator,
		private readonly DmnExport $export,
	) {
	}//end __construct()

	/**
	 * Read a DMN document.
	 *
	 * @param string      $xml      The DMN 1.3 XML.
	 * @param string|null $decision The id or name of the decision to take, required when the file holds more than one.
	 *
	 * @return array{table: array<string, mixed>|null, report: DmnMappingReport} The table, null when anything was refused.
	 *
	 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function import(string $xml, ?string $decision=null): array {
		$report = new DmnMappingReport();
		$root   = $this->definitions(xml: $xml, report: $report);
		$chosen = null;
		if ($root !== null) {
			$chosen = $this->chooseDecision(root: $root, wanted: $decision, report: $report);
		}

		$table = null;
		if ($chosen !== null) {
			$table = $this->mapDecision(decision: $chosen, report: $report);
		}

		if ($table !== null && $report->refused() === false) {
			foreach ($this->validator->validate(table: $table) as $problem) {
				$report->refuse(element: 'decisionTable', reason: $problem);
			}
		}

		if ($report->refused() === true) {
			$table = null;
		}

		return ['table' => $table, 'report' => $report];
	}//end import()

	/**
	 * Parse the document and return its `definitions` root.
	 *
	 * @param string           $xml    The XML.
	 * @param DmnMappingReport $report Takes the refusal.
	 *
	 * @return DOMElement|null The root, null when refused.
	 */
	private function definitions(string $xml, DmnMappingReport $report): ?DOMElement {
		if (preg_match('/<!DOCTYPE/i', $xml) === 1) {
			$report->refuse(element: 'DOCTYPE', reason: 'A DMN file with a document type declaration is not read: no DTDs, no external entities.');
			return null;
		}

		$doc      = new DOMDocument();
		$doc->preserveWhiteSpace = false;
		$previous = libxml_use_internal_errors(true);
		$loaded   = trim($xml) !== '' && $doc->loadXML($xml, LIBXML_NONET) === true;
		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		$root = $doc->documentElement;
		if ($loaded === false || $root === null) {
			$report->refuse(element: 'document', reason: 'The file is not well-formed XML.');
			return null;
		}

		if ($root->localName !== 'definitions' || $root->namespaceURI !== DmnExport::NS_DMN) {
			$report->refuse(
				element: (string)$root->localName,
				reason: sprintf('Not a DMN 1.3 document: the root must be definitions in %s, this is %s in %s.', DmnExport::NS_DMN, (string)$root->localName, (string)($root->namespaceURI ?? 'no namespace'))
			);
			return null;
		}

		return $root;
	}//end definitions()

	/**
	 * The one decision to import; every other top-level element is refused or noted.
	 *
	 * @param DOMElement       $root   The definitions.
	 * @param string|null      $wanted The decision asked for.
	 * @param DmnMappingReport $report Takes refusals and notes.
	 *
	 * @return DOMElement|null The decision, null when refused.
	 */
	private function chooseDecision(DOMElement $root, ?string $wanted, DmnMappingReport $report): ?DOMElement {
		$decisions = [];
		foreach (self::children(parent: $root) as $child) {
			if ($child->namespaceURI === self::NS_DMNDI) {
				$report->note(element: 'DMNDI', note: 'The diagram layout is not imported.');
				continue;
			}

			if ($this->isDmn(element: $child, names: ['decision']) === true) {
				$decisions[] = $child;
				continue;
			}

			if ($this->isDmn(element: $child, names: ['description', 'extensionElements']) === false) {
				$report->refuse(element: self::named(element: $child), reason: 'Only a decision with a decision table is imported.');
			}
		}

		$wanted = trim((string)$wanted);
		if ($decisions === []) {
			$report->refuse(element: 'definitions', reason: 'The file holds no decision.');
			return null;
		}

		if ($wanted === '' && count($decisions) > 1) {
			$ids = array_map(static fn (DOMElement $one): string => $one->getAttribute('id'), $decisions);
			$report->refuse(element: 'definitions', reason: sprintf('The file holds %d decisions (%s); name the one to import.', count($decisions), implode(', ', $ids)));
			return null;
		}

		return $this->pick(decisions: $decisions, wanted: $wanted, report: $report);
	}//end chooseDecision()

	/**
	 * The decision with the wanted id or name, the others noted as not imported.
	 *
	 * @param array<int, DOMElement> $decisions The decisions in the file.
	 * @param string                 $wanted    The id or name asked for, empty for the only one.
	 * @param DmnMappingReport       $report    Takes refusals and notes.
	 *
	 * @return DOMElement|null The decision, null when none matches.
	 */
	private function pick(array $decisions, string $wanted, DmnMappingReport $report): ?DOMElement {
		$chosen = null;
		foreach ($decisions as $candidate) {
			$matches = $wanted === '' || $candidate->getAttribute('id') === $wanted || $candidate->getAttribute('name') === $wanted;
			if ($chosen === null && $matches === true) {
				$chosen = $candidate;
				continue;
			}

			$report->note(element: self::named(element: $candidate), note: 'Not imported: another decision was chosen.');
		}

		if ($chosen === null) {
			$report->refuse(element: 'definitions', reason: sprintf('No decision has the id or name "%s".', $wanted));
		}

		return $chosen;
	}//end pick()

	/**
	 * The stored table for one decision.
	 *
	 * @param DOMElement       $decision The decision.
	 * @param DmnMappingReport $report   Takes refusals and notes.
	 *
	 * @return array<string, mixed>|null The table, null when the decision holds no decision table.
	 */
	private function mapDecision(DOMElement $decision, DmnMappingReport $report): ?array {
		$decisionTable = null;
		$copy          = null;
		$description   = '';
		foreach (self::children(parent: $decision) as $child) {
			if ($this->isDmn(element: $child, names: ['decisionTable']) === true && $decisionTable === null) {
				$decisionTable = $child;
			} else if ($this->isDmn(element: $child, names: ['extensionElements']) === true) {
				$copy = $this->roundTripCopy(extension: $child);
			} else if ($this->isDmn(element: $child, names: ['description']) === true) {
				$description = trim((string)$child->textContent);
			} else if ($this->isDmn(element: $child, names: ['question', 'allowedAnswers', 'variable']) === false) {
				$report->refuse(element: self::named(element: $child), reason: 'Only the decision table of a decision is imported.');
			}
		}

		if ($decisionTable === null) {
			$report->refuse(element: self::named(element: $decision), reason: 'The decision holds no decision table.');
			return null;
		}

		// The elements are read into a report of their own: a copy that still
		// matches the table wins, and then what only the copy can carry (an
		// output that is a list) is no refusal.
		$elements = new DmnMappingReport();
		$table    = $this->mapTable(decision: $decision, decisionTable: $decisionTable, report: $elements);
		if ($description !== '') {
			$table['description'] = $description;
		}

		if ($copy !== null && $this->canonical(decision: $decision) === $this->canonicalOfCopy(copy: $copy)) {
			return $copy;
		}

		if ($copy !== null) {
			$elements->note(
				element: 'extensionElements',
				note: 'The decision was changed after it was exported here; it is read from the DMN elements and the OpenRegister copy is set aside.'
			);
		}

		$report->absorb(other: $elements);

		return $table;
	}//end mapDecision()

	/**
	 * The round-trip copy in `extensionElements`, when there is one and it decodes.
	 *
	 * @param DOMElement $extension The extension elements.
	 *
	 * @return array<string, mixed>|null The copy.
	 */
	private function roundTripCopy(DOMElement $extension): ?array {
		foreach (self::children(parent: $extension) as $child) {
			if ($child->namespaceURI !== DmnExport::NS_EXTENSION || $child->localName !== 'table') {
				continue;
			}

			try {
				$copy = json_decode((string)$child->textContent, true, 64, JSON_THROW_ON_ERROR);
			} catch (JsonException) {
				return null;
			}

			if (is_array($copy) === true) {
				return $copy;
			}
		}

		return null;
	}//end roundTripCopy()

	/**
	 * The decision as compared with a re-export of the copy: its id, name and decision table, layout-free.
	 *
	 * @param DOMElement $decision The decision.
	 *
	 * @return string The canonical form.
	 */
	private function canonical(DOMElement $decision): string {
		return self::canonicalDecision(decision: $decision);
	}//end canonical()

	/**
	 * The same canonical form for the copy, by exporting it.
	 *
	 * @param array<string, mixed> $copy The round-trip copy.
	 *
	 * @return string|null The canonical form, null when the copy cannot be exported.
	 */
	private function canonicalOfCopy(array $copy): ?string {
		try {
			$xml = $this->export->export(table: $copy);
		} catch (Throwable) {
			return null;
		}

		$doc = new DOMDocument();
		$doc->preserveWhiteSpace = false;
		$doc->loadXML($xml, LIBXML_NONET);
		foreach (self::children(parent: $doc->documentElement) as $child) {
			if ($child->localName === 'decision') {
				return self::canonicalDecision(decision: $child);
			}
		}

		return null;
	}//end canonicalOfCopy()

	/**
	 * Id, name, description and the C14N of the decision table.
	 *
	 * @param DOMElement|null $decision The decision.
	 *
	 * @return string The canonical form.
	 */
	private static function canonicalDecision(?DOMElement $decision): string {
		if ($decision === null) {
			return '';
		}

		$parts = [$decision->getAttribute('id'), $decision->getAttribute('name')];
		foreach (self::children(parent: $decision) as $child) {
			if ($child->localName === 'description' || $child->localName === 'decisionTable') {
				$parts[] = (string)$child->C14N(exclusive: true);
			}
		}

		return implode("\n", $parts);
	}//end canonicalDecision()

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
		$key       = trim($decision->getAttribute('id'));
		$hitPolicy = strtoupper(trim($decisionTable->getAttribute('hitPolicy')));
		if ($hitPolicy === '') {
			$hitPolicy = 'UNIQUE';
		}

		if (in_array($hitPolicy, self::HIT_POLICIES, true) === false) {
			$report->refuse(element: 'decisionTable@hitPolicy', reason: sprintf('The hit policy %s is not one the evaluator runs (%s).', $hitPolicy, implode(', ', self::HIT_POLICIES)));
		}

		if ($decisionTable->hasAttribute('aggregation') === true) {
			$report->refuse(element: 'decisionTable@aggregation', reason: sprintf('COLLECT with aggregation %s is not in the evaluator.', $decisionTable->getAttribute('aggregation')));
		}

		$table = [
			'key'       => $key,
			'name'      => (trim($decision->getAttribute('name')) !== '' ? trim($decision->getAttribute('name')) : $key),
			'hitPolicy' => $hitPolicy,
			'inputs'    => [],
			'outputs'   => [],
			'rules'     => [],
		];

		$columns = new DmnImportColumns(report: $report, types: self::TYPES);
		foreach (self::children(parent: $decisionTable) as $child) {
			match (true) {
				$this->isDmn(element: $child, names: ['input']) => $table['inputs'][] = $columns->input(input: $child),
				$this->isDmn(element: $child, names: ['output']) => $table['outputs'][] = $columns->output(output: $child),
				$this->isDmn(element: $child, names: ['rule']) => $table['rules'][] = $columns->rule(rule: $child, key: $key, outputs: $table['outputs']),
				$this->isDmn(element: $child, names: ['description', 'extensionElements']) => null,
				default => $report->refuse(element: self::named(element: $child), reason: 'Not part of the decision table the evaluator runs.'),
			};
		}

		return $table;
	}//end mapTable()

	/**
	 * Whether an element is one of the named DMN elements.
	 *
	 * @param DOMElement         $element The element.
	 * @param array<int, string> $names   Local names.
	 *
	 * @return bool True when it is.
	 */
	private function isDmn(DOMElement $element, array $names): bool {
		return $element->namespaceURI === DmnExport::NS_DMN && in_array($element->localName, $names, true) === true;
	}//end isDmn()

	/**
	 * An element's name with its id, for a report.
	 *
	 * @param DOMElement $element The element.
	 *
	 * @return string The name, `name#id` when it has an id.
	 */
	public static function named(DOMElement $element): string {
		$id = $element->getAttribute('id');
		if ($id === '') {
			return (string)$element->localName;
		}

		return $element->localName . '#' . $id;
	}//end named()

	/**
	 * The element children of an element.
	 *
	 * @param DOMElement|null $parent The parent.
	 *
	 * @return array<int, DOMElement> The children.
	 */
	public static function children(?DOMElement $parent): array {
		$children = [];
		if ($parent === null) {
			return $children;
		}

		foreach ($parent->childNodes as $node) {
			if ($node instanceof DOMElement) {
				$children[] = $node;
			}
		}

		return $children;
	}//end children()
}//end class
