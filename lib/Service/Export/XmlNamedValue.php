<?php

/**
 * XmlNamedValue: a property name with its value, as the XML writer writes it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-system-must-support-structured-export-to-csv-excel-xlsx-json-xml-and-ods-formats
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Export;

/**
 * One property of a record: the name its element is written under and its value.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-system-must-support-structured-export-to-csv-excel-xlsx-json-xml-and-ods-formats
 */
final class XmlNamedValue {

	/**
	 * Hold a property name and its value.
	 *
	 * @param string $name  The property name.
	 * @param mixed  $value The value.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-system-must-support-structured-export-to-csv-excel-xlsx-json-xml-and-ods-formats
	 */
	public function __construct(
		public readonly string $name,
		public readonly mixed $value,
	) {
	}//end __construct()

	/**
	 * The same name with another value, for each entry of a list.
	 *
	 * @param mixed $value The value.
	 *
	 * @return self The name with that value.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-system-must-support-structured-export-to-csv-excel-xlsx-json-xml-and-ods-formats
	 */
	public function withValue(mixed $value): self {
		return new self(name: $this->name, value: $value);
	}//end withValue()
}//end class
