<?php

/**
 * ReportCurrentValueRule: parsing of a `currentValue` declaration, the match keys and the comparison.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/report-current-value-match/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportCurrentValueRule;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowFields;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportCurrentValueRule::class)]
#[UsesClass(ReportRowFields::class)]
final class ReportCurrentValueRuleTest extends TestCase {
	private const DECLARATION = [
		'schema' => 'lesson',
		'match' => ['lessonSlug' => 'slug', 'locale' => 'locale'],
		'compare' => ['field' => 'lessonVersion', 'relatedField' => 'version'],
	];

	/**
	 * A rule from the base declaration with some parts replaced.
	 *
	 * @param array<string, mixed> $override Parts of the declaration to replace.
	 * @param array<string, mixed> $context  The section and its source filter.
	 */
	private function rule(array $override = [], array $context = []): ReportCurrentValueRule {
		return new ReportCurrentValueRule(declaration: array_replace(self::DECLARATION, $override), context: $context);
	}

	public function testItReadsEveryPartAndDefaultsTheOperatorAndRegister(): void {
		$rule = $this->rule();

		$this->assertSame('lesson', $rule->schema);
		$this->assertNull($rule->register);
		$this->assertSame(['lessonSlug' => 'slug', 'locale' => 'locale'], $rule->match);
		$this->assertSame('lessonVersion', $rule->field);
		$this->assertSame('version', $rule->relatedField);
		$this->assertSame('>=', $rule->operator);
	}

	public function testItKeepsAStringRegisterAndAnExplicitOperator(): void {
		$rule = $this->rule(['register' => 'courses', 'compare' => ['field' => 'a', 'relatedField' => 'b', 'operator' => '=']]);

		$this->assertSame('courses', $rule->register);
		$this->assertSame('=', $rule->operator);
	}

	public function testANonStringRegisterIsTheSectionsOwn(): void {
		$this->assertNull($this->rule(['register' => 7])->register);
	}

	public function testRelatedKeyFieldsAreCastToStrings(): void {
		$this->assertSame(['a' => '5'], $this->rule(['match' => ['a' => 5]])->match);
	}

	public function testTheSectionAndFilterComeFromTheContextAndDefaultToEmpty(): void {
		$context = ['section' => ['id' => 's1'], 'filter' => ['status' => 'open']];

		$this->assertSame(['id' => 's1'], $this->rule(context: $context)->section());
		$this->assertSame(['status' => 'open'], $this->rule(context: $context)->filter());
		$this->assertSame([], $this->rule()->section());
		$this->assertSame([], $this->rule()->filter());
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function invalidDeclarations(): array {
		return [
			'not an object' => ['text'],
			'no schema' => [['match' => ['a' => 'b'], 'compare' => ['field' => 'x', 'relatedField' => 'y']]],
			'schema not a string' => [['schema' => 3, 'match' => ['a' => 'b'], 'compare' => ['field' => 'x', 'relatedField' => 'y']]],
			'no match' => [['schema' => 's', 'compare' => ['field' => 'x', 'relatedField' => 'y']]],
			'empty match' => [['schema' => 's', 'match' => [], 'compare' => ['field' => 'x', 'relatedField' => 'y']]],
			'no compare' => [['schema' => 's', 'match' => ['a' => 'b']]],
			'no field' => [['schema' => 's', 'match' => ['a' => 'b'], 'compare' => ['relatedField' => 'y']]],
			'no related field' => [['schema' => 's', 'match' => ['a' => 'b'], 'compare' => ['field' => 'x']]],
		];
	}

	#[DataProvider('invalidDeclarations')]
	public function testAnIncompleteDeclarationIsRefused(mixed $declaration): void {
		$this->expectException(InvalidArgumentException::class);

		new ReportCurrentValueRule(declaration: $declaration);
	}

	public function testAnUnknownOperatorIsRefusedAndNamesTheKnownOnes(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('>=, =');

		$this->rule(['compare' => ['field' => 'x', 'relatedField' => 'y', 'operator' => '<']]);
	}

	public function testRowAndRelatedKeysJoinTheirOwnFieldsInMatchOrder(): void {
		$rule = $this->rule();

		$this->assertSame("intro\x1fnl", $rule->rowKey(['lessonSlug' => 'intro', 'locale' => 'nl', 'slug' => 'ignored']));
		$this->assertSame("intro\x1fnl", $rule->relatedKey(['slug' => 'intro', 'locale' => 'nl', 'lessonSlug' => 'ignored']));
	}

	public function testAMissingKeyFieldJoinsAsEmpty(): void {
		$this->assertSame("intro\x1f", $this->rule()->rowKey(['lessonSlug' => 'intro']));
	}

	public function testMetadataKeyFieldsAreReadFromTheSelfBlock(): void {
		$rule = $this->rule(['match' => ['@self.owner' => 'owner']]);

		$this->assertSame('alice', $rule->rowKey(['@self' => ['owner' => 'alice']]));
	}

	public function testARowAtOrAboveTheCurrentValueIsAccepted(): void {
		$rule = $this->rule();
		$related = ["intro\x1fnl" => 3];

		$this->assertTrue($rule->accepts(['lessonSlug' => 'intro', 'locale' => 'nl', 'lessonVersion' => 3], $related));
		$this->assertTrue($rule->accepts(['lessonSlug' => 'intro', 'locale' => 'nl', 'lessonVersion' => 4], $related));
		$this->assertFalse($rule->accepts(['lessonSlug' => 'intro', 'locale' => 'nl', 'lessonVersion' => 2], $related));
	}

	public function testNumbersAreComparedAsNumbersEvenWhenTheyAreStrings(): void {
		$rule = $this->rule();
		$related = ["intro\x1fnl" => '10'];

		$this->assertTrue($rule->accepts(['lessonSlug' => 'intro', 'locale' => 'nl', 'lessonVersion' => '9.5e1'], $related));
		$this->assertFalse($rule->accepts(['lessonSlug' => 'intro', 'locale' => 'nl', 'lessonVersion' => '9'], $related));
	}

	public function testTheEqualsOperatorNeedsTheSameValue(): void {
		$rule = $this->rule(['compare' => ['field' => 'lessonVersion', 'relatedField' => 'version', 'operator' => '=']]);
		$related = ["intro\x1fnl" => 3];

		$this->assertTrue($rule->accepts(['lessonSlug' => 'intro', 'locale' => 'nl', 'lessonVersion' => 3], $related));
		$this->assertFalse($rule->accepts(['lessonSlug' => 'intro', 'locale' => 'nl', 'lessonVersion' => 4], $related));
	}

	public function testNonNumericValuesAreComparedAsStrings(): void {
		$rule = $this->rule(['compare' => ['field' => 'lessonVersion', 'relatedField' => 'version', 'operator' => '=']]);
		$related = ["intro\x1fnl" => 'v2'];

		$this->assertTrue($rule->accepts(['lessonSlug' => 'intro', 'locale' => 'nl', 'lessonVersion' => 'v2'], $related));
		$this->assertFalse($rule->accepts(['lessonSlug' => 'intro', 'locale' => 'nl', 'lessonVersion' => 'v3'], $related));
	}

	public function testARowWithoutARelatedObjectOrWithoutAValueIsNotAccepted(): void {
		$rule = $this->rule();

		$this->assertFalse($rule->accepts(['lessonSlug' => 'gone', 'locale' => 'nl', 'lessonVersion' => 9], ["intro\x1fnl" => 3]));
		$this->assertFalse($rule->accepts(['lessonSlug' => 'intro', 'locale' => 'nl'], ["intro\x1fnl" => 3]));
		$this->assertFalse($rule->accepts(['lessonSlug' => 'intro', 'locale' => 'nl', 'lessonVersion' => 3], ["intro\x1fnl" => null]));
	}
}
