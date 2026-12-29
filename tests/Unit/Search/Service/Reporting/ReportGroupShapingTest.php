<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ReportGroupShaping directly: a section with `rollUp` is rolled up along its
 * tree and skips the vocabulary rows, any other section goes through the
 * vocabulary rows, an engine without a roll-up refuses a `rollUp` section,
 * and a section that counts an object under several values gets the note.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupedExtras;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupShaping;
use OCA\OpenRegister\Search\Service\Reporting\ReportMultiValueGroups;
use OCA\OpenRegister\Search\Service\Reporting\ReportRollUpSection;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Service\Aggregation\AggregationRunnerInterface;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Search\Service\Reporting\ReportGroupShaping
 * @uses   \OCA\OpenRegister\Search\Service\Reporting\ReportGroupedExtras
 * @uses   \OCA\OpenRegister\Search\Service\Reporting\ReportMultiValueGroups
 * @uses   \OCA\OpenRegister\Search\Service\Reporting\ReportRollUpSection
 * @uses   \OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource
 */
final class ReportGroupShapingTest extends TestCase {

	private const GROUPS = [['key' => 'a', 'count' => 2], ['key' => 'b', 'count' => 1]];

	private static function source(): ReportSectionSource {
		return new ReportSectionSource(['dataSource' => ['register' => 'crm', 'schema' => 'lead']], []);
	}

	/**
	 * Multi-value detection over a schema with these property types.
	 *
	 * @param array<string, array<string, mixed>> $properties The schema's properties.
	 */
	private function multiValue(array $properties): ReportMultiValueGroups {
		$schema = $this->createMock(Schema::class);
		$schema->method('getProperties')->willReturn($properties);
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->method('findSchema')->willReturn($schema);

		return new ReportMultiValueGroups(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)));
	}

	private static function shape(array $section): array {
		return ['source' => self::source(), 'section' => $section, 'data' => ['groups' => self::GROUPS, 'total' => 3]];
	}

	public function testWithoutExtrasTheDataIsReturnedUnchanged(): void {
		$data = (new ReportGroupShaping())->apply(self::shape(['type' => 'grouped', 'groupBy' => 'status']));

		$this->assertSame(['groups' => self::GROUPS, 'total' => 3], $data);
	}

	public function testARollUpSectionIsRolledUpAlongItsTree(): void {
		$rolled  = [['key' => 'root', 'count' => 3, 'level' => 0]];
		$rollUps = $this->createMock(ReportRollUpSection::class);
		$rollUps->expects($this->once())
			->method('rows')
			->with($this->callback(static fn (array $request): bool => $request['groups'] === self::GROUPS
				&& $request['rollUp']['key'] === 'parent'
				&& $request['source']->schema === 'lead'))
			->willReturn($rolled);

		$shaping = new ReportGroupShaping(new ReportGroupedExtras(rollUps: $rollUps));
		$data    = $shaping->apply(self::shape(['type' => 'grouped', 'groupBy' => 'unit', 'rollUp' => ['key' => 'parent']]));

		$this->assertSame($rolled, $data['groups']);
		$this->assertSame(3, $data['total']);
	}

	public function testARollUpSectionIsRefusedWhenTheEngineCannotRollUp(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('This report engine cannot roll a section up along a tree');

		(new ReportGroupShaping())->apply(self::shape(['type' => 'grouped', 'groupBy' => 'unit', 'rollUp' => ['key' => 'parent']]));
	}

	public function testASectionThatGroupsOnAnArrayFieldGetsTheMultiValueNote(): void {
		$shaping = new ReportGroupShaping(new ReportGroupedExtras(multiValue: $this->multiValue(['tags' => ['type' => 'array']])));
		$data    = $shaping->apply(self::shape(['type' => 'grouped', 'groupBy' => 'tags']));

		$this->assertSame(ReportMultiValueGroups::NOTE, $data['note']);
		$this->assertSame(self::GROUPS, $data['groups']);
	}

	public function testASectionThatGroupsOnASingleValueFieldGetsNoNote(): void {
		$shaping = new ReportGroupShaping(new ReportGroupedExtras(multiValue: $this->multiValue(['status' => ['type' => 'string']])));
		$data    = $shaping->apply(self::shape(['type' => 'grouped', 'groupBy' => 'status']));

		$this->assertArrayNotHasKey('note', $data);
	}

	public function testARolledUpSectionStillGetsTheMultiValueNote(): void {
		$rollUps = $this->createMock(ReportRollUpSection::class);
		$rollUps->method('rows')->willReturn([]);
		$extras  = new ReportGroupedExtras(multiValue: $this->multiValue(['units' => ['type' => 'array']]), rollUps: $rollUps);

		$data = (new ReportGroupShaping($extras))->apply(self::shape(['type' => 'grouped', 'groupBy' => 'units', 'rollUp' => ['key' => 'parent']]));

		$this->assertSame([], $data['groups']);
		$this->assertSame(ReportMultiValueGroups::NOTE, $data['note']);
	}
}//end class
