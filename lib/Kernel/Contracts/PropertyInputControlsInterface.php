<?php

/**
 * PropertyInputControlsInterface: the input controls a property may ask for.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * The input controls of a property's search profile (a role of PropertySearchProfileInterface).
 */
interface PropertyInputControlsInterface {

	/**
	 * Every input control a property may ask a list surface to render.
	 *
	 * @var string[]
	 */
	public const INPUT_CONTROLS = ['text', 'select', 'multiselect', 'range', 'date-range', 'boolean'];
}//end interface
