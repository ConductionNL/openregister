<?php

/**
 * OpenRegister DmnRoundTripCopy
 *
 * The OpenRegister copy an export writes, and whether a decision still matches it.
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
use Throwable;

/**
 * Reads the round-trip copy and compares it with the decision in the file.
 *
 * The decision matches its copy when the copy, exported again, gives the same
 * decision id, name, description and decision table (exclusive C14N, layout
 * whitespace ignored). A table edited in another modeler no longer does.
 *
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
 */
final class DmnRoundTripCopy {

	/**
	 * Constructor.
	 *
	 * @param DmnExport   $export Exports the copy again.
	 * @param DmnElements $dom    DOM reads.
	 */
	public function __construct(
		private readonly DmnExport $export,
		private readonly DmnElements $dom,
	) {
	}//end __construct()

	/**
	 * The copy in `extensionElements`, when there is one and it decodes.
	 *
	 * @param DOMElement $extension The extension elements.
	 *
	 * @return array<string, mixed>|null The copy.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function read(DOMElement $extension): ?array {
		foreach ($this->tableCopies(extension: $extension) as $child) {
			[$decoded, $copy] = self::decoded(child: $child);
			if ($decoded === false) {
				return null;
			}

			if (is_array($copy) === true) {
				return $copy;
			}
		}

		return null;
	}//end read()

	/**
	 * The elements inside `extensionElements` that are OpenRegister's own copy of the table, in document order.
	 *
	 * @param DOMElement $extension The extension elements.
	 *
	 * @return list<DOMElement> The copy elements.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	private function tableCopies(DOMElement $extension): array {
		return array_values(
			array_filter(
				$this->dom->children(parent: $extension),
				static fn (DOMElement $child): bool => self::isTableCopy(child: $child)
			)
		);
	}//end tableCopies()

	/**
	 * Whether an extension element is OpenRegister's own copy of the table.
	 *
	 * @param DOMElement $child An element inside `extensionElements`.
	 *
	 * @return bool True for a `table` element in the OpenRegister extension namespace.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	private static function isTableCopy(DOMElement $child): bool {
		return $child->namespaceURI === DmnExport::NS_EXTENSION && $child->localName === 'table';
	}//end isTableCopy()

	/**
	 * The JSON inside a copy element, and whether it decoded at all.
	 *
	 * @param DOMElement $child The copy element.
	 *
	 * @return array{0: bool, 1: mixed} False and null when the text is not JSON, else true and the value.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	private static function decoded(DOMElement $child): array {
		try {
			return [true, json_decode((string)$child->textContent, true, 64, JSON_THROW_ON_ERROR)];
		} catch (JsonException) {
			return [false, null];
		}
	}//end decoded()

	/**
	 * Whether the decision in the file is still the one its copy exports to.
	 *
	 * @param DOMElement           $decision The decision, parsed without layout whitespace.
	 * @param array<string, mixed> $copy     The copy.
	 *
	 * @return bool True when it is.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function matches(DOMElement $decision, array $copy): bool {
		try {
			$xml = $this->export->export(table: $copy);
		} catch (Throwable) {
			return false;
		}

		$exported = $this->decisionIn(xml: $xml);
		return $exported !== null && $this->canonical(decision: $exported) === $this->canonical(decision: $decision);
	}//end matches()

	/**
	 * The decision in an exported DMN document, parsed without layout whitespace.
	 *
	 * @param string $xml The exported document.
	 *
	 * @return DOMElement|null The decision, or null when the document holds none.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	private function decisionIn(string $xml): ?DOMElement {
		$doc = new DOMDocument();
		$doc->preserveWhiteSpace = false;
		$doc->loadXML($xml, LIBXML_NONET);
		foreach ($this->dom->children(parent: $doc->documentElement) as $child) {
			if ($child->localName === 'decision') {
				return $child;
			}
		}

		return null;
	}//end decisionIn()

	/**
	 * Id, name, description and the exclusive C14N of the decision table.
	 *
	 * @param DOMElement $decision The decision.
	 *
	 * @return string The canonical form.
	 */
	private function canonical(DOMElement $decision): string {
		$parts = [$decision->getAttribute('id'), $decision->getAttribute('name')];
		foreach ($this->dom->children(parent: $decision) as $child) {
			if ($child->localName === 'description' || $child->localName === 'decisionTable') {
				$parts[] = (string)$child->C14N(exclusive: true);
			}
		}

		return implode("\n", $parts);
	}//end canonical()
}//end class
