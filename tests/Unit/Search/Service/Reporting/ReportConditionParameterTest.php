<?php

/**
 * A condition reads a template parameter as a typed `$<name>` operand: the quality
 * statistics template classifies scores against the schema's own thresholds this way.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportClassifier;
use OCA\OpenRegister\Search\Service\Reporting\ReportCondition;
use OCA\OpenRegister\Search\Service\Reporting\ReportConditionParameters;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use PHPUnit\Framework\TestCase;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

final class ReportConditionParameterTest extends TestCase {
	/**
	 * The render date.
	 *
	 * @var DateTimeImmutable
	 */
	private DateTimeImmutable $today;

	protected function setUp(): void {
		$this->today = new DateTimeImmutable('2026-12-29');
	}//end setUp()

	/**
	 * An object whose quality score sits in its metadata.
	 *
	 * @param float $score The score.
	 *
	 * @return array<string, mixed>
	 */
	private static function scored(float $score): array {
		return ['@self' => ['quality' => ['score' => $score]]];
	}//end scored()

	/**
	 * The quality statistics' classify section, as a template declares it.
	 *
	 * @return array<string, mixed>
	 */
	private static function template(): array {
		return [
			'parameters' => [
				['name' => 'goodThreshold', 'type' => 'number', 'default' => 0.8],
				['name' => 'fairThreshold', 'type' => 'number', 'default' => 0.5],
			],
			'sections' => [
				[
					'type' => 'classify',
					'rules' => [
						['label' => 'good', 'condition' => '@self.quality.score >= $goodThreshold'],
						['label' => 'fair', 'condition' => '@self.quality.score >= $fairThreshold'],
						['label' => 'poor', 'condition' => '@self.quality.score IS NOT NULL'],
					],
					'otherwise' => 'unscored',
				],
			],
		];
	}//end template()

	public function testAParameterOperandComparesAsTheBoundValue(): void {
		$condition = (new ReportCondition(condition: '@self.quality.score >= $good'))->withParameters(values: ['good' => 0.9]);

		self::assertTrue($condition->matches(row: self::scored(score: 0.95), today: $this->today));
		self::assertTrue($condition->matches(row: self::scored(score: 0.9), today: $this->today));
		self::assertFalse($condition->matches(row: self::scored(score: 0.85), today: $this->today));
	}//end testAParameterOperandComparesAsTheBoundValue()

	public function testAParameterIsNotAFieldTheConditionReads(): void {
		$condition = new ReportCondition(condition: 'score >= $good AND score < $fair');

		self::assertSame(['score'], $condition->fields());
		$tokens = [['name', 'score'], ['op', '>='], ['name', '$good'], ['name', '$fair'], ['name', '$good']];
		self::assertSame(['good', 'fair'], (new ReportConditionParameters())->names(tokens: $tokens));
	}//end testAParameterIsNotAFieldTheConditionReads()

	public function testBindingRefusesAParameterWithoutAValue(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('$good');

		(new ReportCondition(condition: 'score >= $good'))->withParameters(values: ['fair' => 0.5]);
	}//end testBindingRefusesAParameterWithoutAValue()

	public function testAnUnboundParameterIsRefusedWhenEvaluated(): void {
		$this->expectException(InvalidArgumentException::class);

		(new ReportCondition(condition: 'score >= $good'))->matches(row: ['score' => 1], today: $this->today);
	}//end testAnUnboundParameterIsRefusedWhenEvaluated()

	public function testAValueIsNeverReadAsConditionText(): void {
		$condition = (new ReportCondition(condition: 'name = $label'))->withParameters(values: ['label' => "x' OR name IS NOT NULL OR name = 'y"]);

		self::assertFalse($condition->matches(row: ['name' => 'other'], today: $this->today));
	}//end testAValueIsNeverReadAsConditionText()

	public function testTheSchemaThresholdsDecideTheClassifyBuckets(): void {
		$bound = (new ReportParameters())->bind(template: self::template(), values: ['goodThreshold' => 0.9, 'fairThreshold' => 0.6]);
		$classifier = new ReportClassifier(section: $bound['sections'][0]);

		self::assertSame('good', $classifier->labelOf(row: self::scored(score: 0.95), today: $this->today));
		self::assertSame('fair', $classifier->labelOf(row: self::scored(score: 0.85), today: $this->today));
		self::assertSame('poor', $classifier->labelOf(row: self::scored(score: 0.2), today: $this->today));
		self::assertSame('unscored', $classifier->labelOf(row: ['@self' => ['quality' => []]], today: $this->today));
	}//end testTheSchemaThresholdsDecideTheClassifyBuckets()

	public function testTheDefaultsApplyWhenNoThresholdIsGiven(): void {
		$bound = (new ReportParameters())->bind(template: self::template(), values: []);
		$classifier = new ReportClassifier(section: $bound['sections'][0]);

		self::assertSame('good', $classifier->labelOf(row: self::scored(score: 0.8), today: $this->today));
		self::assertSame('fair', $classifier->labelOf(row: self::scored(score: 0.5), today: $this->today));
		self::assertSame('poor', $classifier->labelOf(row: self::scored(score: 0.49), today: $this->today));
	}//end testTheDefaultsApplyWhenNoThresholdIsGiven()

	public function testAClassifySectionWithAParameterPassesTheConfigCheckBeforeBinding(): void {
		$classifier = new ReportClassifier(section: self::template()['sections'][0]);

		self::assertSame(['good', 'fair', 'poor', 'unscored'], $classifier->labels());
	}//end testAClassifySectionWithAParameterPassesTheConfigCheckBeforeBinding()
}//end class
