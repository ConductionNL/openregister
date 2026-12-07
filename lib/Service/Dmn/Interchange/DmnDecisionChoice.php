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
 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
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
	 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function choose(DOMElement $root, ?string $wanted, DmnMappingReport $report): ?DOMElement {
		$decisions = [];
		foreach ($this->dom->children(parent: $root) as $child) {
			if ($child->namespaceURI === self::NS_DMNDI) {
				$report->note(element: 'DMNDI', note: 'The diagram layout is not imported.');
				continue;
			}

			if ($this->dom->isDmn(element: $child, names: ['decision']) === true) {
				$decisions[] = $child;
				continue;
			}

			if ($this->dom->isDmn(element: $child, names: ['description', 'extensionElements']) === false) {
				$report->refuse(element: $this->dom->named(element: $child), reason: 'Only a decision with a decision table is imported.');
			}
		}

		$wanted = trim((string)$wanted);
		if ($decisions === []) {
			$report->refuse(element: 'definitions', reason: 'The file holds no decision.');
			return null;
		}

		if ($wanted === '' && count($decisions) > 1) {
			$ids = array_map(static fn (DOMElement $one): string => $one->getAttribute('id'), $decisions);
			$report->refuse(
				element: 'definitions',
				reason: sprintf('The file holds %d decisions (%s); name the one to import.', count($decisions), implode(', ', $ids))
			);
			return null;
		}

		return $this->pick(decisions: $decisions, wanted: $wanted, report: $report);
	}//end choose()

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
		$chosen = null;
		foreach ($decisions as $candidate) {
			$matches = $wanted === '' || $candidate->getAttribute('id') === $wanted || $candidate->getAttribute('name') === $wanted;
			if ($chosen === null && $matches === true) {
				$chosen = $candidate;
				continue;
			}

			$report->note(element: $this->dom->named(element: $candidate), note: 'Not imported: another decision was chosen.');
		}

		if ($chosen === null) {
			$report->refuse(element: 'definitions', reason: sprintf('No decision has the id or name "%s".', $wanted));
		}

		return $chosen;
	}//end pick()
}//end class
