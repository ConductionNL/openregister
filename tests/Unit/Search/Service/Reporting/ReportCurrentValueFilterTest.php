<?php

/**
 * ReportCurrentValueFilter: a row counts only when it meets the related object's current value.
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
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\Reporting\ReportCurrentValueFilter;
use OCA\OpenRegister\Search\Service\Reporting\ReportCurrentValueRule;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\TestCase;

final class ReportCurrentValueFilterTest extends TestCase {
	private const RULE = [
		'schema' => 'lesson',
		'match' => ['lessonSlug' => 'slug', 'locale' => 'locale'],
		'compare' => ['field' => 'lessonVersion', 'relatedField' => 'version', 'operator' => '>='],
	];

	/**
	 * A filter over fixed completions and lessons.
	 *
	 * @param list<array<string, mixed>> $completions The section's rows.
	 * @param list<array<string, mixed>> $lessons     The related objects.
	 */
	private function filter(array $completions, array $lessons): ReportCurrentValueFilter {
		$register = new Register();
		$register->setId(1);
		$completionSchema = new Schema();
		$completionSchema->setId(10);
		$lessonSchema = new Schema();
		$lessonSchema->setId(20);

		$reader = $this->createMock(ReportRowReader::class);
		$reader->method('pair')->willReturnCallback(
			static fn (string $registerRef, string $schemaRef): array => [$register, ($schemaRef === 'lesson') ? $lessonSchema : $completionSchema]
		);
		$reader->method('rows')->willReturnCallback(
			static function (Register $register, Schema $schema) use ($completions, $lessons): \Generator {
				yield from (($schema->getId() === 20) ? $lessons : $completions);
			}
		);

		return new ReportCurrentValueFilter($reader);
	}//end filter()

	private static function rule(array $declaration): ReportCurrentValueRule {
		return new ReportCurrentValueRule($declaration, ['section' => [], 'filter' => []]);
	}//end rule()

	private static function source(): ReportSectionSource {
		return new ReportSectionSource(['dataSource' => ['register' => 'learning', 'schema' => 'completion']], []);
	}//end source()

	public function testACompletionOfAnOutdatedLessonVersionIsLeftOut(): void {
		$lessons = [['slug' => 'a', 'locale' => 'nl', 'version' => 3], ['slug' => 'b', 'locale' => 'nl', 'version' => 1]];
		$completions = [
			['lessonSlug' => 'a', 'locale' => 'nl', 'lessonVersion' => 3],
			['lessonSlug' => 'a', 'locale' => 'nl', 'lessonVersion' => 2],
			['lessonSlug' => 'b', 'locale' => 'nl', 'lessonVersion' => 4],
		];

		$rows = $this->filter($completions, $lessons)->rows(self::source(), self::rule(self::RULE));

		$this->assertSame([$completions[0], $completions[2]], $rows);
	}//end testACompletionOfAnOutdatedLessonVersionIsLeftOut()

	public function testACompletionWhoseLessonNoLongerExistsIsLeftOut(): void {
		$lessons = [['slug' => 'a', 'locale' => 'nl', 'version' => 1]];
		$completions = [
			['lessonSlug' => 'gone', 'locale' => 'nl', 'lessonVersion' => 9],
			['lessonSlug' => 'a', 'locale' => 'en', 'lessonVersion' => 9],
		];

		$this->assertSame([], $this->filter($completions, $lessons)->rows(self::source(), self::rule(self::RULE)));
	}//end testACompletionWhoseLessonNoLongerExistsIsLeftOut()

	public function testEqualityKeepsOnlyTheCurrentVersion(): void {
		$rule = self::RULE;
		$rule['compare']['operator'] = '=';
		$lessons = [['slug' => 'a', 'locale' => 'nl', 'version' => 3]];
		$completions = [
			['lessonSlug' => 'a', 'locale' => 'nl', 'lessonVersion' => 3],
			['lessonSlug' => 'a', 'locale' => 'nl', 'lessonVersion' => 4],
		];

		$this->assertSame([$completions[0]], $this->filter($completions, $lessons)->rows(self::source(), self::rule($rule)));
	}//end testEqualityKeepsOnlyTheCurrentVersion()

	public function testAGroupedSectionHasItsGroupFieldCheckedByTheReadGuard(): void {
		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId(10);
		$fieldsRead = [];

		$reader = $this->createMock(ReportRowReader::class);
		$reader->method('pair')->willReturn([$register, $schema]);
		$reader->method('rows')->willReturnCallback(
			static function (Register $register, Schema $schema, array $filter, array $fields) use (&$fieldsRead): \Generator {
				$fieldsRead[] = $fields;
				yield from [];
			}
		);

		$section = ['type' => 'grouped', 'groupBy' => 'userId'];
		(new ReportCurrentValueFilter($reader))->rows(self::source(), new ReportCurrentValueRule(self::RULE, ['section' => $section, 'filter' => []]));

		$this->assertSame(['slug', 'locale', 'version'], $fieldsRead[0]);
		$this->assertSame(['lessonSlug', 'locale', 'lessonVersion', 'userId'], $fieldsRead[1]);
	}//end testAGroupedSectionHasItsGroupFieldCheckedByTheReadGuard()

	public function testATotalSectionReadsOnlyTheMatchAndComparedFields(): void {
		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId(10);
		$fieldsRead = [];

		$reader = $this->createMock(ReportRowReader::class);
		$reader->method('pair')->willReturn([$register, $schema]);
		$reader->method('rows')->willReturnCallback(
			static function (Register $register, Schema $schema, array $filter, array $fields) use (&$fieldsRead): \Generator {
				$fieldsRead[] = $fields;
				yield from [];
			}
		);

		$section = ['type' => 'total', 'groupBy' => 'userId'];
		(new ReportCurrentValueFilter($reader))->rows(self::source(), new ReportCurrentValueRule(self::RULE, ['section' => $section, 'filter' => []]));

		$this->assertSame(['lessonSlug', 'locale', 'lessonVersion'], $fieldsRead[1]);
	}//end testATotalSectionReadsOnlyTheMatchAndComparedFields()

	public function testAMalformedDeclarationIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		self::rule(['schema' => 'lesson']);
	}//end testAMalformedDeclarationIsRefused()

	public function testAnUnknownComparisonIsRefused(): void {
		$rule = self::RULE;
		$rule['compare']['operator'] = '<>';
		$this->expectException(InvalidArgumentException::class);
		self::rule($rule);
	}//end testAnUnknownComparisonIsRefused()
}//end class
