<?php

/**
 * ReportRelationPaths and ReportRelationGroups: a report reads a field of a related object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- typed mock fixtures; the declaration IS the description.

use Generator;
use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Search\Service\Reporting\ReportCondition;
use OCA\OpenRegister\Search\Service\Reporting\ReportDateDifference;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportRelationGroups;
use OCA\OpenRegister\Search\Service\Reporting\ReportRelationRowFilter;
use OCA\OpenRegister\Search\Service\Reporting\ReportRelationPaths;
use OCA\OpenRegister\Search\Service\Reporting\ReportRelationSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ReportRelationPathsTest extends TestCase {
	private Register $register;
	private Schema $source;
	private Schema $related;
	private ReportRowReader&MockObject $reader;

	/** @var array<string, list<array<string, mixed>>> */
	private array $objects = [];

	/** @var list<array{schema: string, filter: array<string, mixed>, fields: list<string>}> */
	private array $reads = [];

	/** @var list<string> */
	private array $unreadable = [];

	/**
	 * Schema ids by slug; a slug outside it is a schema the caller may not see.
	 *
	 * @var array<string, int>
	 */
	private array $schemaIds = ['case-types' => 13, 'people' => 14, 'addresses' => 15, 'elsewhere' => 99];

	protected function setUp(): void {
		$this->register = new Register();
		$this->register->setId(4);
		$this->register->setSchemas([12, 13, 14, 15]);
		$this->source = new Schema();
		$this->source->setId(12);
		$this->source->setSlug('cases');
		$this->source->setProperties(
			[
				'caseType' => ['type' => 'string', 'format' => 'uuid', '$ref' => '#/components/schemas/case-types'],
				'person' => ['type' => 'string', '$ref' => 'people'],
				'title' => ['type' => 'string'],
				'tags' => ['type' => 'array', 'items' => ['type' => 'string', '$ref' => 'tags']],
				'owner' => ['type' => 'string', '$ref' => 'elsewhere'],
				'hidden' => ['type' => 'string', '$ref' => 'secret-types'],
				'address' => ['type' => 'string', 'format' => 'uuid', '$ref' => 15],
			]
		);
		$this->related = new Schema();
		$this->related->setId(13);
		$this->related->setSlug('case-types');

		$this->reader = $this->createMock(ReportRowReader::class);
		$this->reader->method('pair')->willReturnCallback(
			function (string $registerRef, string $schemaRef): array {
				if (ctype_digit($schemaRef) === true && in_array((int)$schemaRef, $this->schemaIds, true) === true) {
					$schemaRef = (string)array_search((int)$schemaRef, $this->schemaIds, true);
				}

				if ($schemaRef === 'cases') {
					return [$this->register, $this->source];
				}

				if (isset($this->schemaIds[$schemaRef]) === false) {
					throw new DoesNotExistException('no schema '.$schemaRef);
				}

				$schema = new Schema();
				$schema->setId($this->schemaIds[$schemaRef]);
				$schema->setSlug($schemaRef);
				return [$this->register, $schema];
			}
		);
		$catalogue = new Register();
		$catalogue->setId(8);
		$this->reader->method('holderElsewhere')->willReturnCallback(
			static fn (Register $register, Schema $schema): ?Register => $schema->getSlug() === 'elsewhere' ? $catalogue : null
		);
		$this->reader->method('rows')->willReturnCallback(
			function (Register $register, Schema $schema, array $filter, array $fields): Generator {
				$this->reads[] = ['schema' => (string)$schema->getSlug(), 'filter' => $filter, 'fields' => $fields, 'register' => $register->getId()];
				if (in_array((string)$schema->getSlug(), $this->unreadable, true) === true) {
					throw new NotAuthorizedException(message: 'no');
				}

				$wanted = ($filter['_ids'] ?? null);
				foreach (($this->objects[(string)$schema->getSlug()] ?? []) as $object) {
					if ($wanted === null || in_array($object['@self']['uuid'], $wanted, true) === true) {
						yield $object;
					}
				}
			}
		);
	}

	private function fill(array $rows, array $fields): array {
		return (new ReportRelationPaths(reader: $this->reader))->fill(source: (new ReportRelationSource(register: $this->register, schema: $this->source))->reading(fields: $fields), rows: $rows);
	}

	private function relationGroups(): ReportRelationGroups {
		return new ReportRelationGroups(reader: $this->reader, paths: new ReportRelationPaths(reader: $this->reader));
	}

	private static function object(string $uuid, array $data): array {
		return $data + ['@self' => ['uuid' => $uuid]];
	}

	public function testSplitTellsAPathFromAPlainFieldOrMetadata(): void {
		self::assertSame(['relation' => 'caseType', 'field' => 'normDays'], ReportRelationPaths::split(field: 'caseType.normDays'));
		self::assertSame(['relation' => 'person', 'field' => 'address.city'], ReportRelationPaths::split(field: 'person.address.city'));
		self::assertNull(ReportRelationPaths::split(field: 'title'));
		self::assertNull(ReportRelationPaths::split(field: '@self.created'));
		self::assertNull(ReportRelationPaths::split(field: '_created'));
		self::assertNull(ReportRelationPaths::split(field: '.x'));
		self::assertNull(ReportRelationPaths::split(field: 'x.'));
		self::assertSame(['caseType', 'title'], (new ReportRelationPaths(reader: $this->reader))->sourceFields(fields: ['caseType.normDays', 'title', 'caseType.name']));
	}

	public function testEachCaseIsJudgedAgainstItsOwnCaseTypesNorm(): void {
		$this->objects['case-types'] = [
			self::object(uuid: 'ct-short', data: ['normDays' => 5]),
			self::object(uuid: 'ct-long', data: ['normDays' => 30]),
		];
		$rows = [
			['caseType' => 'ct-short', 'days' => 10],
			['caseType' => 'ct-long', 'days' => 10],
			['caseType' => ['id' => 'ct-short'], 'days' => 3],
		];

		$filled = $this->fill(rows: $rows, fields: ['caseType.normDays', 'days']);

		self::assertSame([5, 30, 5], array_column($filled, 'caseType.normDays'));
		$late = new ReportCondition('days > caseType.normDays');
		$today = new \DateTimeImmutable('2026-12-26');
		self::assertSame([true, false, false], array_map(static fn (array $row): bool => $late->matches($row, $today), $filled));
	}

	public function testRelatedObjectsAreReadOnceForTheWholeSection(): void {
		$this->objects['case-types'] = [self::object(uuid: 'ct-1', data: ['normDays' => 5, 'name' => 'A'])];
		$rows = array_fill(0, 40, ['caseType' => 'ct-1']);
		$rows[] = ['caseType' => 'ct-2'];

		$this->fill(rows: $rows, fields: ['caseType.normDays', 'caseType.name']);

		self::assertCount(1, $this->reads);
		self::assertSame('case-types', $this->reads[0]['schema']);
		self::assertSame(['ct-1', 'ct-2'], $this->reads[0]['filter']['_ids']);
		self::assertSame(['normDays', 'name'], $this->reads[0]['fields']);
	}

	public function testARelationWhoseRefIsANumericSchemaIdIsRead(): void {
		$this->objects['addresses'] = [self::object(uuid: 'ad-1', data: ['city' => 'Hoorn'])];

		$filled = $this->fill(rows: [['address' => 'ad-1']], fields: ['address.city']);

		self::assertSame('addresses', $this->reads[0]['schema']);
		self::assertSame(['city'], $this->reads[0]['fields']);
		self::assertSame(['Hoorn'], array_column($filled, 'address.city'));
	}

	public function testAnEmptyMissingOrUnreadableRelationGivesNoValueAndAFalseComparison(): void {
		$this->objects['case-types'] = [self::object(uuid: 'ct-1', data: ['normDays' => 5])];
		$rows = [['caseType' => null, 'days' => 9], ['caseType' => 'gone', 'days' => 9], ['days' => 9]];

		$filled = $this->fill(rows: $rows, fields: ['caseType.normDays']);

		self::assertSame([null, null, null], array_column($filled, 'caseType.normDays'));
		$late = new ReportCondition('days > caseType.normDays');
		foreach ($filled as $row) {
			self::assertFalse($late->matches($row, new \DateTimeImmutable('2026-12-26')));
		}
	}

	public function testARelatedSchemaTheCallerMayNotReadLeaksNothing(): void {
		$this->objects['case-types'] = [self::object(uuid: 'ct-1', data: ['normDays' => 5])];
		$this->unreadable = ['case-types'];

		$filled = $this->fill(rows: [['caseType' => 'ct-1']], fields: ['caseType.normDays']);

		self::assertSame([['caseType' => 'ct-1', 'caseType.normDays' => null]], $filled);
	}

	public function testAPathOverAPropertyThatIsNotARelationIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('"title" is not a relation of this schema');

		$this->fill(rows: [['title' => 'x']], fields: ['title.length']);
	}

	public function testNoRelatedReadWhenNoObjectHoldsARelation(): void {
		$filled = $this->fill(rows: [['caseType' => '']], fields: ['caseType.normDays']);

		self::assertSame([], $this->reads);
		self::assertNull($filled[0]['caseType.normDays']);
	}

	public function testAGroupedSectionCountsPerDepartmentWithUnknownLast(): void {
		$this->objects['cases'] = [
			self::object(uuid: 'r1', data: ['person' => 'p-ann']),
			self::object(uuid: 'r2', data: ['person' => 'p-bob']),
			self::object(uuid: 'r3', data: ['person' => 'p-ann']),
			self::object(uuid: 'r4', data: ['person' => null]),
			self::object(uuid: 'r5', data: ['person' => 'p-secret']),
			self::object(uuid: 'r6', data: ['person' => 'p-cas']),
		];
		$this->objects['people'] = [
			self::object(uuid: 'p-ann', data: ['department' => 'Sales']),
			self::object(uuid: 'p-bob', data: ['department' => 'Finance']),
			self::object(uuid: 'p-cas', data: ['department' => '']),
		];
		$groups = $this->relationGroups();
		$source = new ReportSectionSource(template: ['dataSource' => ['register' => 'zaken', 'schema' => 'cases']], section: []);

		$result = $groups->groups(source: $source, call: ['section' => ['type' => 'grouped', 'groupBy' => 'person.department'], 'filter' => ['status' => 'open']]);

		self::assertSame(
			[['key' => 'Finance', 'value' => 1], ['key' => 'Sales', 'value' => 2], ['key' => 'unknown', 'value' => 3]],
			$result
		);
		self::assertSame(['status' => 'open'], $this->reads[0]['filter']);
		self::assertSame(['person'], $this->reads[0]['fields']);
		self::assertCount(2, $this->reads);
	}

	public function testABooleanRelatedValueGroupsUnderTrueOrFalse(): void {
		$this->objects['cases'] = [
			self::object(uuid: 'r1', data: ['person' => 'p-ann']),
			self::object(uuid: 'r2', data: ['person' => 'p-bob']),
			self::object(uuid: 'r3', data: ['person' => 'p-ann']),
		];
		$this->objects['people'] = [
			self::object(uuid: 'p-ann', data: ['active' => true]),
			self::object(uuid: 'p-bob', data: ['active' => false]),
		];
		$source = new ReportSectionSource(template: ['dataSource' => ['register' => 'zaken', 'schema' => 'cases']], section: []);

		$section = ['type' => 'grouped', 'groupBy' => 'person.active'];
		$result = $this->relationGroups()->groups(source: $source, call: ['section' => $section, 'filter' => []]);

		self::assertSame(expected: [['key' => 'false', 'value' => 1], ['key' => 'true', 'value' => 2]], actual: $result);
	}

	private function ledgerLines(): ReportSectionSource {
		$this->source->setProperties(
			[
				'person' => ['type' => 'string', '$ref' => 'people'],
				'amount' => ['type' => 'number'],
			]
		);
		$this->objects['cases'] = [
			self::object(uuid: 'l1', data: ['person' => 'p-ann', 'amount' => 100.5]),
			self::object(uuid: 'l2', data: ['person' => 'p-bob', 'amount' => 40]),
			self::object(uuid: 'l3', data: ['person' => 'p-ann', 'amount' => 20]),
			self::object(uuid: 'l4', data: ['person' => 'p-ann', 'amount' => 'n/a']),
			self::object(uuid: 'l5', data: ['person' => null, 'amount' => 7]),
			self::object(uuid: 'l6', data: ['person' => 'p-secret', 'amount' => 3]),
		];
		$this->objects['people'] = [
			self::object(uuid: 'p-ann', data: ['department' => 'Sales']),
			self::object(uuid: 'p-bob', data: ['department' => 'Finance']),
		];

		return new ReportSectionSource(template: ['dataSource' => ['register' => 'zaken', 'schema' => 'cases']], section: []);
	}

	public function testASumPerRelatedValueAddsTheOwnFieldWithUnknownLast(): void {
		$source = $this->ledgerLines();

		$section = ['type' => 'grouped', 'groupBy' => 'person.department', 'metric' => 'sum', 'field' => 'amount'];
		$result = $this->relationGroups()->groups(source: $source, call: ['section' => $section, 'filter' => ['periodId' => 'p1']]);

		self::assertSame(
			expected: [['key' => 'Finance', 'value' => 40], ['key' => 'Sales', 'value' => 120.5], ['key' => 'unknown', 'value' => 10]],
			actual: $result
		);
		self::assertSame(expected: ['person', 'amount'], actual: $this->reads[0]['fields']);
		self::assertSame(expected: ['periodId' => 'p1'], actual: $this->reads[0]['filter']);
		self::assertCount(expectedCount: 2, haystack: $this->reads);
	}

	public function testAvgMinAndMaxPerRelatedValueSkipValuesThatAreNoNumber(): void {
		$source = $this->ledgerLines();
		$values = [];
		foreach (['avg', 'min', 'max'] as $metric) {
			$section = ['type' => 'grouped', 'groupBy' => 'person.department', 'metric' => $metric, 'field' => 'amount'];
			$values[$metric] = array_column($this->relationGroups()->groups(source: $source, call: ['section' => $section, 'filter' => []]), 'value', 'key');
		}

		self::assertSame(expected: ['Finance' => 40.0, 'Sales' => 60.25, 'unknown' => 5.0], actual: $values['avg']);
		self::assertSame(expected: ['Finance' => 40, 'Sales' => 20, 'unknown' => 3], actual: $values['min']);
		self::assertSame(expected: ['Finance' => 40, 'Sales' => 100.5, 'unknown' => 7], actual: $values['max']);
	}

	public function testAGroupWithoutANumberHasNoAverageButAZeroSum(): void {
		$source = $this->ledgerLines();
		$this->objects['cases'] = [self::object(uuid: 'l1', data: ['person' => 'p-ann', 'amount' => null])];

		$avg = ['type' => 'grouped', 'groupBy' => 'person.department', 'metric' => 'avg', 'field' => 'amount'];
		$sum = ['metric' => 'sum'] + $avg;

		$groups = $this->relationGroups();

		$averaged = $groups->groups(source: $source, call: ['section' => $avg, 'filter' => []]);

		self::assertSame(expected: [['key' => 'Sales', 'value' => null]], actual: $averaged);
		self::assertSame(expected: [['key' => 'Sales', 'value' => 0]], actual: $groups->groups(source: $source, call: ['section' => $sum, 'filter' => []]));
	}

	public function testASumPerRelatedValueSplitsByAColumnWithRowAndColumnTotals(): void {
		$source = $this->ledgerLines();
		$this->objects['cases'] = [
			self::object(uuid: 'l1', data: ['person' => 'p-ann', 'amount' => 100, 'side' => 'debit']),
			self::object(uuid: 'l2', data: ['person' => 'p-ann', 'amount' => 30, 'side' => 'credit']),
			self::object(uuid: 'l3', data: ['person' => 'p-bob', 'amount' => 40, 'side' => 'credit']),
			self::object(uuid: 'l4', data: ['person' => 'p-ann', 'amount' => 5, 'side' => 'debit']),
			self::object(uuid: 'l5', data: ['person' => 'p-secret', 'amount' => 2, 'side' => 'debit']),
		];
		$section = ['type' => 'grouped', 'groupBy' => 'person.department', 'columnBy' => 'side', 'metric' => 'sum', 'field' => 'amount'];

		$pivot = $this->relationGroups()->pivot(source: $source, call: ['section' => $section, 'filter' => []]);

		self::assertSame(expected: ['Finance', 'Sales', 'unknown'], actual: $pivot['rows']);
		self::assertSame(expected: ['credit', 'debit'], actual: $pivot['columns']);
		self::assertSame(
			expected: [['key' => 'Finance', 'value' => 40], ['key' => 'Sales', 'value' => 135], ['key' => 'unknown', 'value' => 2]],
			actual: $pivot['rowTotals']
		);
		self::assertSame(expected: [['key' => 'credit', 'value' => 70], ['key' => 'debit', 'value' => 107]], actual: $pivot['columnTotals']);
		self::assertEqualsCanonicalizing(
			expected: [
				['row' => 'Sales', 'column' => 'debit', 'value' => 105],
				['row' => 'Sales', 'column' => 'credit', 'value' => 30],
				['row' => 'Finance', 'column' => 'credit', 'value' => 40],
				['row' => 'unknown', 'column' => 'debit', 'value' => 2],
			],
			actual: $pivot['cells']
		);
		self::assertSame(expected: ['person', 'side', 'amount'], actual: $this->reads[0]['fields']);
		self::assertCount(expectedCount: 2, haystack: $this->reads);
	}

	public function testAPivotOverARelationPathPutsTheListedRowsFirst(): void {
		$source = $this->ledgerLines();
		$section = [
			'type' => 'grouped',
			'groupBy' => 'person.department',
			'columnBy' => 'side',
			'rows' => ['Sales', 'Legal'],
		];

		$pivot = $this->relationGroups()->pivot(source: $source, call: ['section' => $section, 'filter' => []]);

		self::assertSame(expected: ['Sales', 'Legal', 'Finance', 'unknown'], actual: $pivot['rows']);
		self::assertSame(expected: [['key' => 'Sales', 'value' => 3], ['key' => 'Legal', 'value' => 0]], actual: array_slice($pivot['rowTotals'], 0, 2));
	}

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function refusedRelationMetrics(): array {
		return [
			'another metric'          => [['metric' => 'count_distinct', 'field' => 'amount']],
			'a sum without a field'   => [['metric' => 'sum']],
			'a sum of an empty field' => [['metric' => 'sum', 'field' => '']],
			'a sum over a relation'   => [['metric' => 'sum', 'field' => 'person.salary']],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('refusedRelationMetrics')]
	public function testARelationSectionWithAnUnsupportedMetricOrFieldIsRefusedBeforeReading(array $metric): void {
		$source = $this->ledgerLines();

		try {
			$this->relationGroups()->groups(source: $source, call: ['section' => ['groupBy' => 'person.department'] + $metric, 'filter' => []]);
			self::fail('The section was not refused');
		} catch (InvalidArgumentException $exception) {
			self::assertStringContainsString(needle: 'relation path', haystack: $exception->getMessage());
		}

		self::assertSame(expected: [], actual: $this->reads);
	}

	public function testADateDifferenceMayReadADateThroughARelation(): void {
		$this->objects['cases'] = [
			self::object(uuid: 'c1', data: ['caseType' => 'ct-1', 'closedAt' => '2026-01-11T00:00:00+00:00']),
			self::object(uuid: 'c2', data: ['caseType' => 'ct-2', 'closedAt' => '2026-01-04T00:00:00+00:00']),
			self::object(uuid: 'c3', data: ['caseType' => null, 'closedAt' => '2026-01-04T00:00:00+00:00']),
		];
		$this->objects['case-types'] = [
			self::object(uuid: 'ct-1', data: ['deadline' => '2026-01-01T00:00:00+00:00']),
			self::object(uuid: 'ct-2', data: ['deadline' => '2026-01-02T00:00:00+00:00']),
		];
		$dates = new ReportDateDifference(reader: $this->reader, paths: new ReportRelationPaths(reader: $this->reader));
		$source = new ReportSectionSource(template: ['dataSource' => ['register' => 'zaken', 'schema' => 'cases']], section: []);

		$average = $dates->average(
			source: $source,
			call: ['filter' => [], 'args' => ['later' => 'closedAt', 'earlier' => 'caseType.deadline', 'unit' => 'days']]
		);

		self::assertEqualsWithDelta(6.0, $average, 0.0001);
		self::assertSame(['closedAt', 'caseType'], $this->reads[0]['fields']);
		self::assertSame(['deadline'], $this->reads[1]['fields']);
	}

	public function testADateDifferenceOverARelationWithoutTheRelationReaderIsRefused(): void {
		$dates = new ReportDateDifference(reader: $this->reader);
		$source = new ReportSectionSource(template: ['dataSource' => ['register' => 'zaken', 'schema' => 'cases']], section: []);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('DATEDIFF over a relation is not available here');
		$dates->average(
			source: $source,
			call: ['filter' => [], 'args' => ['later' => 'closedAt', 'earlier' => 'caseType.deadline', 'unit' => 'days']]
		);
	}

	public function testARelatedSchemaTheCallerMayNotSeeCountsUnderUnknownAndTheRenderGoesOn(): void {
		$this->objects['cases'] = [
			self::object(uuid: 'r1', data: ['hidden' => 'h-1']),
			self::object(uuid: 'r2', data: ['hidden' => null]),
		];
		$source = new ReportSectionSource(template: ['dataSource' => ['register' => 'zaken', 'schema' => 'cases']], section: []);

		$result = $this->relationGroups()->groups(source: $source, call: ['section' => ['groupBy' => 'hidden.name'], 'filter' => []]);

		self::assertSame([['key' => 'unknown', 'value' => 2]], $result);
		self::assertCount(1, $this->reads, 'only the source is read; the hidden schema is never queried');
	}

	public function testARelatedSchemaInAnotherRegisterIsReadInTheRegisterThatHoldsIt(): void {
		$this->objects['elsewhere'] = [self::object(uuid: 'o-1', data: ['name' => 'Bo'])];

		$filled = $this->fill(rows: [['owner' => 'o-1']], fields: ['owner.name']);

		self::assertSame('Bo', $filled[0]['owner.name']);
		self::assertSame([['schema' => 'elsewhere', 'filter' => ['_ids' => ['o-1']], 'fields' => ['name'], 'register' => 8]], $this->reads);
	}

	public function testAnUnreadableObjectInAnotherRegisterMatchesNoRuleAndLeaksNothing(): void {
		$this->objects['elsewhere'] = [self::object(uuid: 'o-1', data: ['name' => 'Bo'])];
		$this->unreadable = ['elsewhere'];

		$filled = $this->fill(rows: [['owner' => 'o-1']], fields: ['owner.name']);

		self::assertSame([['owner' => 'o-1', 'owner.name' => null]], $filled);
		$named = new ReportCondition("owner.name = 'Bo'");
		$unnamed = new ReportCondition("owner.name != 'Bo'");
		$today = new \DateTimeImmutable('2026-12-30');
		self::assertFalse($named->matches($filled[0], $today));
		self::assertFalse($unnamed->matches($filled[0], $today), 'neither rule matches an unreadable relation');
		self::assertSame(8, $this->reads[0]['register']);
	}

	public function testARelatedSchemaTheRegisterListsIsRead(): void {
		$this->objects['people'] = [self::object(uuid: 'p-1', data: ['name' => 'Ann'])];

		$filled = $this->fill(rows: [['person' => 'p-1']], fields: ['person.name']);

		self::assertSame('Ann', $filled[0]['person.name']);
	}

	public function testANestedRelatedFieldIsRefusedBeforeAnythingIsRead(): void {
		try {
			$this->fill(rows: [['person' => 'p-1']], fields: ['person.address.city']);
			self::fail('a nested path is refused');
		} catch (InvalidArgumentException $e) {
			self::assertStringContainsString('"person.address.city" reads a nested field', $e->getMessage());
		}

		self::assertSame([], $this->reads);
	}

	public function testMetadataOfTheRelatedObjectIsNotANestedPath(): void {
		$this->objects['people'] = [['@self' => ['uuid' => 'p-1', 'created' => '2026-01-01']]];

		$filled = $this->fill(rows: [['person' => 'p-1']], fields: ['person.@self.created']);

		self::assertSame('2026-01-01', $filled[0]['person.@self.created']);
	}

	public function testAOneToManyRelationIsRefusedNamingTheLimit(): void {
		$source = new ReportSectionSource(template: ['dataSource' => ['register' => 'zaken', 'schema' => 'cases']], section: []);
		$this->objects['cases'] = [self::object(uuid: 'r1', data: ['tags' => ['t-1', 't-2']])];

		try {
			$this->relationGroups()->groups(source: $source, call: ['section' => ['groupBy' => 'tags.name'], 'filter' => []]);
			self::fail('a one-to-many relation is refused');
		} catch (InvalidArgumentException $e) {
			self::assertStringContainsString('"tags" is a one-to-many relation', $e->getMessage());
		}

		self::assertCount(1, $this->reads, 'the related schema is never read');
	}

	/**
	 * Sales lines that carry neither a status nor a date: both live on their transaction.
	 */
	private function salesLines(): ReportSectionSource {
		$this->register->setSchemas([12, 13, 14, 15, 16]);
		$this->schemaIds['transactions'] = 16;
		$this->source->setProperties(
			[
				'person' => ['type' => 'string', '$ref' => 'people'],
				'transaction' => ['type' => 'string', '$ref' => 'transactions'],
				'amount' => ['type' => 'number'],
			]
		);
		$this->objects['cases'] = [
			self::object(uuid: 'l1', data: ['person' => 'p-ann', 'transaction' => 't-march', 'amount' => 100]),
			self::object(uuid: 'l2', data: ['person' => 'p-bob', 'transaction' => 't-march', 'amount' => 40]),
			self::object(uuid: 'l3', data: ['person' => 'p-ann', 'transaction' => 't-april', 'amount' => 20]),
			self::object(uuid: 'l4', data: ['person' => 'p-ann', 'transaction' => 't-open', 'amount' => 5]),
			self::object(uuid: 'l5', data: ['person' => 'p-bob', 'transaction' => null, 'amount' => 7]),
			self::object(uuid: 'l6', data: ['person' => 'p-ann', 'transaction' => 't-gone', 'amount' => 3]),
		];
		$this->objects['people'] = [
			self::object(uuid: 'p-ann', data: ['department' => 'Sales']),
			self::object(uuid: 'p-bob', data: ['department' => 'Finance']),
		];
		$this->objects['transactions'] = [
			self::object(uuid: 't-march', data: ['status' => 'settled', 'settledAt' => '2026-03-14T10:00:00']),
			self::object(uuid: 't-april', data: ['status' => 'settled', 'settledAt' => '2026-04-02']),
			self::object(uuid: 't-open', data: ['status' => 'open', 'settledAt' => '2026-03-20']),
		];

		$template = ['dataSource' => ['register' => 'zaken', 'schema' => 'cases', 'filters' => ['transaction.status' => 'settled']], 'dateField' => 'transaction.settledAt'];

		return new ReportSectionSource(template: $template, section: []);
	}

	public function testAGroupedSumIsFilteredAndDatedThroughTheLinesTransaction(): void {
		$source = $this->salesLines();
		$period = new ReportPeriod(from: '2026-03-01', to: '2026-03-31');
		$rows = ReportRelationRowFilter::split(filter: $source->filter, dateField: $source->dateField);

		$section = ['type' => 'grouped', 'groupBy' => 'person.department', 'metric' => 'sum', 'field' => 'amount'];
		$call = ['section' => $section, 'filter' => $rows->databaseFilter(period: $period, dateField: $source->dateField), 'rows' => $rows, 'period' => $period];
		$result = $this->relationGroups()->groups(source: $source, call: $call);

		// Only the March lines of the settled transaction count; the April, open, empty and missing ones are left out.
		self::assertSame(expected: [['key' => 'Finance', 'value' => 40], ['key' => 'Sales', 'value' => 100]], actual: $result);
		self::assertSame(expected: [], actual: $this->reads[0]['filter'], message: 'no relation path reaches the database filter');
		self::assertSame(expected: ['person', 'transaction', 'amount'], actual: $this->reads[0]['fields']);
		self::assertCount(expectedCount: 3, haystack: $this->reads, message: 'the lines, then each relation once for the section');
	}

	public function testLinesOfATransactionTheReaderMayNotSeeAreLeftOut(): void {
		$source = $this->salesLines();
		$this->unreadable[] = 'transactions';
		$period = new ReportPeriod(from: '2026-03-01', to: '2026-03-31');
		$rows = ReportRelationRowFilter::split(filter: $source->filter, dateField: $source->dateField);

		$section = ['type' => 'grouped', 'groupBy' => 'person.department', 'metric' => 'sum', 'field' => 'amount'];
		$call = ['section' => $section, 'filter' => [], 'rows' => $rows, 'period' => $period];

		self::assertSame(expected: [], actual: $this->relationGroups()->groups(source: $source, call: $call));
	}

	public function testASeriesCountsTheLinesPerMonthOfTheirTransactionsDate(): void {
		$source = $this->salesLines();
		$period = new ReportPeriod(from: '2026-03-01', to: '2026-04-30');
		$rows = ReportRelationRowFilter::split(filter: $source->filter, dateField: $source->dateField);

		$call = ['filter' => [], 'rows' => $rows, 'period' => $period, 'dateField' => $source->dateField, 'gap' => 'month'];

		// l1 and l2 settled in March, l3 in April; the open, empty and missing transactions add nothing.
		self::assertSame(expected: ['2026-03' => 2, '2026-04' => 1], actual: $this->relationGroups()->seriesCounts(source: $source, call: $call));
		self::assertSame(expected: ['transaction'], actual: $this->reads[0]['fields']);
	}

	public function testASeriesSumsTheLinesAmountPerMonthOfTheirTransactionsDate(): void {
		$source = $this->salesLines();
		$period = new ReportPeriod(from: '2026-03-01', to: '2026-04-30');
		$rows = ReportRelationRowFilter::split(filter: $source->filter, dateField: $source->dateField);

		$call = ['filter' => [], 'rows' => $rows, 'period' => $period, 'dateField' => $source->dateField, 'gap' => 'month', 'metric' => 'sum', 'field' => 'amount', 'columnBy' => null];
		$answer = $this->relationGroups()->seriesMetric(source: $source, call: $call);

		self::assertSame(expected: ['2026-03' => 140, '2026-04' => 20], actual: $answer['totals']);
		self::assertSame(expected: [], actual: $answer['cells']);
	}

	public function testASeriesSplitByAColumnHoldsOneValuePerColumnValueThatAddsUpToTheBucket(): void {
		$source = $this->salesLines();
		$period = new ReportPeriod(from: '2026-03-01', to: '2026-04-30');
		$rows = ReportRelationRowFilter::split(filter: $source->filter, dateField: $source->dateField);

		$call = ['filter' => [], 'rows' => $rows, 'period' => $period, 'dateField' => $source->dateField, 'gap' => 'month', 'metric' => 'sum', 'field' => 'amount', 'columnBy' => 'person.department'];
		$answer = $this->relationGroups()->seriesMetric(source: $source, call: $call);

		self::assertSame(
			expected: [
				['row' => '2026-03', 'column' => 'Sales', 'value' => 100],
				['row' => '2026-03', 'column' => 'Finance', 'value' => 40],
				['row' => '2026-04', 'column' => 'Sales', 'value' => 20],
			],
			actual: $answer['cells']
		);
		self::assertSame(expected: 140, actual: $answer['totals']['2026-03']);
	}

	public function testASplitSeriesColumnAverageIsTheAverageOverItsRowsNotOfItsBucketAverages(): void {
		$source = $this->salesLines();
		$this->objects['cases'][] = self::object(uuid: 'l7', data: ['person' => 'p-ann', 'transaction' => 't-march', 'amount' => 20]);
		$period = new ReportPeriod(from: '2026-03-01', to: '2026-04-30');
		$rows = ReportRelationRowFilter::split(filter: $source->filter, dateField: $source->dateField);

		$call = ['filter' => [], 'rows' => $rows, 'period' => $period, 'dateField' => $source->dateField, 'gap' => 'month', 'metric' => 'avg', 'field' => 'amount', 'columnBy' => 'person.department'];
		$answer = $this->relationGroups()->seriesMetric(source: $source, call: $call);

		// Sales has March = avg(100, 20) = 60 and April = 20: the average of those two is 40, the average of the three rows is 46.67.
		self::assertSame(expected: 60.0, actual: $answer['cells'][0]['value']);
		self::assertEqualsWithDelta(expected: 140 / 3, actual: $answer['columns']['Sales'], delta: 0.0001);
		self::assertSame(expected: 40.0, actual: $answer['columns']['Finance']);
	}

	public function testASplitSeriesColumnSumIsTheSumOverItsRows(): void {
		$source = $this->salesLines();
		$period = new ReportPeriod(from: '2026-03-01', to: '2026-04-30');
		$rows = ReportRelationRowFilter::split(filter: $source->filter, dateField: $source->dateField);

		$call = ['filter' => [], 'rows' => $rows, 'period' => $period, 'dateField' => $source->dateField, 'gap' => 'month', 'metric' => 'sum', 'field' => 'amount', 'columnBy' => 'person.department'];

		self::assertSame(expected: ['Sales' => 120, 'Finance' => 40], actual: $this->relationGroups()->seriesMetric(source: $source, call: $call)['columns']);
	}

	public function testAPivotIsFilteredAndDatedThroughTheLinesTransaction(): void {
		$source = $this->salesLines();
		$this->objects['cases'][] = self::object(uuid: 'l7', data: ['person' => 'p-ann', 'transaction' => 't-march', 'amount' => 1, 'side' => 'debit']);
		$period = new ReportPeriod(from: '2026-03-01', to: '2026-03-31');
		$rows = ReportRelationRowFilter::split(filter: $source->filter, dateField: $source->dateField);

		$section = ['type' => 'grouped', 'groupBy' => 'person.department', 'columnBy' => 'transaction.status', 'metric' => 'sum', 'field' => 'amount'];
		$pivot = $this->relationGroups()->pivot(source: $source, call: ['section' => $section, 'filter' => [], 'rows' => $rows, 'period' => $period]);

		self::assertSame(expected: [['key' => 'Finance', 'value' => 40], ['key' => 'Sales', 'value' => 101]], actual: $pivot['rowTotals']);
		self::assertSame(expected: ['settled'], actual: $pivot['columns']);
	}

	public function testATotalAndAPlainGroupingCountOnlyTheKeptLines(): void {
		$source = $this->salesLines();
		$this->objects['cases'][] = self::object(uuid: 'l7', data: ['person' => 'p-ann', 'transaction' => 't-march', 'amount' => 1, 'side' => 'debit']);
		$this->objects['cases'][0]['side'] = 'credit';
		$period = new ReportPeriod(from: '2026-03-01', to: '2026-03-31');
		$rows = ReportRelationRowFilter::split(filter: $source->filter, dateField: $source->dateField);
		$call = ['filter' => [], 'rows' => $rows, 'period' => $period];

		$total = $this->relationGroups()->total(source: $source, call: $call + ['section' => ['type' => 'total', 'metric' => 'sum', 'field' => 'amount']]);
		$bySide = $this->relationGroups()->groups(source: $source, call: $call + ['section' => ['type' => 'grouped', 'groupBy' => 'side', 'metric' => 'count']]);

		self::assertSame(expected: 141, actual: $total);
		self::assertSame(expected: [['key' => 'credit', 'value' => 1], ['key' => 'debit', 'value' => 1], ['key' => 'unknown', 'value' => 1]], actual: $bySide);
	}

	public function testACalculatedMetricIsAnsweredFromTheKeptLines(): void {
		$source = $this->salesLines();
		$this->objects['cases'][0]['side'] = 'credit';
		$this->objects['cases'][1]['side'] = 'debit';
		$period = new ReportPeriod(from: '2026-03-01', to: '2026-03-31');
		$call = ['filter' => [], 'rows' => ReportRelationRowFilter::split(filter: $source->filter, dateField: $source->dateField), 'period' => $period];
		$metric = fn (string $expression): ?float => $this->relationGroups()->metricValue(source: $source, call: $call + ['section' => ['type' => 'metric', 'expression' => $expression]]);

		// Kept: l1 (100, credit) and l2 (40, debit) of the settled March transaction.
		self::assertSame(expected: 70.0, actual: $metric("SUM(amount) / COUNT(*)"));
		self::assertSame(expected: 1.0, actual: $metric("COUNT(side='credit')"));
		self::assertSame(expected: 40.0, actual: $metric("SUM(amount, side!='credit')"));
		self::assertNull(actual: $metric("AVG(amount, side='none')"));
	}

	public function testASignedMetricIsAnsweredPerRelatedValueFromTheKeptLines(): void {
		$source = $this->salesLines();
		$this->objects['cases'][0]['side'] = 'credit';
		$this->objects['cases'][1]['side'] = 'debit';
		$period = new ReportPeriod(from: '2026-03-01', to: '2026-03-31');
		$call = ['filter' => [], 'rows' => ReportRelationRowFilter::split(filter: $source->filter, dateField: $source->dateField), 'period' => $period];
		$section = ['type' => 'metric', 'groupBy' => 'person.department', 'expression' => "SUM(amount, side='credit') - SUM(amount, side='debit')"];

		$groups = $this->relationGroups()->metricGroups(source: $source, call: $call + ['section' => $section]);

		// Sales holds the 100 credit, Finance the 40 debit; each group's other side sums to 0.
		self::assertEqualsCanonicalizing(expected: [['key' => 'Sales', 'value' => 100.0], ['key' => 'Finance', 'value' => -40.0]], actual: $groups);
	}

	public function testASignedMetricOverARelationIsTheDifferenceOfTwoConditionalSums(): void {
		$source = $this->salesLines();
		$this->objects['cases'][0]['side'] = 'credit';
		$this->objects['cases'][1]['side'] = 'debit';
		$period = new ReportPeriod(from: '2026-03-01', to: '2026-03-31');
		$call = ['filter' => [], 'rows' => ReportRelationRowFilter::split(filter: $source->filter, dateField: $source->dateField), 'period' => $period];
		$section = ['type' => 'metric', 'expression' => "SUM(amount, side='credit') - SUM(amount, side='debit')"];

		self::assertSame(expected: 60.0, actual: $this->relationGroups()->metricValue(source: $source, call: $call + ['section' => $section]));
	}

	public function testACalculatedMetricOverARelationRefusesACallItCannotAnswerFromRows(): void {
		$source = $this->salesLines();
		$call = ['filter' => [], 'rows' => ReportRelationRowFilter::split(filter: $source->filter, dateField: $source->dateField), 'period' => new ReportPeriod(from: '2026-03-01', to: '2026-03-31')];

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('supports COUNT, SUM, AVG, MIN and MAX');

		$this->relationGroups()->metricValue(source: $source, call: $call + ['section' => ['type' => 'metric', 'expression' => 'MEDIAN(amount)']]);
	}

	public function testAGroupedCalculatedMetricIsAnsweredPerGroupFromTheKeptLines(): void {
		$source = $this->salesLines();
		$this->objects['cases'][] = self::object(uuid: 'l7', data: ['person' => 'p-ann', 'transaction' => 't-march', 'amount' => 20]);
		$period = new ReportPeriod(from: '2026-03-01', to: '2026-03-31');
		$call = ['filter' => [], 'rows' => ReportRelationRowFilter::split(filter: $source->filter, dateField: $source->dateField), 'period' => $period];
		$section = ['type' => 'metric', 'groupBy' => 'person.department', 'expression' => 'SUM(amount) / COUNT(*)', 'decimals' => 1];

		$groups = $this->relationGroups()->metricGroups(source: $source, call: $call + ['section' => $section]);

		// Sales: l1 (100) and l7 (20); Finance: l2 (40). Lines of other transactions are left out.
		self::assertSame(expected: ['Finance' => 40.0, 'Sales' => 60.0], actual: array_column($groups, 'value', 'key'));
	}

	public function testANestedPathInAFilterIsRefusedNamingThePath(): void {
		$source = $this->salesLines();
		$period = new ReportPeriod(from: '2026-03-01', to: '2026-03-31');
		$rows = ReportRelationRowFilter::split(filter: ['transaction.batch.status' => 'closed'], dateField: '@self.created');
		$section = ['type' => 'grouped', 'groupBy' => 'person.department'];

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('"transaction.batch.status" reads a nested field');

		$this->relationGroups()->groups(source: $source, call: ['section' => $section, 'filter' => [], 'rows' => $rows, 'period' => $period]);
	}
}
