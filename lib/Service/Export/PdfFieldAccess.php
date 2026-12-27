<?php

/**
 * How a single-record PDF reads a field: whether the user may see it, and its value.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Export;

use Closure;

/**
 * The two field callbacks {@see RecordPdfRows::table()} reads a record through.
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
 */
final readonly class PdfFieldAccess {

	/**
	 * Bundle the callbacks.
	 *
	 * @param Closure(string): bool          $readable Whether the user may read a field, by name.
	 * @param Closure(string): (string|null) $value    A field's value as text, by name.
	 */
	public function __construct(
		public Closure $readable,
		public Closure $value,
	) {
	}//end __construct()
}//end class
