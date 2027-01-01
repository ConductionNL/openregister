<?php

/**
 * NlGovErrorRules and NlGovDocumentRules: responses and parameters of the wrong shape, and references that point elsewhere.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Oas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Oas;

use OCA\OpenRegister\Service\Oas\NlGovDocumentRules;
use OCA\OpenRegister\Service\Oas\NlGovErrorRules;
use OCA\OpenRegister\Service\Oas\NlGovFindings;
use OCA\OpenRegister\Service\Oas\OasValidationReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Oas\NlGovErrorRules::class)]
#[CoversClass(\OCA\OpenRegister\Service\Oas\NlGovDocumentRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovRuleCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasValidationReport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasIssue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasIssueLog::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class NlGovRulesShapeTest extends TestCase {

	/**
	 * The paths of the warnings a report holds for one rule.
	 *
	 * @param OasValidationReport $report The report.
	 * @param string              $rule   The rule id.
	 *
	 * @return array<int, string> The paths.
	 */
	private static function pathsFor(OasValidationReport $report, string $rule): array {
		return array_values(
			array_map(
				static fn (array $issue): string => $issue['path'],
				array_filter($report->getWarnings(), static fn (array $issue): bool => ($issue['rule'] ?? null) === $rule)
			)
		);
	}//end pathsFor()

	/**
	 * Error responses that are no object, point outside the components, or name a
	 * missing component are none of them problem details.
	 *
	 * @return void
	 */
	public function testUnresolvableErrorResponsesAreNotProblemDetails(): void {
		$report = new OasValidationReport();
		$oas    = [
			'paths' => [
				'/zaken'  => [
					'post' => [
						'responses' => [
							'400' => 'Bad request',
							'404' => ['$ref' => '#/definitions/NotFound'],
							'500' => ['$ref' => '#/components/responses/Missing'],
						],
					],
				],
				'/broken' => 'no path item',
			],
		];

		(new NlGovErrorRules(new NlGovFindings($report)))->check($oas);

		$this->assertSame(['paths./zaken.post.responses.400'], self::pathsFor($report, '/core/error-handling/problem-details'));
		$messages = array_column($report->getWarnings(), 'message');
		$this->assertStringContainsString('3 error responses', implode(' ', $messages));
		$this->assertSame([], self::pathsFor($report, '/core/error-handling/invalid-input'));
	}//end testUnresolvableErrorResponsesAreNotProblemDetails()

	/**
	 * Parameter lists and parameters that are no objects, and references outside
	 * the components, are skipped; a real query key is still checked.
	 *
	 * @return void
	 */
	public function testParametersOfTheWrongShapeAreSkipped(): void {
		$report = new OasValidationReport();
		$oas    = [
			'servers' => [['url' => 'https://example.org/api/v1']],
			'paths'   => [
				'/zaken' => [
					'parameters' => 'none',
					'get'        => [
						'parameters' => [
							'not a parameter',
							['$ref' => '#/definitions/Elsewhere'],
							['$ref' => '#/components/parameters/Missing'],
							['in' => 'query', 'name' => 'Bad_Key'],
						],
					],
				],
			],
		];

		(new NlGovDocumentRules($report))->check($oas);

		$this->assertSame(['paths./zaken.get.parameters.3'], self::pathsFor($report, '/core/query-keys-camel-case'));
	}//end testParametersOfTheWrongShapeAreSkipped()
}//end class
