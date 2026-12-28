<?php

/**
 * OpenRegister MDTO Sequence Placement
 *
 * Finds where an element goes in the informatieobject sequence of MDTO-XML 1.0.1.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Edepot
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/edepot-transfer/spec.md#requirement-an-app-may-add-xsd-valid-elements-to-a-records-mdto-document
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Edepot;

use DOMElement;
use DOMNode;
use OCA\OpenRegister\Support\NameList;

/**
 * Knows the order the XSD gives the informatieobject's children, and which ones it already has.
 *
 * @spec openspec/specs/edepot-transfer/spec.md#requirement-an-app-may-add-xsd-valid-elements-to-a-records-mdto-document
 */
class MdtoSequencePlacement {

	/**
	 * The informatieobject sequence of MDTO-XML 1.0.1 (objectType, then its extension).
	 *
	 * The names are in mdto-sequence.json, beside this class, read through NameList.
	 */
	private const SEQUENCE_FILE = __DIR__ . '/mdto-sequence.json';

	/**
	 * The first child that the XSD puts after an element of this name, or null to append.
	 *
	 * @param DOMElement $root The informatieobject element.
	 * @param string     $name The element being placed.
	 *
	 * @return DOMNode|null The node to insert before.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-an-app-may-add-xsd-valid-elements-to-a-records-mdto-document
	 */
	public function successor(DOMElement $root, string $name): ?DOMNode {
		$position = array_search($name, NameList::read(file: self::SEQUENCE_FILE), true);
		foreach ($root->childNodes as $child) {
			$childPosition = $this->sequencePosition(node: $child);
			if ($childPosition !== false && $childPosition > $position) {
				return $child;
			}
		}

		return null;
	}//end successor()

	/**
	 * Whether the informatieobject already holds an element of this name.
	 *
	 * @param DOMElement $root The informatieobject element.
	 * @param string     $name The element name.
	 *
	 * @return bool True when present.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-an-app-may-add-xsd-valid-elements-to-a-records-mdto-document
	 */
	public function hasChild(DOMElement $root, string $name): bool {
		foreach ($root->childNodes as $child) {
			if ($child instanceof DOMElement && $child->localName === $name) {
				return true;
			}
		}

		return false;
	}//end hasChild()

	/**
	 * Where a child node stands in the informatieobject sequence.
	 *
	 * @param DOMNode $node The child node.
	 *
	 * @return int|false The position, or false for a non-element or an element outside the sequence.
	 */
	private function sequencePosition(DOMNode $node): int|false {
		if (($node instanceof DOMElement) === false) {
			return false;
		}

		return array_search($node->localName, NameList::read(file: self::SEQUENCE_FILE), true);
	}//end sequencePosition()
}//end class
