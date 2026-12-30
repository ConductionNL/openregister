<?php

/**
 * The page layout of an ODT package: orientation and house style.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Export\Odt;

/**
 * How the pages of an ODT are laid out: landscape or portrait A4, and the
 * organisation's house style or none.
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
 */
final class OdtLayout {

	/**
	 * Constructor.
	 *
	 * @param bool               $landscape  Landscape A4 when true, portrait A4 otherwise.
	 * @param OdtHouseStyle|null $houseStyle The organisation's house style, or null for the plain layout.
	 */
	public function __construct(
		public readonly bool $landscape,
		public readonly ?OdtHouseStyle $houseStyle = null,
	) {
	}//end __construct()
}//end class
