<?php

/**
 * The conformance report scenarios of the oas-validation spec, from document to report.
 *
 * @category Test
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
 *
 * @spec openspec/specs/oas-validation/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Oas;

use OCA\OpenRegister\Service\Oas\NlGovConformance;
use OCA\OpenRegister\Service\Oas\NlGovConformanceReport;
use OCA\OpenRegister\Service\Oas\OasValidationReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A generated document runs through the document rules and the report, the path the conformance route takes.
 */
#[CoversClass(\OCA\OpenRegister\Service\Oas\NlGovConformanceReport::class)]
#[CoversClass(\OCA\OpenRegister\Service\Oas\NlGovConformance::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovDateTimeRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovErrorRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovDocumentInfoRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovDocumentRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovMarker::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovRuleCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasIssue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasValidationReport::class)]
#[UsesClass(\OCA\OpenRegister\Formats\FormatFactory::class)]
#[UsesClass(\OCA\OpenRegister\Formats\SemVerFormat::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class NlGovConformanceScenariosTest extends TestCase {

	/**
	 * A generated document with two schemas, served at the fleet URL pattern (no /v{major}).
	 *
	 * @param string $version The document's info.version.
	 *
	 * @return array<string, mixed> The document.
	 */
	private static function document(string $version): array {
		return [
			'openapi' => '3.1.0',
			'info' => [
				'version' => $version,
				'contact' => ['name' => 'Team', 'url' => 'https://example.org', 'email' => 'team@example.org'],
			],
			'servers' => [['url' => 'https://host/apps/openregister/api']],
			'paths' => [
				'/objects/{register}/zaken' => ['get' => ['responses' => ['200' => ['description' => 'OK']]]],
				'/objects/{register}/meldingen' => ['get' => ['responses' => ['200' => ['description' => 'OK']]]],
			],
			'components' => [
				'schemas' => [
					'Zaak' => ['type' => 'object', 'properties' => ['naam' => ['type' => 'string']]],
					'Melding' => ['type' => 'object', 'properties' => ['omschrijving' => ['type' => 'string']]],
				],
			],
		];
	}//end document()

	/**
	 * The report for a document without a probe, as the conformance route builds it.
	 *
	 * @param array<string, mixed> $oas The document.
	 *
	 * @return array<string, mixed> The report.
	 */
	private static function report(array $oas): array {
		$validation = new OasValidationReport();
		(new NlGovConformance())->check(report: $validation, oas: $oas);

		return (new NlGovConformanceReport(generatedAt: '2026-12-23T09:00:00+00:00'))->build(report: $validation, probe: null);
	}//end report()

	/**
	 * The rules of a report, by id.
	 *
	 * @param array<string, mixed> $report The report.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function byId(array $report): array {
		return array_column($report['rules'], null, 'id');
	}//end byId()

	/**
	 * Scenario: a rule nobody probed does not read as passed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/oas-validation/spec.md#scenario-a-rule-nobody-probed-does-not-read-as-passed
	 */
	public function testARuleNobodyProbedDoesNotReadAsPassed(): void {
		$report = self::report(oas: self::document(version: '1.0.0'));
		$rules  = self::byId(report: $report);

		$unprobed = ['/core/version-header', '/core/transport/security-headers', '/core/date-time/timezone'];
		foreach ($unprobed as $id) {
			$this->assertSame('not-probed', $rules[$id]['result'], $id);
		}

		$this->assertNull($report['probedAt']);
		$passed = array_keys(array_filter($rules, static fn (array $rule): bool => $rule['result'] === 'pass'));
		$this->assertSame([], array_intersect($unprobed, $passed));
		$this->assertSame(3, $report['counts']['not-probed']);
		$this->assertSame(count($passed), $report['counts']['pass']);
	}//end testARuleNobodyProbedDoesNotReadAsPassed()

	/**
	 * Scenario: a version that is not semantic fails the semver rule, naming info.version and the value.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/oas-validation/spec.md#scenario-a-version-that-is-not-semantic-fails-the-semver-rule
	 */
	public function testAVersionThatIsNotSemanticFailsTheSemverRule(): void {
		$semver = self::byId(report: self::report(oas: self::document(version: '1.0')))['/core/semver'];

		$this->assertSame('fail', $semver['result']);
		$this->assertCount(1, $semver['findings']);
		$this->assertSame('info.version', $semver['findings'][0]['path']);
		$this->assertStringContainsString('"1.0"', $semver['findings'][0]['message']);

		$this->assertSame('pass', self::byId(report: self::report(oas: self::document(version: '1.0.0')))['/core/semver']['result']);
	}//end testAVersionThatIsNotSemanticFailsTheSemverRule()

	/**
	 * Scenario: the missing version segment is a deviation with its reason.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/oas-validation/spec.md#scenario-the-missing-version-segment-is-a-deviation-with-its-reason
	 */
	public function testTheMissingVersionSegmentIsADeviationWithItsReason(): void {
		$rule = self::byId(report: self::report(oas: self::document(version: '1.0.0')))['/core/uri-version'];

		$this->assertSame('deviation', $rule['result']);
		$this->assertStringContainsString('URL pattern', $rule['deviation']);
		$this->assertStringContainsString('API-Version header', $rule['deviation']);
		$this->assertSame('servers.0.url', $rule['findings'][0]['path']);
	}//end testTheMissingVersionSegmentIsADeviationWithItsReason()
}//end class
