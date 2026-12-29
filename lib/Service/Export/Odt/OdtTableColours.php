<?php

/**
 * OdtTableColours — the table header colours of a document house style.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export\Odt
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Export\Odt;

/**
 * The table header background and text colour {@see OdtHouseStyle} carries.
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
 */
final class OdtTableColours {

	/**
	 * Constructor.
	 *
	 * @param string|null $headBackground The table header background as `#rrggbb`, or null for the default.
	 * @param string|null $headText       The table header text colour as `#rrggbb`, or null for the default.
	 */
	public function __construct(
		public readonly string|null $headBackground = null,
		public readonly string|null $headText = null,
	) {
	}//end __construct()
}//end class
