<?php

/**
 * FieldsInPart
 *
 * One XML part of an office package and the descriptive fields in it that a
 * run masks or scrubs, each named by its namespace and local name.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File\Sanitizer
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-a-value-inside-a-metadata-field-is-masked-and-unmaskable-fields-are-named-req-rrs-004
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File\Sanitizer;

use DOMDocument;
use DOMElement;
use DOMNodeList;

/**
 * A part and the descriptive fields to mask in it.
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-a-value-inside-a-metadata-field-is-masked-and-unmaskable-fields-are-named-req-rrs-004
 */
final readonly class FieldsInPart {
	/**
	 * Constructor.
	 *
	 * @param DOMDocument                       $dom    The part.
	 * @param array<int, array{string, string}> $fields Namespace and local name of each field.
	 */
	public function __construct(
		public DOMDocument $dom,
		public array $fields
	) {
	}//end __construct()

	/**
	 * The elements of every field, one list per field, in field order.
	 *
	 * @return list<DOMNodeList<DOMElement>>
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-a-value-inside-a-metadata-field-is-masked-and-unmaskable-fields-are-named-req-rrs-004
	 */
	public function nodeLists(): array {
		$lists = [];
		foreach ($this->fields as [$namespace, $local]) {
			$lists[] = $this->dom->getElementsByTagNameNS($namespace, $local);
		}

		return $lists;
	}//end nodeLists()
}//end class
