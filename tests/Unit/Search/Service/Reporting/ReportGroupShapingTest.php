<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A grouped section's counted data is rolled up along its tree when it
 * declares `rollUp`, else gets its vocabulary rows, and a section that counts
 * an object under several values carries a note.
 *
 * @spec openspec/changes/report-hierarchy-rollup/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-may-roll-up-along-a-parent-relation
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\VocabularyLabelsInterface;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupedExtras;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupShaping;
use OCA\OpenRegister\Search\Service\Reporting\ReportMultiValueGroups;
use OCA\OpenRegister\Search\Service\Reporting\ReportRollUpSection;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportVocabularyRows;
use OCA\OpenRegister\Kernel\Contracts\Core\AggregationRunnerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportGroupShaping::class)]
#[UsesClass(ReportGroupedExtras::class)]
#[UsesClass(ReportMultiValueGroups::class)]
#[UsesClass(ReportRollUpSection::class)]
#[UsesClass(ReportSectionSource::class)]
#[UsesClass(ReportVocabularyRows::class)]
#[UsesClass(AggregationControllerServices::class)]
#[UsesClass(Schema::class)]
final class ReportGroupShapingTest extends TestCase {

	private static function source(): ReportSectionSource {
		return new ReportSectionSource(['dataSource' => ['register' => 'publications', 'schema' => 'document']], []);
	}//end source()

	/**
	 * A shape as the generator hands it over.
	 *
	 * @param array<string, mixed> $section The section definition.
	 * @param array<string, mixed> $data    The counted data.
	 *
	 * @return array<string, mixed>
	 */
	private static function shape(array $section, array $data): array {
		return ['source' => self::source(), 'section' => $section, 'data' => $data];
	}//end shape()

	private function multiValue(string $groupByType): ReportMultiValueGroups {
		$schema = new Schema();
		$schema->setProperties(['themes' => ['type' => $groupByType]]);
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->method('findSchema')->willReturn($schema);

		return new ReportMultiValueGroups(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)));
	}//end multiValue()

	public function testASectionWithoutExtrasKeepsItsData(): void {
		$data = ['groups' => [['key' => 'open', 'value' => 3]]];

		$this->assertSame($data, (new ReportGroupShaping())->apply(self::shape(['type' => 'grouped', 'groupBy' => 'status'], $data)));
	}

	public function testASectionNamingAVocabularyListsEveryValueLabelled(): void {
		$vocabularies = $this->createMock(VocabularyLabelsInterface::class);
		$vocabularies->expects($this->once())->method('labels')
			->with('document', 'status', '')
			->willReturn(['open' => 'Open', 'closed' => 'Closed']);
		$shaping = new ReportGroupShaping(new ReportGroupedExtras(vocabulary: new ReportVocabularyRows($vocabularies)));

		$data = $shaping->apply(self::shape(
			['type' => 'grouped', 'groupBy' => 'status', 'vocabulary' => true],
			['groups' => [['key' => 'open', 'value' => 3]]]
		));

		$this->assertSame(
			[['key' => 'open', 'value' => 3, 'label' => 'Open'], ['key' => 'closed', 'value' => 0, 'label' => 'Closed']],
			$data['groups']
		);
	}

	public function testARollUpSectionGetsItsGroupsRolledUpAndSkipsTheVocabulary(): void {
		$rollUp = ['key' => 'code', 'parent' => 'up'];
		$source = self::source();
		$rollUps = $this->createMock(ReportRollUpSection::class);
		$rollUps->expects($this->once())->method('rows')
			->with(['source' => $source, 'rollUp' => $rollUp, 'groups' => [['key' => '11', 'value' => 2]]])
			->willReturn([['key' => '1', 'label' => 'One', 'level' => 0, 'value' => 2.0]]);
		$vocabularies = $this->createMock(VocabularyLabelsInterface::class);
		$vocabularies->expects($this->never())->method('labels');
		$shaping = new ReportGroupShaping(new ReportGroupedExtras(vocabulary: new ReportVocabularyRows($vocabularies), rollUps: $rollUps));

		$data = $shaping->apply(
			[
				'source'  => $source,
				'section' => ['groupBy' => 'code', 'vocabulary' => true, 'rollUp' => $rollUp],
				'data'    => ['groups' => [['key' => '11', 'value' => 2]], 'title' => 'Costs'],
			]
		);

		$this->assertSame([['key' => '1', 'label' => 'One', 'level' => 0, 'value' => 2.0]], $data['groups']);
		$this->assertSame('Costs', $data['title']);
	}

	public function testARollUpSectionWithoutGroupsRollsUpNoGroups(): void {
		$rollUps = $this->createMock(ReportRollUpSection::class);
		$rollUps->expects($this->once())->method('rows')
			->with($this->callback(static fn (array $request): bool => $request['groups'] === []))
			->willReturn([]);

		$data = (new ReportGroupShaping(new ReportGroupedExtras(rollUps: $rollUps)))->apply(self::shape(['rollUp' => ['key' => 'code']], []));

		$this->assertSame(['groups' => []], $data);
	}

	public function testARollUpWithoutAReaderIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('cannot roll a section up along a tree');

		(new ReportGroupShaping())->apply(self::shape(['rollUp' => ['key' => 'code']], ['groups' => []]));
	}

	public function testAMalformedRollUpIsRefusedBeforeAnythingIsRead(): void {
		$rollUps = $this->createMock(ReportRollUpSection::class);
		$rollUps->expects($this->never())->method('rows');
		$shaping = new ReportGroupShaping(new ReportGroupedExtras(rollUps: $rollUps));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('naming the node property `key`');

		$shaping->apply(self::shape(['rollUp' => ['parent' => 'up']], ['groups' => []]));
	}

	public function testARollUpCannotBeCombinedWithAMinimumGroupSize(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('cannot also have `columnBy` or `minGroupSize`');

		(new ReportGroupShaping(new ReportGroupedExtras(rollUps: $this->createMock(ReportRollUpSection::class))))
			->apply(self::shape(['rollUp' => ['key' => 'code'], 'minGroupSize' => 5], ['groups' => []]));
	}

	public function testASectionCountingAnObjectUnderSeveralValuesCarriesTheNote(): void {
		$shaping = new ReportGroupShaping(new ReportGroupedExtras(multiValue: $this->multiValue('array')));

		$data = $shaping->apply(self::shape(['type' => 'grouped', 'groupBy' => 'themes'], ['groups' => [['key' => 'a', 'value' => 1]]]));

		$this->assertSame(ReportMultiValueGroups::NOTE, $data['note']);
		$this->assertSame([['key' => 'a', 'value' => 1]], $data['groups']);
	}

	public function testASectionGroupedOnASingleValueCarriesNoNote(): void {
		$shaping = new ReportGroupShaping(new ReportGroupedExtras(multiValue: $this->multiValue('string')));

		$data = $shaping->apply(self::shape(['type' => 'grouped', 'groupBy' => 'themes'], ['groups' => []]));

		$this->assertArrayNotHasKey('note', $data);
	}
}
