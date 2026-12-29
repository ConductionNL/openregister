<?php

/**
 * A sibling schema of the survey register, named from an object that lives in it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Survey
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/survey-object/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Survey;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The register of an object and the slug of a sibling schema in it.
 *
 * @spec openspec/specs/survey-object/spec.md
 */
final class SurveySibling {

	/**
	 * Name a sibling schema.
	 *
	 * @param ObjectEntity $within An object in the register.
	 * @param string       $slug   The sibling schema's slug.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly ObjectEntity $within,
		public readonly string $slug,
	) {
	}//end __construct()
}//end class
