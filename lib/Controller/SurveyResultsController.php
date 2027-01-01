<?php

/**
 * OpenRegister SurveyResultsController
 *
 * A survey's results and its export, for the readers the survey names.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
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

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\SurveyReadGate;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Survey\SurveyAnswerCsv;
use OCA\OpenRegister\Service\Survey\SurveyResults;
use OCA\OpenRegister\Service\Survey\SurveyResultsWithheldException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * GET a survey's results (count always, answers once they may be shown) and its CSV export.
 *
 * @spec openspec/specs/survey-object/spec.md
 */
class SurveyResultsController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest       $request The request.
	 * @param SurveyResults  $results The survey's records and rules.
	 * @param SurveyReadGate $gate    Whether the caller may read a survey's answers.
	 */
	public function __construct(
		IRequest $request,
		private readonly SurveyResults $results,
		private readonly SurveyReadGate $gate,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The survey's results: the response count, and the answer sets unless they are withheld.
	 *
	 * @param string $register The register holding the survey.
	 * @param string $survey   The survey uuid.
	 *
	 * @return JSONResponse The results, or 401/403/404.
	 *
	 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-005-who-may-read-the-answers-and-whether-they-are-named
	 */
	#[NoAdminRequired]
	public function results(string $register, string $survey): JSONResponse {
		$readable = $this->gate->readableSurvey(register: $register, surveyUuid: $survey);
		if ($readable instanceof JSONResponse) {
			return $readable;
		}

		return new JSONResponse(data: $this->results->results(register: $register, survey: $readable));
	}//end results()

	/**
	 * The survey's answers as CSV: one row per answer set, one column per question.
	 *
	 * @param string $register The register holding the survey.
	 * @param string $survey   The survey uuid.
	 *
	 * @return DataDownloadResponse|JSONResponse The file, or a refusal naming the count and the reason.
	 *
	 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-006-answers-export-as-rows
	 */
	#[NoAdminRequired]
	public function export(string $register, string $survey): DataDownloadResponse|JSONResponse {
		$readable = $this->gate->readableSurvey(register: $register, surveyUuid: $survey);
		if ($readable instanceof JSONResponse) {
			return $readable;
		}

		try {
			$table = $this->results->exportTable(register: $register, survey: $readable);
		} catch (SurveyResultsWithheldException $withheld) {
			return self::withheldRefusal(withheld: $withheld);
		}

		return new DataDownloadResponse(data: (new SurveyAnswerCsv())->of(table: $table), filename: 'survey-' . $survey . '.csv', contentType: 'text/csv');
	}//end export()

	/**
	 * The 403 of results withheld because too few answers are in, naming the count.
	 *
	 * @param SurveyResultsWithheldException $withheld Why the results are withheld.
	 *
	 * @return JSONResponse
	 */
	private static function withheldRefusal(SurveyResultsWithheldException $withheld): JSONResponse {
		return new JSONResponse(
			data: ['error' => $withheld->getMessage(), 'withheld' => true, 'count' => $withheld->count],
			statusCode: Http::STATUS_FORBIDDEN
		);
	}//end withheldRefusal()
}//end class
