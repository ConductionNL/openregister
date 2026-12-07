<?php

/**
 * OpenRegister DmnElements
 *
 * Small DOM reads shared by the DMN import classes.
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
 * Element children, names for a report, and the DMN namespace check.
 *
 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
 */
final class DmnElements {

	/**
	 * The element children of an element.
	 *
	 * @param DOMElement|null $parent The parent.
	 *
	 * @return array<int, DOMElement> The children.
	 *
	 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function children(?DOMElement $parent): array {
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

	/**
	 * An element's name with its id, for a report.
	 *
	 * @param DOMElement $element The element.
	 *
	 * @return string The name, `name#id` when it has an id.
	 *
	 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function named(DOMElement $element): string {
		$id = $element->getAttribute('id');
		if ($id === '') {
			return (string)$element->localName;
		}

		return $element->localName . '#' . $id;
	}//end named()

	/**
	 * Whether an element is one of the named DMN 1.3 elements.
	 *
	 * @param DOMElement         $element The element.
	 * @param array<int, string> $names   Local names.
	 *
	 * @return bool True when it is.
	 *
	 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function isDmn(DOMElement $element, array $names): bool {
		return $element->namespaceURI === DmnExport::NS_DMN && in_array($element->localName, $names, true) === true;
	}//end isDmn()

	/**
	 * The trimmed text of an element's `text` child.
	 *
	 * @param DOMElement $element The element.
	 *
	 * @return string The text, empty when it has none.
	 *
	 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function text(DOMElement $element): string {
		foreach ($this->children(parent: $element) as $child) {
			if ($child->localName === 'text') {
				return trim((string)$child->textContent);
			}
		}

		return '';
	}//end text()
}//end class
