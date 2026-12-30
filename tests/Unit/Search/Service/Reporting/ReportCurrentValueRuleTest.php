<?php

/**
 * Tests for ReportCurrentValueRule: a section's `currentValue` declaration, parsed and applied to a row.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-current-value-match/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportCurrentValueRule;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowFields;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportCurrentValueRule::class)]
#[UsesClass(ReportRowFields::class)]
class ReportCurrentValueRuleTest extends TestCase {

	/**
	 * A rule matching a version row to its document and comparing the version number.
	 *
	 * @param array<string, mixed> $compare Extra `compare` options.
	 *
	 * @return ReportCurrentValueRule
	 */
	private function rule(array $compare = []): ReportCurrentValueRule {
		return new ReportCurrentValueRule(
			[
				'schema'  => 'document',
				'match'   => ['document' => '_uuid'],
				'compare' => $compare + ['field' => 'version', 'relatedField' => 'currentVersion'],
			],
			['section' => ['key' => 'current'], 'filter' => ['status' => 'final']]
		);
	}//end rule()

	public function testTheDeclarationIsParsedWithItsDefaults(): void {
		$rule = $this->rule();

		$this->assertSame('document', $rule->schema);
		$this->assertNull($rule->register);
		$this->assertSame(['document' => '_uuid'], $rule->match);
		$this->assertSame('version', $rule->field);
		$this->assertSame('currentVersion', $rule->relatedField);
		$this->assertSame('>=', $rule->operator, 'The comparison defaults to at least.');
		$this->assertSame(['key' => 'current'], $rule->section());
		$this->assertSame(['status' => 'final'], $rule->filter());
	}//end testTheDeclarationIsParsedWithItsDefaults()

	public function testARowAndItsRelatedObjectShareAKey(): void {
		$rule = $this->rule();

		$this->assertSame('d-1', $rule->rowKey(['document' => 'd-1', 'version' => 3]));
		$this->assertSame('d-1', $rule->relatedKey(['@self' => ['uuid' => 'd-1']]));
	}//end testARowAndItsRelatedObjectShareAKey()

	public function testARowIsAcceptedWhenItReachesTheCurrentValue(): void {
		$rule = $this->rule();
		$related = ['d-1' => 3];

		$this->assertTrue($rule->accepts(['document' => 'd-1', 'version' => 3], $related));
		$this->assertTrue($rule->accepts(['document' => 'd-1', 'version' => '10'], $related), 'Numbers compare as numbers.');
		$this->assertFalse($rule->accepts(['document' => 'd-1', 'version' => 2], $related));
		$this->assertFalse($rule->accepts(['document' => 'd-2', 'version' => 9], $related), 'A row without a related object is left out.');
		$this->assertFalse($rule->accepts(['document' => 'd-1'], $related), 'A row without the field is left out.');
	}//end testARowIsAcceptedWhenItReachesTheCurrentValue()

	public function testAnEqualsComparisonNeedsTheSameValue(): void {
		$rule = $this->rule(['operator' => '=']);

		$this->assertTrue($rule->accepts(['document' => 'd-1', 'version' => 'v3'], ['d-1' => 'v3']));
		$this->assertFalse($rule->accepts(['document' => 'd-1', 'version' => 'v4'], ['d-1' => 'v3']));
	}//end testAnEqualsComparisonNeedsTheSameValue()

	public function testADeclarationWithoutAMatchIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('MUST name `schema`, `match` and `compare`');

		new ReportCurrentValueRule(['schema' => 'document', 'match' => [], 'compare' => ['field' => 'a', 'relatedField' => 'b']]);
	}//end testADeclarationWithoutAMatchIsRefused()

	public function testACompareWithoutBothFieldsIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('MUST name `field` and `relatedField`');

		new ReportCurrentValueRule(['schema' => 'document', 'match' => ['a' => 'b'], 'compare' => ['field' => 'a']]);
	}//end testACompareWithoutBothFieldsIsRefused()

	public function testAnUnknownOperatorIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('compares with one of');

		$this->rule(['operator' => '<']);
	}//end testAnUnknownOperatorIsRefused()
}//end class
