<?php

/**
 * Unit tests for PolicyLayers: the base layer (the shipped pattern set with its
 * version, and the base objects) and the organisation's layer are reported apart.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/redaction-policy/spec.md#requirement-detection-rules-come-in-a-shipped-base-layer-and-an-organisation-layer-req-rpd-003
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\RedactionPolicy;

use OCA\OpenRegister\Controller\RedactionPolicyLayersController;
use OCA\OpenRegister\Files\Service\TextExtraction\PatternSet\NlPatternSet;
use OCA\OpenRegister\Files\Service\TextExtraction\PatternSet\PatternSetVersion;
use OCA\OpenRegister\Service\RedactionPolicy\DetectionPatternSourceInterface;
use OCA\OpenRegister\Service\RedactionPolicy\PolicyLayers;
use OCA\OpenRegister\Service\RedactionPolicy\TermRuleSourceInterface;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\RedactionPolicy\PolicyLayers::class)]
#[CoversClass(\OCA\OpenRegister\Controller\RedactionPolicyLayersController::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\PatternSet\PatternSetVersion::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\PatternSet\NlPatternSet::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\PatternSet\NlLicensePlates::class)]
#[UsesClass(\OCA\OpenRegister\Formats\BsnFormat::class)]
#[UsesClass(\OCA\OpenRegister\Formats\IdentifierFormats::class)]
#[UsesClass(\OCA\OpenRegister\Formats\LicensePlateNlFormat::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class PolicyLayersTest extends TestCase {

	private function layers(array $rules, array $patterns): PolicyLayers {
		$ruleSource = $this->createMock(TermRuleSourceInterface::class);
		$ruleSource->method('termRuleObjects')->willReturn($rules);
		$patternSource = $this->createMock(DetectionPatternSourceInterface::class);
		$patternSource->method('detectionPatternObjects')->willReturn($patterns);

		return new PolicyLayers($ruleSource, $patternSource, new PatternSetVersion());
	}

	private function controller(PolicyLayers $layers): RedactionPolicyLayersController {
		return new RedactionPolicyLayersController('openregister', $this->createMock(IRequest::class), $layers, $this->createMock(LoggerInterface::class));
	}

	public function testThePatternSetIsReportedAsTheBaseLayerWithItsVersion(): void {
		$report = $this->layers([], [])->report();

		$this->assertSame('NlPatternSet', $report['base']['patternSet']['name']);
		$this->assertSame(NlPatternSet::VERSION, $report['base']['patternSet']['version']);
		$this->assertSame(NlPatternSet::CHANGED_AT, $report['base']['patternSet']['changedAt']);
		$this->assertSame(['SSN', 'LICENSE_PLATE'], $report['base']['patternSet']['entityTypes']);
	}

	public function testTheReportedTypesAreTheOnesThePatternSetDetects(): void {
		$found = array_column((new NlPatternSet())->detect('BSN 111222333, kenteken 12-ABC-3.'), 'type');

		$this->assertNotSame([], $found);
		$this->assertSame([], array_diff($found, $this->layers([], [])->report()['base']['patternSet']['entityTypes']));
	}

	public function testBaseAndLocalObjectsAreCountedApart(): void {
		$report = $this->layers(
			[
				['layer' => 'base', 'slug' => 'woo-names'],
				['layer' => 'local', 'slug' => 'own-names'],
				['slug' => 'no-layer'],
			],
			[
				['layer' => 'base', 'slug' => 'iban'],
				['layer' => 'base', 'slug' => 'postcode'],
				['layer' => 'local', 'slug' => 'zaaknummer'],
			]
		)->report();

		$this->assertSame(1, $report['base']['termRules']);
		$this->assertSame(2, $report['base']['patterns']);
		$this->assertSame(2, $report['local']['termRules'], 'an object without a layer counts as local');
		$this->assertSame(1, $report['local']['patterns']);
		$this->assertSame([], $report['local']['switchedOff']);
	}

	public function testALocalOverrideNamesTheBaseRuleItSwitchesOff(): void {
		$report = $this->layers(
			[['layer' => 'local', 'overrides' => 'woo-names', 'active' => false]],
			[
				['layer' => 'local', 'overrides' => 'postcode', 'active' => false],
				['layer' => 'local', 'overrides' => 'iban', 'active' => true],
				['layer' => 'local', 'overrides' => 'postcode', 'active' => false],
			]
		)->report();

		$this->assertSame(['postcode', 'woo-names'], $report['local']['switchedOff'], 'an active override switches nothing off');
	}

	public function testTheEndpointAnswersTheReport(): void {
		$controller = $this->controller($this->layers([], []));
		$response   = $controller->index();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(NlPatternSet::VERSION, $response->getData()['base']['patternSet']['version']);
	}

	public function testAnUnreadablePolicyIsA503NotAnEmptyReport(): void {
		$ruleSource = $this->createMock(TermRuleSourceInterface::class);
		$ruleSource->method('termRuleObjects')->willThrowException(new RuntimeException('register gone'));
		$layers = new PolicyLayers($ruleSource, $this->createMock(DetectionPatternSourceInterface::class), new PatternSetVersion());

		$controller = $this->controller($layers);
		$response   = $controller->index();

		$this->assertSame(503, $response->getStatus());
		$this->assertSame('policy_unreadable', $response->getData()['error']);
	}
}
