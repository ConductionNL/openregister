<?php

/**
 * NlGovErrorRules: error responses must be problem details, and body methods must declare a 400.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Oas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/oas-validation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Oas;

use OCA\OpenRegister\Service\Oas\NlGovErrorRules;
use OCA\OpenRegister\Service\Oas\NlGovFindings;
use OCA\OpenRegister\Service\Oas\OasValidationReport;
use PHPUnit\Framework\TestCase;

/**
 * The two error-handling rules, read from the findings they add.
 */
class NlGovErrorRulesTest extends TestCase {
	private const PROBLEM = ['content' => ['application/problem+json' => ['schema' => ['$ref' => '#/components/schemas/Error']]]];

	/**
	 * The findings of one document, by rule id.
	 *
	 * @param array<string, mixed> $oas The document.
	 *
	 * @return array<string, array<string, string>> The findings.
	 */
	private function findings(array $oas): array {
		$report = new OasValidationReport();
		(new NlGovErrorRules(findings: new NlGovFindings(report: $report)))->check(oas: $oas);

		$byRule = [];
		foreach ($report->getWarnings() as $issue) {
			$byRule[(string)($issue['rule'] ?? '')] = $issue;
		}

		return $byRule;
	}

	public function testASoundDocumentHasNoFindings(): void {
		$oas = ['paths' => ['/items' => [
			'get' => ['responses' => ['200' => [], '404' => ['$ref' => '#/components/responses/NotFound']]],
			'post' => ['responses' => ['201' => [], '400' => self::PROBLEM]],
		]], 'components' => ['responses' => ['NotFound' => self::PROBLEM]]];

		$this->assertSame([], $this->findings(oas: $oas));
	}

	public function testEveryErrorThatIsNoProblemIsCountedAndTheFirstThreeNamed(): void {
		$oas = ['paths' => [
			'/a' => ['get' => ['responses' => ['200' => [], '404' => [], '500' => []]]],
			'/b' => ['delete' => ['responses' => ['403' => [], '409' => self::PROBLEM, '410' => []]]],
		]];

		$issue = $this->findings(oas: $oas)['/core/error-handling/problem-details'];

		$this->assertSame('paths./a.get.responses.404', $issue['path']);
		$this->assertStringContainsString(
			'4 error responses do not declare application/problem+json with the Error schema '
			.'(paths./a.get.responses.404, paths./a.get.responses.500, paths./b.delete.responses.403, ...).',
			$issue['message']
		);
	}

	public function testOnlyBodyMethodsWithoutA400AreNamed(): void {
		$oas = ['paths' => ['/c' => [
			'get' => ['responses' => ['200' => []]],
			'put' => ['responses' => ['200' => []]],
			'patch' => ['responses' => ['400' => self::PROBLEM]],
		]]];

		$findings = $this->findings(oas: $oas);

		$this->assertArrayNotHasKey('/core/error-handling/problem-details', $findings);
		$this->assertSame('paths./c.put.responses', $findings['/core/error-handling/invalid-input']['path']);
		$this->assertStringContainsString(
			'1 POST, PUT or PATCH operations declare no 400 response (paths./c.put.responses).',
			$findings['/core/error-handling/invalid-input']['message']
		);
	}
}
