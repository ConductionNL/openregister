<?php

/**
 * The rows of the `apiConformance` report data source: one row per NL GOV rule.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Oas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Oas;

/**
 * Judges an API document and the last response probe, one result per rule of the ruleset, and turns that
 * into the flat rows a report template counts and lists.
 *
 * A rule reads `pass` only when a check ran and found nothing: a functional or module rule is `manual`,
 * and a response rule is `not-probed` until a probe has looked at a live response.
 *
 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
 */
final class ApiConformanceRows {
	/**
	 * One row per rule of a judged document.
	 *
	 * @param array<string, mixed> $report     The judged document, as `build` returns it.
	 * @param string|null          $registerId The register the document was judged for, or null for the combined document.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
	 */
	public static function fromReport(array $report, ?string $registerId=null): array {
		$shared = [
			'ruleset'    => (string)($report['ruleset'] ?? ''),
			'probedAt'   => (string)($report['probedAt'] ?? ''),
			'registerId' => $registerId,
		];

		return array_map(static fn (array $rule): array => array_merge(self::ruleRow(rule: $rule), $shared), array_values($report['rules'] ?? []));
	}//end fromReport()

	/**
	 * The columns of a row that come from the rule itself.
	 *
	 * @param array<string, mixed> $rule The rule, as `build` lists it.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
	 */
	private static function ruleRow(array $rule): array {
		return [
			'id'           => $rule['id'],
			'title'        => $rule['title'],
			'level'        => $rule['kind'],
			'result'       => $rule['result'],
			'findingCount' => count($rule['findings'] ?? []),
			'findings'     => self::findingsText(findings: ($rule['findings'] ?? [])),
			'deviation'    => (string)($rule['deviation'] ?? ''),
		];
	}//end ruleRow()

	/**
	 * The findings of a rule as lines of `path: message`, for a report column.
	 *
	 * @param list<array{path: string, message: string}> $findings The findings.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
	 */
	private static function findingsText(array $findings): string {
		return implode("\n", array_map(static fn (array $finding): string => $finding['path'].': '.$finding['message'], $findings));
	}//end findingsText()


	/**
	 * Every result a rule can have, in the order the counts list them.
	 *
	 * @var list<string>
	 */
	public const RESULTS = ['pass', 'fail', 'deviation', 'manual', 'not-probed'];

	/**
	 * Legacy report codes that speak for a rule.
	 *
	 * @var array<string, string>
	 */
	private const LEGACY_CODES = [
		OasValidationReport::CODE_INVALID_HTTP_METHOD => '/core/http-methods',
		OasValidationReport::CODE_INVALID_STATUS_CODE => '/core/http-response-code',
	];

	/**
	 * Set when the report is made.
	 *
	 * @param string $generatedAt When the report was made, ISO 8601.
	 */
	public function __construct(
		private readonly string $generatedAt
	) {
	}//end __construct()

	/**
	 * Build the report.
	 *
	 * @param OasValidationReport       $report The validation report of the generated document.
	 * @param array<string, mixed>|null $probe  The last response probe ({probedAt, rules}), or null when none ran.
	 *
	 * @return array{ruleset: string, generatedAt: string, probedAt: string|null, rules: list<array<string, mixed>>, counts: array<string, int>}
	 *
	 * @spec openspec/specs/oas-validation/spec.md
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public function build(OasValidationReport $report, ?array $probe): array {
		$rules = $this->ruleResults(report: $report, probe: $probe);

		return [
			'ruleset' => NlGovRuleCatalogue::RULESET_VERSION,
			'generatedAt' => $this->generatedAt,
			'probedAt' => self::probedAt(probe: $probe),
			'rules' => $rules,
			'counts' => self::countsOf(rules: $rules),
		];
	}//end build()

	/**
	 * Every catalogue rule's result, in catalogue order.
	 *
	 * @param OasValidationReport       $report The validation report of the generated document.
	 * @param array<string, mixed>|null $probe  The last response probe, or null when none ran.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function ruleResults(OasValidationReport $report, ?array $probe): array {
		$found  = $this->findingsByRule(report: $report);
		$probed = self::probedRules(probe: $probe);
		$rules  = [];
		foreach ((new NlGovRuleCatalogue())->all() as $rule) {
			$evidence = ['findings' => ($found[$rule['id']] ?? []), 'probed' => ($probed[$rule['id']] ?? null)];
			$rules[]  = $this->ruleResult(rule: $rule, evidence: $evidence);
		}

		return $rules;
	}//end ruleResults()

	/**
	 * The kept probe's verdicts by rule id, or none.
	 *
	 * @param array<string, mixed>|null $probe The kept probe.
	 *
	 * @return array<string, mixed>
	 */
	private static function probedRules(?array $probe): array {
		$rules = ($probe['rules'] ?? null);
		if (is_array($rules) === true) {
			return $rules;
		}

		return [];
	}//end probedRules()

	/**
	 * When the kept probe ran, or null without one.
	 *
	 * @param array<string, mixed>|null $probe The kept probe.
	 *
	 * @return string|null
	 */
	private static function probedAt(?array $probe): ?string {
		if (is_string($probe['probedAt'] ?? null) === true) {
			return $probe['probedAt'];
		}

		return null;
	}//end probedAt()

	/**
	 * How many rules have each result, every result named.
	 *
	 * @param list<array{result: string}> $rules The rule entries.
	 *
	 * @return array<string, int>
	 */
	private static function countsOf(array $rules): array {
		$counts = array_fill_keys(self::RESULTS, 0);
		foreach ($rules as $entry) {
			$counts[$entry['result']]++;
		}

		return $counts;
	}//end countsOf()

	/**
	 * One rule's result and findings.
	 *
	 * @param array{id: string, title: string, kind: string, deviation: string|null} $rule     The catalogue entry.
	 * @param array{findings: list<array<string, mixed>>, probed: mixed}             $evidence What the document checks and the probe
	 *                                                                                         (or null) found for it.
	 *
	 * @return array<string, mixed>
	 */
	private function ruleResult(array $rule, array $evidence): array {
		$findings = $evidence['findings'];
		$result   = $this->documentResult(rule: $rule, findings: $findings);
		if (is_array($evidence['probed']) === true) {
			$result   = $this->withProbe(documentResult: $result, probed: $evidence['probed']);
			$findings = array_merge($findings, self::probeFindings(probed: $evidence['probed']));
		}

		return [
			'id' => $rule['id'],
			'title' => $rule['title'],
			'kind' => $rule['kind'],
			'result' => $result,
			'findings' => self::publicFindings(findings: $findings),
		] + self::deviationField(rule: $rule);
	}//end ruleResult()

	/**
	 * Findings as the report shows them: path and message.
	 *
	 * @param list<array{path: string, message: string, deviation: bool}> $findings The findings.
	 *
	 * @return list<array{path: string, message: string}>
	 */
	private static function publicFindings(array $findings): array {
		return array_map(
			static fn (array $finding): array => ['path' => $finding['path'], 'message' => $finding['message']],
			$findings
		);
	}//end publicFindings()

	/**
	 * The probe's findings for a rule, as findings.
	 *
	 * @param array<string, mixed> $probed The probe's entry for the rule.
	 *
	 * @return list<array{path: string, message: string, deviation: bool}>
	 */
	private static function probeFindings(array $probed): array {
		$findings = [];
		foreach (($probed['findings'] ?? []) as $finding) {
			$findings[] = ['path' => (string) ($finding['path'] ?? ''), 'message' => (string) ($finding['message'] ?? ''), 'deviation' => false];
		}

		return $findings;
	}//end probeFindings()

	/**
	 * The rule's recorded deviation, under `deviation`, when it has one.
	 *
	 * @param array{deviation: string|null} $rule The catalogue entry.
	 *
	 * @return array<string, string>
	 */
	private static function deviationField(array $rule): array {
		if ($rule['deviation'] === null) {
			return [];
		}

		return ['deviation' => $rule['deviation']];
	}//end deviationField()

	/**
	 * The result the document alone gives a rule.
	 *
	 * @param array{id: string, kind: string}               $rule     The catalogue entry.
	 * @param list<array{deviation: bool}>                  $findings What the document checks found.
	 *
	 * @return string
	 */
	private function documentResult(array $rule, array $findings): string {
		if ($rule['kind'] === NlGovRuleCatalogue::KIND_RESPONSE) {
			return 'not-probed';
		}

		if ($rule['kind'] !== NlGovRuleCatalogue::KIND_DOCUMENT) {
			return 'manual';
		}

		return self::findingsResult(findings: $findings);
	}//end documentResult()

	/**
	 * A document rule's result from its findings: pass without any, fail on a non-deviation, else deviation.
	 *
	 * @param list<array{deviation: bool}> $findings What the document checks found.
	 *
	 * @return string
	 */
	private static function findingsResult(array $findings): string {
		if ($findings === []) {
			return 'pass';
		}

		foreach ($findings as $finding) {
			if ($finding['deviation'] === false) {
				return 'fail';
			}
		}

		return 'deviation';
	}//end findingsResult()

	/**
	 * Fold a probe's verdict into a rule's result: a failing response fails the rule, a passing one passes an unprobed rule.
	 *
	 * @param string               $documentResult The result without the probe.
	 * @param array<string, mixed> $probed         The probe's entry for the rule.
	 *
	 * @return string
	 */
	private function withProbe(string $documentResult, array $probed): string {
		$verdict = ($probed['result'] ?? null);
		if ($verdict === 'fail') {
			return 'fail';
		}

		if ($verdict === 'pass' && $documentResult === 'not-probed') {
			return 'pass';
		}

		return $documentResult;
	}//end withProbe()

	/**
	 * The report's issues grouped by the rule they speak for.
	 *
	 * @param OasValidationReport $report The validation report.
	 *
	 * @return array<string, list<array{path: string, message: string, deviation: bool}>>
	 */
	private function findingsByRule(OasValidationReport $report): array {
		$found = [];
		foreach ($report->getIssues() as $issue) {
			$rule = ($issue['rule'] ?? self::LEGACY_CODES[$issue['code']] ?? null);
			if (is_string($rule) === false) {
				continue;
			}

			$found[$rule][] = self::findingOf(issue: $issue);
		}

		return $found;
	}//end findingsByRule()

	/**
	 * One validation issue as a finding, marked a deviation when its message says so.
	 *
	 * @param array<string, mixed> $issue The issue.
	 *
	 * @return array{path: string, message: string, deviation: bool}
	 */
	private static function findingOf(array $issue): array {
		$message = (string) $issue['message'];

		return [
			'path' => (string) $issue['path'],
			'message' => $message,
			'deviation' => str_starts_with($message, NlGovFindings::DEVIATION_PREFIX),
		];
	}//end findingOf()
}//end class
