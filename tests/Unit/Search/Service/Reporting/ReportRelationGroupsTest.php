<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ReportRelationGroups directly: which `groupBy` is a relation path, the
 * count per related value with keys sorted and `unknown` last, empty and
 * non-scalar values under `unknown`, booleans as `true`/`false`, the period
 * filter and the relation path passed to the reader, and a metric other than
 * count refused before anything is read.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Generator;
use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\Reporting\ReportRelationGroups;
use OCA\OpenRegister\Search\Service\Reporting\ReportRelationPaths;
use OCA\OpenRegister\Search\Service\Reporting\ReportRelationSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Search\Service\Reporting\ReportRelationGroups
 * @uses   \OCA\OpenRegister\Search\Service\Reporting\ReportRelationPaths
 * @uses   \OCA\OpenRegister\Search\Service\Reporting\ReportRelationSource
 * @uses   \OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource
 */
final class ReportRelationGroupsTest extends TestCase {

	private const PATH = 'owner.team';

	/** @var array<string, mixed> What the reader and the paths were asked for. */
	private array $asked = [];

	/**
	 * Relation groups whose filled rows carry these values under the relation path.
	 *
	 * @param list<mixed> $values One related value per row.
	 */
	private function relationGroups(array $values): ReportRelationGroups {
		$register = $this->createMock(Register::class);
		$schema   = $this->createMock(Schema::class);

		$reader = $this->createMock(ReportRowReader::class);
		$reader->method('pair')->willReturnCallback(function (string $registerRef, string $schemaRef) use ($register, $schema): array {
			$this->asked['pair'] = [$registerRef, $schemaRef];
			return [$register, $schema];
		});
		$reader->method('rows')->willReturnCallback(function (Register $r, Schema $s, array $filter, array $fields) use ($values): Generator {
			$this->asked['filter'] = $filter;
			$this->asked['fields'] = $fields;
			foreach (array_keys($values) as $index) {
				yield ['id' => $index];
			}
		});

		$paths = $this->createMock(ReportRelationPaths::class);
		$paths->method('sourceFields')->willReturnCallback(function (array $fields): array {
			$this->asked['sourceFields'] = $fields;
			return ['owner'];
		});
		$paths->method('fill')->willReturnCallback(function (ReportRelationSource $source, array $rows) use ($values): array {
			$this->asked['fillRows'] = count($rows);
			return array_map(static fn (array $row): array => $row + [self::PATH => $values[$row['id']]], $rows);
		});

		return new ReportRelationGroups($reader, $paths);
	}

	private static function source(): ReportSectionSource {
		return new ReportSectionSource(['dataSource' => ['register' => 'crm', 'schema' => 'lead']], []);
	}

	/**
	 * @param array<string, mixed> $section
	 */
	private static function call(array $section=[]): array {
		return ['section' => $section + ['groupBy' => self::PATH], 'filter' => ['created' => ['gte' => '2026-01-01']]];
	}

	public function testOnlyADottedFieldOutsideTheMetadataIsARelationPath(): void {
		$this->assertTrue(ReportRelationGroups::groupsBy('owner.team'));
		$this->assertFalse(ReportRelationGroups::groupsBy('status'));
		$this->assertFalse(ReportRelationGroups::groupsBy('@self.owner'));
		$this->assertFalse(ReportRelationGroups::groupsBy('_owner.team'));
		$this->assertFalse(ReportRelationGroups::groupsBy('owner.'));
	}

	public function testItCountsPerRelatedValueSortedWithUnknownLast(): void {
		$groups = $this->relationGroups(['sales', 'support', null, 'sales', '', ['x'], 'admin'])->groups(self::source(), self::call());

		$this->assertSame(
			[
				['key' => 'admin', 'value' => 1],
				['key' => 'sales', 'value' => 2],
				['key' => 'support', 'value' => 1],
				['key' => ReportRelationGroups::UNKNOWN, 'value' => 3],
			],
			$groups
		);
	}

	public function testBooleansAndNumbersHaveTheirOwnGroups(): void {
		$groups = $this->relationGroups([true, false, true, 3, 3.5])->groups(self::source(), self::call());

		$this->assertSame(
			[
				['key' => '3', 'value' => 1],
				['key' => '3.5', 'value' => 1],
				['key' => 'false', 'value' => 1],
				['key' => 'true', 'value' => 2],
			],
			$groups
		);
	}

	public function testItReadsTheSourceWithThePeriodFilterAndTheRelationPath(): void {
		$this->relationGroups(['sales'])->groups(self::source(), self::call());

		$this->assertSame(['crm', 'lead'], $this->asked['pair']);
		$this->assertSame(['created' => ['gte' => '2026-01-01']], $this->asked['filter']);
		$this->assertSame([self::PATH], $this->asked['sourceFields']);
		$this->assertSame(['owner'], $this->asked['fields']);
		$this->assertSame(1, $this->asked['fillRows']);
	}

	public function testNoRowsGiveNoGroups(): void {
		$this->assertSame([], $this->relationGroups([])->groups(self::source(), self::call(['metric' => 'count'])));
	}

	public function testAMetricOtherThanCountIsRefusedBeforeAnythingIsRead(): void {
		$groups = $this->relationGroups(['sales']);
		try {
			$groups->groups(self::source(), self::call(['metric' => 'sum', 'field' => 'amount']));
			$this->fail('a relation-grouped sum was accepted');
		} catch (InvalidArgumentException $refused) {
			$this->assertSame('A section grouped by a relation path counts objects; its metric must be "count"', $refused->getMessage());
		}

		$this->assertSame([], $this->asked);
	}
}//end class
