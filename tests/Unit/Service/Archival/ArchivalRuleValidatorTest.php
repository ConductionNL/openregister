<?php

/**
 * Tests for the validation of one `x-openregister-archival` retention rule.
 *
 * A rule that is not an object, has an unknown key, a missing or blank
 * condition, a missing or malformed retention or a non-string reason gets the
 * finding for it, with the rule's index in the message; a valid rule gets
 * none. The ISO-8601 duration check is pinned on its own.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Archival\ArchivalRuleValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Archival\ArchivalRuleValidator::class)]
final class ArchivalRuleValidatorTest extends TestCase {
	/**
	 * The validator under test.
	 *
	 * @var ArchivalRuleValidator
	 */
	private ArchivalRuleValidator $validator;

	protected function setUp(): void {
		$this->validator = new ArchivalRuleValidator();
	}

	/**
	 * The codes of the findings for one rule.
	 *
	 * @param mixed $rule The rule.
	 *
	 * @return array<int, string>
	 */
	private function codes(mixed $rule): array {
		return array_column($this->validator->validate(index: 3, rule: $rule), 'code');
	}

	public function testAValidRuleHasNoFindings(): void {
		$this->assertSame([], $this->codes(['condition' => 'status == "closed"', 'retention' => 'P10Y', 'reason' => 'Besluit']));
		$this->assertSame([], $this->codes(['condition' => 'x', 'retention' => 'PT12H']));
	}

	public function testARuleThatIsNotAnObjectNamesItsIndex(): void {
		$findings = $this->validator->validate(index: 3, rule: 'P1Y');

		$this->assertSame(
			[['code' => 'archival-rule-not-object', 'message' => 'x-openregister-archival.retention.rules[3] must be an object.']],
			$findings
		);
	}

	public function testUnknownKeysAreEachReportedInDeclarationOrder(): void {
		$findings = $this->validator->validate(
			index: 1,
			rule: ['note' => 'x', 'condition' => 'a', 'retention' => 'P1Y', 7 => 'y']
		);

		$this->assertSame(['archival-rule-unknown-key', 'archival-rule-unknown-key'], array_column($findings, 'code'));
		$this->assertSame(
			'x-openregister-archival.retention.rules[1] contains unknown key "note". Allowed: condition, retention, reason.',
			$findings[0]['message']
		);
		$this->assertStringContainsString('unknown key "7"', $findings[1]['message']);
	}

	public function testTheConditionMustBeANonEmptyString(): void {
		$this->assertSame(['archival-rule-condition-not-string'], $this->codes(['retention' => 'P1Y']));
		$this->assertSame(['archival-rule-condition-not-string'], $this->codes(['condition' => 5, 'retention' => 'P1Y']));
		$this->assertSame(['archival-rule-condition-empty'], $this->codes(['condition' => '   ', 'retention' => 'P1Y']));
	}

	public function testTheRetentionMustBeAnIsoDuration(): void {
		$this->assertSame(['archival-rule-retention-missing'], $this->codes(['condition' => 'a']));

		$findings = $this->validator->validate(index: 0, rule: ['condition' => 'a', 'retention' => '10 years']);
		$this->assertSame(
			[
				[
					'code' => 'archival-rule-retention-malformed',
					'message' => 'x-openregister-archival.retention.rules[0].retention "10 years" is not a valid ISO-8601 duration.',
				],
			],
			$findings
		);
	}

	public function testTheReasonMayBeLeftOutButMustBeAStringWhenPresent(): void {
		$this->assertSame(['archival-rule-reason-not-string'], $this->codes(['condition' => 'a', 'retention' => 'P1Y', 'reason' => ['x']]));
		$this->assertSame([], $this->codes(['condition' => 'a', 'retention' => 'P1Y', 'reason' => null]));
	}

	public function testFindingsComeInKeyConditionRetentionReasonOrder(): void {
		$this->assertSame(
			[
				'archival-rule-unknown-key',
				'archival-rule-condition-empty',
				'archival-rule-retention-malformed',
				'archival-rule-reason-not-string',
			],
			$this->codes(['extra' => 1, 'condition' => '', 'retention' => 'P', 'reason' => 4])
		);
	}

	public function testTheDurationCheck(): void {
		$this->assertTrue($this->validator->isIsoDuration(value: 'P30D'));
		$this->assertTrue($this->validator->isIsoDuration(value: 'P1Y2M3DT4H5M6S'));
		$this->assertFalse($this->validator->isIsoDuration(value: ''));
		$this->assertFalse($this->validator->isIsoDuration(value: '30 days'));
		$this->assertFalse($this->validator->isIsoDuration(value: 30));
		$this->assertFalse($this->validator->isIsoDuration(value: null));
	}
}//end class
