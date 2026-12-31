<?php

/**
 * OpenRegister PdfInfoField.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\File\Pdf
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-a-value-inside-a-metadata-field-is-masked-and-unmaskable-fields-are-named-req-rrs-004
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File\Pdf;

use ddn\sapp\pdfvalue\PDFValue;

/**
 * One entry of a PDF's /Info dictionary, read and changed in place.
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-a-value-inside-a-metadata-field-is-masked-and-unmaskable-fields-are-named-req-rrs-004
 */
final class PdfInfoField {
	/**
	 * Constructor.
	 *
	 * @param PDFValue $info The /Info dictionary the entry lives in.
	 * @param string   $name The /Info key.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-a-value-inside-a-metadata-field-is-masked-and-unmaskable-fields-are-named-req-rrs-004
	 */
	public function __construct(
		public readonly PDFValue $info,
		public readonly string $name,
	) {
	}//end __construct()

	/**
	 * The entry's current value.
	 *
	 * @return mixed
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-a-value-inside-a-metadata-field-is-masked-and-unmaskable-fields-are-named-req-rrs-004
	 */
	public function value(): mixed {
		return $this->info[$this->name];
	}//end value()

	/**
	 * Replace the entry's value in the dictionary.
	 *
	 * @param PDFValue $value The new value.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-a-value-inside-a-metadata-field-is-masked-and-unmaskable-fields-are-named-req-rrs-004
	 */
	public function replace(PDFValue $value): void {
		$this->info[$this->name] = $value;
	}//end replace()

	/**
	 * Remove the entry from the dictionary.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-a-value-inside-a-metadata-field-is-masked-and-unmaskable-fields-are-named-req-rrs-004
	 *
	 * @psalm-suppress InaccessibleProperty unset() goes through the PDFValue object's ArrayAccess; the readonly reference does not change.
	 */
	public function remove(): void {
		$this->info->offsetUnset($this->name);
	}//end remove()
}//end class
