<?php

/**
 * OpenRegister DmnDecisionChoice
 *
 * Which decision of a DMN file is imported.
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

use DOMElement;

/**
 * Picks the one decision to import; every other top-level element is refused or noted.
 *
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
 */
final class DmnDecisionChoice {

	/**
	 * The DMN diagram interchange namespace, skipped with a note.
	 *
	 * @var string
	 */
	public const NS_DMNDI = 'https://www.omg.org/spec/DMN/20191111/DMNDI/';

	/**
	 * Constructor.
	 *
	 * @param DmnElements $dom DOM reads.
	 */
	public function __construct(
		private readonly DmnElements $dom,
	) {
	}//end __construct()

	/**
	 * The decision to import.
	 *
	 * @param DOMElement       $root   The definitions.
	 * @param string|null      $wanted The id or name asked for; required when there is more than one decision.
	 * @param DmnMappingReport $report Takes refusals and notes.
	 *
	 * @return DOMElement|null The decision, null when refused.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function choose(DOMElement $root, ?string $wanted, DmnMappingReport $report): ?DOMElement {
		$decisions = $this->decisionsOf(root: $root, report: $report);
		$wanted    = trim((string)$wanted);
		if ($decisions === []) {
			$report->refuse(element: 'definitions', reason: 'The file holds no decision.');
			return null;
		}

		$ambiguity = self::ambiguity(decisions: $decisions, wanted: $wanted);
		if ($ambiguity !== null) {
			$report->refuse(element: 'definitions', reason: $ambiguity);
			return null;
		}

		return $this->pick(decisions: $decisions, wanted: $wanted, report: $report);
	}//end choose()

	/**
	 * The decisions among the definitions' children; the diagram layout is noted, anything
	 * else but a description or extension elements is refused.
	 *
	 * @param DOMElement       $root   The definitions.
	 * @param DmnMappingReport $report Takes refusals and notes.
	 *
	 * @return list<DOMElement> The decisions in file order.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	private function decisionsOf(DOMElement $root, DmnMappingReport $report): array {
		$decisions = [];
		foreach ($this->dom->children(parent: $root) as $child) {
			if ($this->dom->isDmn(element: $child, names: ['decision']) === true) {
				$decisions[] = $child;
				continue;
			}

			$this->reportSkipped(child: $child, report: $report);
		}

		return $decisions;
	}//end decisionsOf()

	/**
	 * Report a child of the definitions that is not a decision: a note for the
	 * diagram layout, a refusal for anything but a description or extension elements.
	 *
	 * @param DOMElement       $child  The child that is not imported.
	 * @param DmnMappingReport $report The mapping report.
	 *
	 * @return void
	 */
	private function reportSkipped(DOMElement $child, DmnMappingReport $report): void {
		if ($child->namespaceURI === self::NS_DMNDI) {
			$report->note(element: 'DMNDI', note: 'The diagram layout is not imported.');
			return;
		}

		if ($this->dom->isDmn(element: $child, names: ['description', 'extensionElements']) === false) {
			$report->refuse(element: $this->dom->named(element: $child), reason: 'Only a decision with a decision table is imported.');
		}
	}//end reportSkipped()

	/**
	 * Why no decision can be chosen: none was named while the file holds several; else null.
	 *
	 * @param list<DOMElement> $decisions The decisions in the file.
	 * @param string           $wanted    The id or name asked for, empty when none was.
	 *
	 * @return string|null The refusal reason.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	private static function ambiguity(array $decisions, string $wanted): ?string {
		if ($wanted !== '' || count($decisions) <= 1) {
			return null;
		}

		$ids = array_map(static fn (DOMElement $one): string => $one->getAttribute('id'), $decisions);
		return sprintf('The file holds %d decisions (%s); name the one to import.', count($decisions), implode(', ', $ids));
	}//end ambiguity()

	/**
	 * The decision with the wanted id or name; the others are noted as not imported.
	 *
	 * @param array<int, DOMElement> $decisions The decisions in the file.
	 * @param string                 $wanted    The id or name asked for, empty for the only one.
	 * @param DmnMappingReport       $report    Takes refusals and notes.
	 *
	 * @return DOMElement|null The decision, null when none matches.
	 */
	private function pick(array $decisions, string $wanted, DmnMappingReport $report): ?DOMElement {
		$chosen = self::firstMatch(decisions: $decisions, wanted: $wanted);
		foreach ($decisions as $candidate) {
			if ($candidate !== $chosen) {
				$report->note(element: $this->dom->named(element: $candidate), note: 'Not imported: another decision was chosen.');
			}
		}

		if ($chosen === null) {
			$report->refuse(element: 'definitions', reason: sprintf('No decision has the id or name "%s".', $wanted));
		}

		return $chosen;
	}//end pick()

	/**
	 * The first decision with the wanted id or name; the first one when none is wanted.
	 *
	 * @param array<int, DOMElement> $decisions The decisions in the file.
	 * @param string                 $wanted    The id or name asked for, empty for the only one.
	 *
	 * @return DOMElement|null The decision, null when none matches.
	 */
	private static function firstMatch(array $decisions, string $wanted): ?DOMElement {
		foreach ($decisions as $candidate) {
			if (self::matches(candidate: $candidate, wanted: $wanted) === true) {
				return $candidate;
			}
		}

		return null;
	}//end firstMatch()

	/**
	 * Whether a decision answers to the wanted id or name; every decision does when none is wanted.
	 *
	 * @param DOMElement $candidate The decision.
	 * @param string     $wanted    The id or name asked for, empty for any.
	 *
	 * @return bool
	 */
	private static function matches(DOMElement $candidate, string $wanted): bool {
		return $wanted === '' || $candidate->getAttribute('id') === $wanted || $candidate->getAttribute('name') === $wanted;
	}//end matches()
}//end class
