<?php

/**
 * OpenRegister RecordPdfFields
 *
 * How the PDF of one record reads its fields: whether the user may read a field, and its value.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Export;

use Closure;

/**
 * The two field reads RecordPdfRows needs, held together: the read check and the value.
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
 */
final class RecordPdfFields {

	/**
	 * Whether the user may read a field.
	 *
	 * @var Closure(string): bool
	 */
	private readonly Closure $readable;

	/**
	 * A field's value as text.
	 *
	 * @var Closure(string): (string|null)
	 */
	private readonly Closure $value;

	/**
	 * Holds the two reads.
	 *
	 * @param callable(string): bool          $readable Whether the user may read a field.
	 * @param callable(string): (string|null) $value    A field's value as text.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
	 */
	public function __construct(callable $readable, callable $value) {
		$this->readable = $readable(...);
		$this->value    = $value(...);
	}//end __construct()

	/**
	 * Whether the user may read the field.
	 *
	 * @param string $name The property key.
	 *
	 * @return bool True only when the read check answers exactly true.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
	 */
	public function readable(string $name): bool {
		return ($this->readable)($name) === true;
	}//end readable()

	/**
	 * The field's value as text.
	 *
	 * @param string $name The property key.
	 *
	 * @return string|null The value, or null when the record has none.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
	 */
	public function value(string $name): ?string {
		return ($this->value)($name);
	}//end value()
}//end class
