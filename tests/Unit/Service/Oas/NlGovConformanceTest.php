<?php

/**
 * NlGovConformance runs the document, date, error and info rules into one report and marks it.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Oas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Oas;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Oas\NlGovConformance;
use OCA\OpenRegister\Service\Oas\OasValidationReport;
use PHPUnit\Framework\TestCase;

class NlGovConformanceTest extends TestCase {

	/**
	 * The NLGov rules a report names, in the order they were reported.
	 *
	 * @param OasValidationReport $report The report.
	 *
	 * @return array<int, string>
	 */
	private function rules(OasValidationReport $report): array {
		return array_map(static fn (array $issue): string => (string)$issue['rule'], $report->getIssues());
	}

	public function testAnEmptyDocumentBreaksTheDocumentAndInfoRules(): void {
		$report = new OasValidationReport();
		(new NlGovConformance())->check($report, []);

		$this->assertSame(
			['/core/doc-openapi', '/core/doc-openapi-contact', '/core/semver', '/core/publish-openapi'],
			$this->rules($report)
		);
		$this->assertSame([], $report->getErrors());
		$this->assertCount(4, $report->getWarnings());
	}

	public function testADocumentThatDeclaresOpenApiThreeBreaksOneRuleLess(): void {
		$report = new OasValidationReport();
		(new NlGovConformance())->check($report, ['openapi' => '3.0.0', 'info' => ['title' => 'x', 'version' => '1'], 'paths' => []]);

		$this->assertNotContains('/core/doc-openapi', $this->rules($report));
		$this->assertContains('/core/semver', $this->rules($report));
	}

	public function testTheMarkerListsABrokenRuleAsFailedAndAKeptRuleAsPassed(): void {
		$conformance = new NlGovConformance();
		$report      = new OasValidationReport();
		$conformance->check($report, ['openapi' => '3.0.0', 'info' => ['title' => 'x', 'version' => '1'], 'paths' => []]);
		$marker = $conformance->marker($report);

		$this->assertContains('/core/semver', $marker['fail']);
		$this->assertNotContains('/core/doc-openapi', $marker['fail']);
		$this->assertContains('/core/doc-openapi', $marker['pass']);
		$this->assertNotEmpty($marker['manual']);
	}
}
