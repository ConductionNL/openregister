<?php

/**
 * The fatigue rule of survey invitations and the app config that holds its limit.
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
 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-002-an-invitation-is-answerable-without-an-account
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Survey;

use OCP\IAppConfig;

/**
 * The fatigue rule and where its period and maximum are configured, bundled for SurveyInvitations.
 *
 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-002-an-invitation-is-answerable-without-an-account
 */
final class SurveyFatigueConfig {

	/**
	 * Constructor.
	 *
	 * @param SurveyRules $rules     The fatigue rule.
	 * @param IAppConfig  $appConfig Holds the fatigue limit.
	 */
	public function __construct(
		public readonly SurveyRules $rules,
		public readonly IAppConfig $appConfig,
	) {
	}//end __construct()
}//end class
