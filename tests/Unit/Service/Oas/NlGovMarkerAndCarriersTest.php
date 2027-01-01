<?php

/**
 * The NLGov API design rules marker an OAS document carries, the log entry a
 * flow step writes, and the released register import document.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Oas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Oas;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Flow\FlowNodeHop;
use OCA\OpenRegister\Service\Oas\NlGovFindings;
use OCA\OpenRegister\Service\Oas\NlGovMarker;
use OCA\OpenRegister\Service\Oas\NlGovRuleCatalogue;
use OCA\OpenRegister\Service\Oas\OasIssue;
use OCA\OpenRegister\Service\Oas\OasValidationReport;
use OCA\OpenRegister\Service\RegisterImportDocument;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * NlGovMarker::forReport, FlowNodeHop::logEntry and RegisterImportDocument.
 */
#[CoversClass(\OCA\OpenRegister\Service\Oas\NlGovMarker::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowNodeHop::class)]
#[CoversClass(\OCA\OpenRegister\Service\RegisterImportDocument::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovRuleCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasIssue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasValidationReport::class)]
class NlGovMarkerAndCarriersTest extends TestCase {

	private static function ruleIds(string $kind): array {
		$ids = [];
		foreach ((new NlGovRuleCatalogue())->all() as $rule) {
			if ($rule['kind'] === $kind) {
				$ids[] = $rule['id'];
			}
		}

		return $ids;
	}//end ruleIds()

	public function testACleanReportPassesEveryDocumentRuleAndLeavesFunctionalRulesManual(): void {
		$marker = (new NlGovMarker())->forReport(new OasValidationReport());

		$this->assertSame(NlGovRuleCatalogue::RULESET_VERSION, $marker['version']);
		$this->assertSame(self::ruleIds(NlGovRuleCatalogue::KIND_DOCUMENT), $marker['pass']);
		$this->assertSame(self::ruleIds(NlGovRuleCatalogue::KIND_FUNCTIONAL), $marker['manual']);
		$this->assertSame([], $marker['fail']);
		$this->assertSame([], $marker['deviation']);
	}//end testACleanReportPassesEveryDocumentRuleAndLeavesFunctionalRulesManual()

	public function testAFindingFailsItsRuleAndADeclaredDeviationIsADeviation(): void {
		$report = new OasValidationReport();
		$report->addWarning(new OasIssue('/paths/~1a~1', 'Trailing slash', 'nlgov', '/core/no-trailing-slash'));
		$report->addWarning(new OasIssue('/paths', NlGovFindings::DEVIATION_PREFIX . 'kebab-case: legacy', 'nlgov', '/core/path-segments-kebab-case'));

		$marker = (new NlGovMarker())->forReport($report);

		$this->assertSame(['/core/no-trailing-slash'], $marker['fail']);
		$this->assertSame(['/core/path-segments-kebab-case'], $marker['deviation']);
		$this->assertNotContains('/core/no-trailing-slash', $marker['pass']);
		$this->assertNotContains('/core/path-segments-kebab-case', $marker['pass']);
	}//end testAFindingFailsItsRuleAndADeclaredDeviationIsADeviation()

	public function testOneRealFindingBesideADeviationFailsTheRule(): void {
		$report = new OasValidationReport();
		$report->addWarning(new OasIssue('/a', NlGovFindings::DEVIATION_PREFIX . 'x', 'nlgov', '/core/no-trailing-slash'));
		$report->addWarning(new OasIssue('/b', 'Trailing slash', 'nlgov', '/core/no-trailing-slash'));

		$marker = (new NlGovMarker())->forReport($report);

		$this->assertSame(['/core/no-trailing-slash'], $marker['fail']);
		$this->assertSame([], $marker['deviation']);
	}//end testOneRealFindingBesideADeviationFailsTheRule()

	public function testALegacyInvalidHttpMethodErrorFailsTheHttpMethodsRule(): void {
		$report = new OasValidationReport();
		$report->addError(new OasIssue('/paths/~1a/fetch', 'Not an HTTP method', OasValidationReport::CODE_INVALID_HTTP_METHOD));

		$this->assertSame(['/core/http-methods'], (new NlGovMarker())->forReport($report)['fail']);
	}//end testALegacyInvalidHttpMethodErrorFailsTheHttpMethodsRule()

	public function testAnIssueWithoutARuleOrForAFunctionalRuleChangesNoResult(): void {
		$report = new OasValidationReport();
		$report->addWarning(new OasIssue('/a', 'Something else', 'other'));
		$report->addWarning(new OasIssue('/b', 'Plural', 'nlgov', '/core/naming-collections'));

		$marker = (new NlGovMarker())->forReport($report);

		$this->assertSame([], $marker['fail']);
		$this->assertContains('/core/naming-collections', $marker['manual']);
	}//end testAnIssueWithoutARuleOrForAFunctionalRuleChangesNoResult()

	public function testTheStepLogEntryNamesTransitionTypeStatusAndDetail(): void {
		$entry = (new FlowNodeHop('n-1', 'http', microtime(true)))->logEntry('success', ['code' => 200]);

		$this->assertSame(['transition', 'type', 'status', 'code', 'durationMs'], array_keys($entry));
		$this->assertSame(['n-1', 'http', 'success', 200], [$entry['transition'], $entry['type'], $entry['status'], $entry['code']]);
		$this->assertGreaterThanOrEqual(0, $entry['durationMs']);
		$this->assertLessThan(1000, $entry['durationMs']);
	}//end testTheStepLogEntryNamesTransitionTypeStatusAndDetail()

	public function testTheDurationIsMeasuredFromTheStepStartInMilliseconds(): void {
		$entry = (new FlowNodeHop('n-1', 'wait', (microtime(true) - 2.5)))->logEntry('success', ['durationMs' => 1]);

		$this->assertGreaterThanOrEqual(2500, $entry['durationMs']);
		$this->assertLessThan(3500, $entry['durationMs']);
	}//end testTheDurationIsMeasuredFromTheStepStartInMilliseconds()

	public function testTheDetailMayOverrideTheStatus(): void {
		$entry = (new FlowNodeHop('n-1', 'http', microtime(true)))->logEntry('success', ['status' => 'skipped']);

		$this->assertSame('skipped', $entry['status']);
	}//end testTheDetailMayOverrideTheStatus()

	public function testANewImportDocumentHasNoRelease(): void {
		$document = new RegisterImportDocument('zaken', ['zaken', 'zaak']);

		$this->assertSame('', $document->version());
		$this->assertSame(0, $document->fragments());
		$this->assertSame(['zaken', 'zaak'], $document->slugs);
	}//end testANewImportDocumentHasNoRelease()

	public function testReleasingGivesACopyWithVersionAndFragmentsAndLeavesTheOriginal(): void {
		$document = new RegisterImportDocument('zaken', ['zaken']);
		$released = $document->release('1.2.0', 7);

		$this->assertNotSame($document, $released);
		$this->assertSame('1.2.0', $released->version());
		$this->assertSame(7, $released->fragments());
		$this->assertSame('zaken', $released->slug);
		$this->assertSame('', $document->version());
		$this->assertSame(0, $document->fragments());
	}//end testReleasingGivesACopyWithVersionAndFragmentsAndLeavesTheOriginal()
}//end class
