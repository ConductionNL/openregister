<?php

/**
 * A survey's results and export, for the readers the survey names.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Survey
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

namespace OCA\OpenRegister\Service\Survey;

/**
 * Reads a survey's answer sets and applies the survey's own rules to them.
 *
 * Who may read follows the survey's `readerRoles` (an administrator always
 * may); an anonymous survey below its minimum shows its count and the reason,
 * never its answers, and refuses its export; an anonymous survey's export has
 * no respondent column at all. The rules themselves live in SurveyRules and
 * SurveyExportShaper; this class only reads the records and applies them.
 *
 * @spec openspec/specs/survey-object/spec.md
 */
class SurveyResults {

	/**
	 * The disclosure and respondent rules. Stateless, so this class builds it itself.
	 *
	 * @var SurveyRules
	 */
	private readonly SurveyRules $rules;

	/**
	 * Answer sets as rows, one column per question. Stateless, so this class builds it itself.
	 *
	 * @var SurveyExportShaper
	 */
	private readonly SurveyExportShaper $shaper;

	/**
	 * Constructor.
	 *
	 * @param SurveyRecords      $records The survey, its questions and its answer sets.
	 */
	public function __construct(
		private readonly SurveyRecords $records,
	) {
		$this->shaper = new SurveyExportShaper();
		$this->rules = new SurveyRules();
	}//end __construct()

	/**
	 * The survey, or null when the register holds no such survey.
	 *
	 * @param string $register   The register id, uuid or slug.
	 * @param string $surveyUuid The survey.
	 *
	 * @return array<string, mixed>|null The survey, its uuid under `id`.
	 *
	 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-005-who-may-read-the-answers-and-whether-they-are-named
	 */
	public function survey(string $register, string $surveyUuid): ?array {
		return $this->records->survey(within: SurveyPlace::inRegister(register: $register), surveyUuid: $surveyUuid);
	}//end survey()

	/**
	 * Whether a caller may read this survey's answer sets.
	 *
	 * An administrator always may. Anyone else needs one of the survey's
	 * `readerRoles`; a survey that names none is readable by administrators
	 * only, because answers nobody was granted are answers nobody gets.
	 *
	 * @param array<string, mixed> $survey   The survey.
	 * @param array<int, string>   $groupIds The caller's groups.
	 * @param bool                 $isAdmin  Whether the caller is an administrator.
	 *
	 * @return bool True when the caller may read the answers.
	 *
	 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-005-who-may-read-the-answers-and-whether-they-are-named
	 */
	public function mayRead(array $survey, array $groupIds, bool $isAdmin): bool {
		if ($isAdmin === true) {
			return true;
		}

		$readerRoles = array_map('strval', array_filter((array)($survey['readerRoles'] ?? []), 'is_scalar'));

		return array_intersect($readerRoles, array_map('strval', $groupIds)) !== [];
	}//end mayRead()

	/**
	 * The survey's results: the count always, the answer sets only when they may be shown.
	 *
	 * @param string               $register The register id, uuid or slug.
	 * @param array<string, mixed> $survey   The survey, as survey() returned it.
	 *
	 * @return array{
	 *     survey: string, version: int, anonymity: string, withheld: bool, count: int, reason: string,
	 *     answerSets: array<int, array<string, mixed>>
	 * }
	 *
	 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-005-who-may-read-the-answers-and-whether-they-are-named
	 */
	public function results(string $register, array $survey): array {
		$answerSets = $this->answerSetsOf(register: $register, survey: $survey);
		$disclosure = $this->rules->disclosure(survey: $survey, responseCount: count($answerSets));

		$shown = [];
		if ($disclosure['withheld'] === false) {
			$shown = $answerSets;
		}

		return self::header(survey: $survey) + [
			'withheld' => $disclosure['withheld'],
			'count' => $disclosure['count'],
			'reason' => $disclosure['reason'],
			'answerSets' => $shown,
		];
	}//end results()

	/**
	 * The survey's identity in a result: its id, version and anonymity.
	 *
	 * @param array<string, mixed> $survey The survey, as survey() returned it.
	 *
	 * @return array{survey: string, version: int, anonymity: string} The header.
	 */
	private static function header(array $survey): array {
		return [
			'survey' => (string)($survey['id'] ?? ''),
			'version' => (int)($survey['version'] ?? 1),
			'anonymity' => (string)($survey['anonymity'] ?? SurveyRules::ATTRIBUTED),
		];
	}//end header()

	/**
	 * The survey's answers as an export table: one row per answer set, one column per question.
	 *
	 * @param string               $register The register id, uuid or slug.
	 * @param array<string, mixed> $survey   The survey, as survey() returned it.
	 *
	 * @return SurveyAnswerTable The table; an anonymous survey's has no respondent column.
	 *
	 * @throws SurveyResultsWithheldException When an anonymous survey is below its minimum.
	 *
	 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-006-answers-export-as-rows
	 */
	public function exportTable(string $register, array $survey): SurveyAnswerTable {
		$answerSets = $this->answerSetsOf(register: $register, survey: $survey);
		$disclosure = $this->rules->disclosure(survey: $survey, responseCount: count($answerSets));
		if ($disclosure['withheld'] === true) {
			throw new SurveyResultsWithheldException(count: $disclosure['count'], reason: $disclosure['reason']);
		}

		$questions = $this->questionsOf(register: $register, survey: $survey);

		return new SurveyAnswerTable(
			title: (string)($survey['title'] ?? ''),
			columns: array_values($this->shaper->headers(survey: $survey, questions: $questions)),
			rows: $this->shaper->rows(export: new SurveyExport(survey: $survey, questions: $questions, answerSets: $answerSets))
		);
	}//end exportTable()

	/**
	 * The survey's questions, read in its register.
	 *
	 * @param string               $register The register id, uuid or slug.
	 * @param array<string, mixed> $survey   The survey, as survey() returned it.
	 *
	 * @return array<int, array<string, mixed>> The questions.
	 */
	private function questionsOf(string $register, array $survey): array {
		return $this->records->questions(
			within: SurveyPlace::inRegister(register: $register),
			surveyUuid: (string)($survey['id'] ?? '')
		);
	}//end questionsOf()

	/**
	 * The survey's answer sets, with the respondent removed where the survey is anonymous.
	 *
	 * The write path already stores none on an anonymous survey; scrubbing again
	 * on the way out keeps a row written before that rule from leaking a name.
	 *
	 * @param string               $register The register id, uuid or slug.
	 * @param array<string, mixed> $survey   The survey.
	 *
	 * @return array<int, array<string, mixed>> The answer sets.
	 */
	private function answerSetsOf(string $register, array $survey): array {
		$answerSets = $this->records->answerSets(
			within: SurveyPlace::inRegister(register: $register),
			surveyUuid: (string)($survey['id'] ?? '')
		);

		return array_map(
			fn (array $answerSet): array => $this->rules->scrubRespondent(answerSet: $answerSet, survey: $survey),
			$answerSets
		);
	}//end answerSetsOf()
}//end class
