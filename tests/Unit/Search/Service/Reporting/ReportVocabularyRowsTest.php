<?php

/**
 * A grouped report section that names a vocabulary lists every value of it.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Search\Service\Reporting\HtmlReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupShaping;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupedExtras;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportVocabularyRows;
use OCA\OpenRegister\Kernel\Contracts\Core\AggregationRunnerInterface;
use OCA\OpenRegister\Service\Vocabulary\CodedOptionsBuilderInterface;
use OCA\OpenRegister\Service\Vocabulary\CodedPropertyDeclaration;
use OCA\OpenRegister\Service\Vocabulary\DeclarationLookup;
use OCA\OpenRegister\Service\Vocabulary\VocabularyDeclarationResolverInterface;
use OCA\OpenRegister\Service\Vocabulary\VocabularyLabels;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportVocabularyRows::class)]
#[CoversClass(VocabularyLabels::class)]
#[UsesClass(AggregationControllerServices::class)]
#[UsesClass(HtmlReportWriter::class)]
#[UsesClass(ReportPeriod::class)]
#[UsesClass(ReportSectionQuery::class)]
#[UsesClass(ReportSectionSource::class)]
#[UsesClass(CodedPropertyDeclaration::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportGroupShaping::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportGroupedExtras::class)]
final class ReportVocabularyRowsTest extends TestCase {

	/** @var list<DeclarationLookup> */
	private array $lookups = [];

	/**
	 * Seventeen categories `c01` to `c17`, labelled `Category 1` to `Category 17`.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function seventeen(): array {
		$options = [];
		for ($i = 1; $i <= 17; $i++) {
			$options[] = ['value' => sprintf('c%02d', $i), 'label' => 'Category ' . $i, 'notation' => null];
		}

		return $options;
	}//end seventeen()

	private function vocabulary(array $options, bool $resolves = true): ReportVocabularyRows {
		$this->lookups = [];
		$declarations = $this->createMock(VocabularyDeclarationResolverInterface::class);
		$declarations->method('resolveDeclaration')->willReturnCallback(function (DeclarationLookup $lookup) use ($resolves): ?CodedPropertyDeclaration {
			$this->lookups[] = $lookup;
			return $resolves === true ? new CodedPropertyDeclaration('https://example.org/scheme/categories') : null;
		});
		$builder = $this->createMock(CodedOptionsBuilderInterface::class);
		$builder->method('options')->willReturn($options);

		return new ReportVocabularyRows(new VocabularyLabels($declarations, $builder));
	}//end vocabulary()

	/**
	 * A section's data as the generator resolves it: counted, then given its vocabulary rows.
	 */
	private function resolve(array $groups, ReportVocabularyRows $vocabulary, array $section): array {
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->method('runAdhocByRef')->willReturnCallback(static fn (string $register, string $schema, AggregationQuery $query): array => ['groups' => $groups]);
		$query = new ReportSectionQuery(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)));

		return $vocabulary->apply(self::source(), $section, $query->data(self::source(), $section, self::period()));
	}//end resolve()

	private static function source(): ReportSectionSource {
		return new ReportSectionSource(['dataSource' => ['register' => 'publications', 'schema' => 'document']], []);
	}//end source()

	private static function period(): ReportPeriod {
		return new ReportPeriod('2026-01-01', '2026-12-31');
	}//end period()

	public function testEveryVocabularyValueIsARowWithItsLabelAndZeroWhereNothingMatched(): void {
		$counted = [
			['key' => 'c02', 'value' => 4],
			['key' => 'c05', 'value' => 1],
			['key' => 'c09', 'value' => 7],
			['key' => 'c11', 'value' => 2],
			['key' => 'c17', 'value' => 3],
		];
		$section = ['key' => 'perCategory', 'type' => 'grouped', 'groupBy' => 'category', 'vocabulary' => true];

		$groups = $this->resolve($counted, $this->vocabulary(self::seventeen()), $section)['groups'];

		$this->assertCount(17, $groups);
		$this->assertCount(12, array_filter($groups, static fn (array $group): bool => $group['value'] === 0));
		$this->assertSame(['key' => 'c01', 'value' => 0, 'label' => 'Category 1'], $groups[0]);
		$this->assertSame(['key' => 'c09', 'value' => 7, 'label' => 'Category 9'], $groups[8]);
		$this->assertSame(array_map(static fn (int $i): string => sprintf('c%02d', $i), range(1, 17)), array_column($groups, 'key'));
		$this->assertSame(['document', 'category', ''], [$this->lookups[0]->schemaRef, $this->lookups[0]->property, $this->lookups[0]->schemeUri]);
	}//end testEveryVocabularyValueIsARowWithItsLabelAndZeroWhereNothingMatched()

	public function testASchemeUriNamesTheVocabularyAndAValueOutsideItFollowsUnderItsOwnKey(): void {
		$section = ['type' => 'grouped', 'groupBy' => 'category', 'vocabulary' => 'https://example.org/scheme/categories'];
		$options = [['value' => 'a', 'label' => 'Alpha'], ['value' => 'b', 'label' => 'Beta']];

		$groups = $this->resolve([['key' => 'x', 'value' => 2], ['key' => 'b', 'value' => 1]], $this->vocabulary($options), $section)['groups'];

		$this->assertSame(
			[
				['key' => 'a', 'value' => 0, 'label' => 'Alpha'],
				['key' => 'b', 'value' => 1, 'label' => 'Beta'],
				['key' => 'x', 'value' => 2, 'label' => 'x'],
			],
			$groups
		);
		$this->assertSame(['', '', 'https://example.org/scheme/categories'], [$this->lookups[0]->schemaRef, $this->lookups[0]->property, $this->lookups[0]->schemeUri]);
	}//end testASchemeUriNamesTheVocabularyAndAValueOutsideItFollowsUnderItsOwnKey()

	public function testASectionWithoutAVocabularyKeepsItsGroupsUnlabelled(): void {
		$groups = $this->resolve([['key' => 'b', 'value' => 1]], $this->vocabulary(self::seventeen()), ['type' => 'grouped', 'groupBy' => 'category', 'vocabulary' => false])['groups'];

		$this->assertSame([['key' => 'b', 'value' => 1]], $groups);
		$this->assertSame([], $this->lookups);
	}//end testASectionWithoutAVocabularyKeepsItsGroupsUnlabelled()

	public function testAVocabularyThatCannotBeReadIsRefusedNamingTheSection(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Section "perCategory" names a vocabulary that cannot be read');

		$this->resolve([], $this->vocabulary([], false), ['key' => 'perCategory', 'type' => 'grouped', 'groupBy' => 'category', 'vocabulary' => true]);
	}//end testAVocabularyThatCannotBeReadIsRefusedNamingTheSection()

	public function testAVocabularySectionIsCutAfterItsRowsAreInSoACutValueDoesNotReturnAsZero(): void {
		$counted = [
			['key' => 'c02', 'value' => 4],
			['key' => 'c05', 'value' => 1],
			['key' => 'c09', 'value' => 7],
		];
		$section = ['key' => 'perCategory', 'type' => 'grouped', 'groupBy' => 'category', 'vocabulary' => true, 'limit' => 2];
		$shaping = new ReportGroupShaping(new ReportGroupedExtras(vocabulary: $this->vocabulary(self::seventeen())));

		$this->assertSame(
			['key' => 'perCategory', 'type' => 'grouped', 'groupBy' => 'category', 'vocabulary' => true],
			$shaping->countedSection($section)
		);
		$data = $this->resolveShaped($counted, $shaping, $section);

		$this->assertSame(
			[
				['key' => 'c09', 'value' => 7, 'label' => 'Category 9'],
				['key' => 'c02', 'value' => 4, 'label' => 'Category 2'],
				['key' => 'other', 'value' => 1, 'other' => true],
			],
			$data['groups']
		);
	}//end testAVocabularySectionIsCutAfterItsRowsAreInSoACutValueDoesNotReturnAsZero()

	public function testACurrentValueSectionWithAVocabularyKeepsItsSummedRestRow(): void {
		$counted = ['data' => ['groups' => [
			['key' => 'c02', 'value' => 4],
			['key' => 'c05', 'value' => 1],
			['key' => 'c09', 'value' => 7],
		]]];
		$section = ['type' => 'grouped', 'groupBy' => 'category', 'vocabulary' => true, 'metric' => 'avg', 'currentValue' => ['field' => 'x'], 'limit' => 1];
		$shaping = new ReportGroupShaping(new ReportGroupedExtras(vocabulary: $this->vocabulary(self::seventeen())));

		$groups = $shaping->apply(['source' => self::source(), 'section' => $section] + $counted)['groups'];

		// The counts are summed although the section names an average: a currentValue section always counts.
		$this->assertSame(
			[['key' => 'c09', 'value' => 7, 'label' => 'Category 9'], ['key' => 'other', 'value' => 5, 'other' => true]],
			$groups
		);
	}//end testACurrentValueSectionWithAVocabularyKeepsItsSummedRestRow()

	public function testASectionWithoutAVocabularyIsCountedWithItsOrderingOptions(): void {
		$section = ['type' => 'grouped', 'groupBy' => 'category', 'limit' => 2];
		$shaping = new ReportGroupShaping(new ReportGroupedExtras(vocabulary: $this->vocabulary(self::seventeen())));

		$this->assertSame($section, $shaping->countedSection($section));
		$this->assertSame($section + ['vocabulary' => 'x'], (new ReportGroupShaping())->countedSection($section + ['vocabulary' => 'x']));
	}//end testASectionWithoutAVocabularyIsCountedWithItsOrderingOptions()

	/**
	 * A section's data as the generator resolves it with a shaping: counted without its ordering options, then shaped.
	 */
	private function resolveShaped(array $groups, ReportGroupShaping $shaping, array $section): array {
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->method('runAdhocByRef')->willReturnCallback(static fn (string $register, string $schema, AggregationQuery $query): array => ['groups' => $groups]);
		$query = new ReportSectionQuery(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)));
		$data = $query->data(self::source(), $shaping->countedSection($section), self::period());

		return $shaping->apply(['source' => self::source(), 'section' => $section, 'data' => $data]);
	}//end resolveShaped()

	public function testTheHtmlTableShowsTheLabelOfALabelledGroup(): void {
		$html = (new HtmlReportWriter())->write(
			['titel' => 'Per category'],
			[['widget' => ['title' => 'Per category', 'type' => 'table'], 'data' => ['groups' => [['key' => 'c01', 'value' => 0, 'label' => 'Category 1']]]]]
		);

		$this->assertStringContainsString('<td>Category 1</td>', $html);
		$this->assertStringNotContainsString('<td>c01</td>', $html);
	}//end testTheHtmlTableShowsTheLabelOfALabelledGroup()
}//end class
