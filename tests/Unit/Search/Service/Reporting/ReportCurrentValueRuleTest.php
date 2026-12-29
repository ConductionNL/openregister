<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ReportCurrentValueRule directly: a declaration is parsed (register optional,
 * `>=` by default) or refused without its schema, key fields, compared fields
 * or a known operator; rows and related objects are keyed on the match
 * fields; a row counts only when its related object exists and its value
 * meets that object's, numerically when both are numbers.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportCurrentValueRule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Search\Service\Reporting\ReportCurrentValueRule
 * @uses   \OCA\OpenRegister\Search\Service\Reporting\ReportRowFields
 */
final class ReportCurrentValueRuleTest extends TestCase {

	private const DECLARATION = [
		'schema'  => 'contract',
		'match'   => ['employee' => 'person', 'year' => 'year'],
		'compare' => ['field' => 'version', 'relatedField' => 'currentVersion'],
	];

	private static function rule(array $override=[], array $context=[]): ReportCurrentValueRule {
		return new ReportCurrentValueRule(array_replace_recursive(self::DECLARATION, $override), $context);
	}

	public function testADeclarationIsParsedWithItsDefaults(): void {
		$rule = self::rule();

		$this->assertSame('contract', $rule->schema);
		$this->assertNull($rule->register);
		$this->assertSame(['employee' => 'person', 'year' => 'year'], $rule->match);
		$this->assertSame('version', $rule->field);
		$this->assertSame('currentVersion', $rule->relatedField);
		$this->assertSame('>=', $rule->operator);
	}

	public function testARegisterAndOperatorAreTakenWhenNamed(): void {
		$rule = self::rule(['register' => 'hr', 'compare' => ['operator' => '=']]);

		$this->assertSame('hr', $rule->register);
		$this->assertSame('=', $rule->operator);
		$this->assertNull(self::rule(['register' => 5])->register);
	}

	public function testTheContextCarriesTheSectionAndFilter(): void {
		$rule = self::rule([], ['section' => ['key' => 'current'], 'filter' => ['status' => 'active']]);

		$this->assertSame(['key' => 'current'], $rule->section());
		$this->assertSame(['status' => 'active'], $rule->filter());
		$this->assertSame([], self::rule()->section());
		$this->assertSame([], self::rule()->filter());
	}

	/**
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function refused(): array {
		$fields = '`currentValue` MUST name `schema`, `match` and `compare`';
		return [
			'not an object'     => ['contract', $fields],
			'no schema'         => [['match' => ['a' => 'b'], 'compare' => ['field' => 'x', 'relatedField' => 'y']], $fields],
			'empty match'       => [['schema' => 's', 'match' => [], 'compare' => ['field' => 'x', 'relatedField' => 'y']], $fields],
			'no related field'  => [['schema' => 's', 'match' => ['a' => 'b'], 'compare' => ['field' => 'x']], '`currentValue.compare` MUST name `field` and `relatedField`'],
			'no compare'        => [['schema' => 's', 'match' => ['a' => 'b']], '`currentValue.compare` MUST name `field` and `relatedField`'],
			'unknown operator'  => [['schema' => 's', 'match' => ['a' => 'b'], 'compare' => ['field' => 'x', 'relatedField' => 'y', 'operator' => '<']], '`currentValue` compares with one of: >=, ='],
		];
	}

	#[DataProvider('refused')]
	public function testAnIncompleteDeclarationIsRefused(mixed $declaration, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		new ReportCurrentValueRule($declaration);
	}

	public function testRowsAndRelatedObjectsAreKeyedOnTheMatchFields(): void {
		$rule = self::rule();

		$this->assertSame("e1\x1f2026", $rule->rowKey(['employee' => 'e1', 'year' => 2026, 'version' => 3]));
		$this->assertSame("e1\x1f2026", $rule->relatedKey(['person' => 'e1', 'year' => '2026', 'currentVersion' => 3]));
		$this->assertSame("\x1f2026", $rule->rowKey(['year' => 2026]));
	}

	public function testARowCountsWhenItsValueMeetsTheRelatedOne(): void {
		$rule    = self::rule();
		$related = ["e1\x1f2026" => 3];

		$this->assertTrue($rule->accepts(['employee' => 'e1', 'year' => 2026, 'version' => 3], $related));
		$this->assertTrue($rule->accepts(['employee' => 'e1', 'year' => 2026, 'version' => '4'], $related));
		$this->assertFalse($rule->accepts(['employee' => 'e1', 'year' => 2026, 'version' => 2], $related));
	}

	public function testNumbersCompareAsNumbersAndTextAsText(): void {
		$rule = self::rule();

		// As text "10" < "9"; as numbers 10 >= 9.
		$this->assertTrue($rule->accepts(['employee' => 'e1', 'year' => 1, 'version' => '10'], ["e1\x1f1" => '9']));
		$this->assertTrue($rule->accepts(['employee' => 'e1', 'year' => 1, 'version' => 'b'], ["e1\x1f1" => 'a']));
		$this->assertFalse($rule->accepts(['employee' => 'e1', 'year' => 1, 'version' => 'a'], ["e1\x1f1" => 'b']));
	}

	public function testEqualityAcceptsOnlyTheSameValue(): void {
		$rule    = self::rule(['compare' => ['operator' => '=']]);
		$related = ["e1\x1f2026" => '3'];

		$this->assertTrue($rule->accepts(['employee' => 'e1', 'year' => 2026, 'version' => 3], $related));
		$this->assertFalse($rule->accepts(['employee' => 'e1', 'year' => 2026, 'version' => 4], $related));
	}

	public function testARowWithoutARelatedObjectOrValueDoesNotCount(): void {
		$rule = self::rule();

		$this->assertFalse($rule->accepts(['employee' => 'e2', 'year' => 2026, 'version' => 9], ["e1\x1f2026" => 3]));
		$this->assertFalse($rule->accepts(['employee' => 'e1', 'year' => 2026], ["e1\x1f2026" => 3]));
		$this->assertFalse($rule->accepts(['employee' => 'e1', 'year' => 2026, 'version' => 9], []));
	}
}//end class
