<?php

/**
 * Unit tests for the NL GOV conformance report: a probe over a manual rule, and an issue without a rule.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Oas;
use OCA\OpenRegister\Service\Oas\NlGovConformanceReport;
use OCA\OpenRegister\Service\Oas\NlGovRuleCatalogue;
use OCA\OpenRegister\Service\Oas\OasIssue;
use OCA\OpenRegister\Service\Oas\OasValidationReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A passing probe does not lift a manual rule, and an issue that names no rule is no finding.
 *
 * @spec openspec/specs/oas-validation/spec.md
 */
#[CoversClass(NlGovConformanceReport::class)]
#[UsesClass(NlGovRuleCatalogue::class)]
#[UsesClass(OasValidationReport::class)]
#[UsesClass(OasIssue::class)]
final class NlGovConformanceReportTailTest extends TestCase {

	public function testAPassingProbeLeavesAManualRuleManual(): void {
		$probe = ['rules' => ['/core/naming-resources' => ['result' => 'pass', 'findings' => []]]];

		$report = (new NlGovConformanceReport())->build(report: new OasValidationReport(), probe: $probe, generatedAt: 'now');
		$rules  = array_column($report['rules'], null, 'id');

		$this->assertSame('manual', $rules['/core/naming-resources']['result']);
	}

	public function testAnIssueWithoutARuleOrKnownCodeIsNoFinding(): void {
		$validation = new OasValidationReport();
		$validation->addError(issue: new OasIssue(path: 'paths./x', message: 'something else', code: 'unrelated-code'));

		$report = (new NlGovConformanceReport())->build(report: $validation, probe: null, generatedAt: 'now');

		$this->assertSame(0, $report['counts']['fail']);
		$this->assertSame([], array_merge(...array_column($report['rules'], 'findings')));
	}
}
