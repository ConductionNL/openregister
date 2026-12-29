<?php

/**
 * One respondent's address in the register a survey lives in.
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
 * The respondent whose earlier invitations the fatigue limit counts, and where to count them.
 *
 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-004-an-invitation-is-fired-by-a-rule-with-a-delay-and-a-fatigue-limit
 */
final class SurveyRespondent {

	/**
	 * Constructor.
	 *
	 * @param ObjectEntity $within  An object in the survey register.
	 * @param string       $address The respondent's address.
	 */
	public function __construct(
		public readonly ObjectEntity $within,
		public readonly string $address
	) {
	}//end __construct()
}//end class
