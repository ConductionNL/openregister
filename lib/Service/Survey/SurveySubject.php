<?php

/**
 * SurveySubject: the survey, its register and the object it asks about.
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

/**
 * Which survey an invitation is for and which object it asks about: the part of
 * a {@see SurveyInvitationRequest} that is not about the respondent or the link.
 *
 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-002-an-invitation-is-answerable-without-an-account
 */
final readonly class SurveySubject {
	/**
	 * Constructor.
	 *
	 * @param string $register      The survey register, by id, uuid or slug.
	 * @param string $survey        The survey's uuid.
	 * @param string $subjectObject The uuid of the object the survey asks about.
	 */
	public function __construct(
		public string $register,
		public string $survey,
		public string $subjectObject,
	) {
	}//end __construct()
}//end class
