<?php

/**
 * OpenRegister Example Set Date
 *
 * A filled date of an example set row, with the day it may not lie before.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

/**
 * A date field's filled value and, for an end, the install day it may not lie before.
 *
 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
 */
final class ExampleSetDate {

	/**
	 * Constructor.
	 *
	 * @param mixed $value     The filled value.
	 * @param mixed $notBefore The install day for an end, which may not lie before it; null for a start.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
	 */
	public function __construct(
		public readonly mixed $value,
		public readonly mixed $notBefore=null,
	) {
	}//end __construct()

}//end class
