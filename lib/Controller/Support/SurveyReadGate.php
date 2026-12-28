<?php

/**
 * OpenRegister SurveyReadGate
 *
 * Decides whether the caller may read a survey's answers, and answers the refusal when not.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/survey-object/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Survey\SurveyResults;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * The survey when the signed-in caller is among its readers, else the 401, 404 or 403 to answer.
 *
 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-005-who-may-read-the-answers-and-whether-they-are-named
 */
class SurveyReadGate {

	/**
	 * Constructor.
	 *
	 * @param SurveyResults $results      The survey's records and rules.
	 * @param IUserSession  $userSession  The caller.
	 * @param IGroupManager $groupManager The caller's groups and the admin check.
	 */
	public function __construct(
		private readonly SurveyResults $results,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
	) {
	}//end __construct()

	/**
	 * The survey when the caller may read its answers, else the refusal.
	 *
	 * @param string $register   The register holding the survey.
	 * @param string $surveyUuid The survey uuid.
	 *
	 * @return array<string, mixed>|JSONResponse The survey, or 401/403/404.
	 *
	 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-005-who-may-read-the-answers-and-whether-they-are-named
	 */
	public function readableSurvey(string $register, string $surveyUuid): array|JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => 'Authentication required'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		$survey = $this->surveyOrNull(register: $register, surveyUuid: $surveyUuid);
		if ($survey === null) {
			return new JSONResponse(data: ['error' => 'Survey not found'], statusCode: Http::STATUS_NOT_FOUND);
		}

		$groupIds = $this->groupManager->getUserGroupIds($user);
		if ($this->results->mayRead(survey: $survey, groupIds: $groupIds, isAdmin: $this->groupManager->isAdmin($user->getUID())) === false) {
			return new JSONResponse(data: ['error' => 'You are not among the readers of this survey'], statusCode: Http::STATUS_FORBIDDEN);
		}

		return $survey;
	}//end readableSurvey()

	/**
	 * The survey with this uuid in the register, or null when there is none.
	 *
	 * @param string $register   The register holding the survey.
	 * @param string $surveyUuid The survey uuid.
	 *
	 * @return array<string, mixed>|null
	 */
	private function surveyOrNull(string $register, string $surveyUuid): ?array {
		try {
			return $this->results->survey(register: $register, surveyUuid: $surveyUuid);
		} catch (DoesNotExistException) {
			return null;
		}
	}//end surveyOrNull()
}//end class
