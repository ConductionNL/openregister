<?php

/**
 * ReportDateDifference: DATEDIFF averages a per-object date difference with the caller's rights.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- typed mock fixtures; the declaration IS the description.

use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportDateDifference;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowFields;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportValueSpan;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ReportDateDifferenceTest extends TestCase {
	private RegisterMapperInterface&MockObject $registers;
	private SchemaMapperInterface&MockObject $schemas;
	private ObjectOperationsInterface&MockObject $objects;
	private PermissionHandlerInterface&MockObject $permissions;
	private PropertyRbacHandlerInterface&MockObject $propertyRbac;

	/** @var list<array<string, mixed>> */
	private array $queries = [];

	protected function setUp(): void {
		$register = new Register();
		$register->setId(4);
		$register->setSlug('zaken');
		$register->setSchemas([12]);
		$schema = new Schema();
		$schema->setId(12);
		$schema->setSlug('meldingen');

		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->registers->method('find')->willReturn($register);
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->schemas->method('findBySlugInIds')->willReturn($schema);
		$this->permissions = $this->createMock(PermissionHandlerInterface::class);
		$this->propertyRbac = $this->createMock(PropertyRbacHandlerInterface::class);
		$this->propertyRbac->method('couldReadProperty')->willReturnCallback(
			static fn (Schema $schema, string $property): bool => $property !== 'geheim_op'
		);
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->objects->method('buildSearchQuery')->willReturnCallback(
			function (array $requestParams): array {
				$this->queries[] = $requestParams;
				return $requestParams;
			}
		);
	}

	private function service(): ReportDateDifference {
		return new ReportDateDifference(reader: $this->rowReader());
	}

	private function rowReader(): ReportRowReader {
		return new ReportRowReader(
			registers: $this->registers,
			schemas: $this->schemas,
			objects: $this->objects,
			guard: new \OCA\OpenRegister\Search\Service\Reporting\ReportReadGuard(
				permissions: new \OCA\OpenRegister\Service\Rbac\SchemaPermissionCheck($this->permissions),
				propertyRbac: new \OCA\OpenRegister\Service\Rbac\PropertyReadRules($this->propertyRbac)
			)
		);
	}

	private static function source(): ReportSectionSource {
		return new ReportSectionSource(template: ['dataSource' => ['register' => 'zaken', 'schema' => 'meldingen']], section: []);
	}

	private static function row(string $created, ?string $updated, ?string $closed=null): array {
		return ['afgehandeld_op' => $closed, '@self' => ['id' => 'x', 'created' => $created, 'updated' => $updated]];
	}

	public function testTheAverageHandlingTimeInDays(): void {
		$this->objects->expects($this->once())->method('searchObjectsPaginated')
			->with($this->anything(), true, true)
			->willReturn([
				'total' => 3,
				'results' => [
					self::row(created: '2026-03-01T10:00:00+00:00', updated: '2026-03-03T10:00:00+00:00'),
					self::row(created: '2026-03-01T10:00:00+00:00', updated: '2026-03-05T22:00:00+00:00'),
					self::row(created: '2026-03-01T10:00:00+00:00', updated: null),
				],
			]);

		$average = $this->service()->average(
			source: self::source(),
			call: self::call(
				args: ['later' => '@self.updated', 'earlier' => '@self.created', 'unit' => 'days'],
				filter: ['status' => 'afgehandeld', '_created' => ['gte' => '2026-03-01', 'lt' => '2026-04-01']]
			)
		);

		// (2 days + 4.5 days) / 2; the object without an update does not count.
		$this->assertEqualsWithDelta(3.25, $average, 0.0001);
		$this->assertSame('afgehandeld', $this->queries[0]['status']);
		$this->assertSame(['created' => ['gte' => '2026-03-01', 'lt' => '2026-04-01']], $this->queries[0]['@self']);
		$this->assertSame(['@self.uuid' => 'ASC'], $this->queries[0]['_order']);
	}

	public function testItPagesThroughEveryObjectAndHasNoValueWithoutAny(): void {
		$full = array_fill(0, 500, self::row(created: '2026-03-01T00:00:00+00:00', updated: null, closed: '2026-03-01T12:00:00+00:00'));
		$this->objects->expects($this->exactly(2))->method('searchObjectsPaginated')
			->willReturnOnConsecutiveCalls(
				['total' => 501, 'results' => $full],
				['total' => 501, 'results' => [self::row(created: '2026-03-01T00:00:00+00:00', updated: null, closed: '2026-03-02T00:00:00+00:00')]]
			);

		$hours = $this->service()->average(
			source: self::source(),
			call: self::call(args: ['later' => 'afgehandeld_op', 'earlier' => '_created', 'unit' => 'hours'])
		);

		$this->assertEqualsWithDelta(((500 * 12) + 24) / 501, $hours, 0.0001);
		$this->assertSame([0, 500], array_column($this->queries, '_offset'));
	}

	public function testNoObjectWithBothDatesHasNoValue(): void {
		$this->objects->method('searchObjectsPaginated')->willReturn(['total' => 0, 'results' => []]);

		$dates = ['later' => '@self.updated', 'earlier' => '@self.created', 'unit' => 'days'];

		$this->assertNull($this->service()->average(source: self::source(), call: self::call(args: $dates)));
	}

	public function testAnUnknownUnitIsRefusedBeforeAnythingIsRead(): void {
		$this->objects->expects($this->never())->method('searchObjectsPaginated');
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Unknown DATEDIFF unit "fortnights"');

		$this->service()->average(
			source: self::source(),
			call: self::call(args: ['later' => '@self.updated', 'earlier' => '@self.created', 'unit' => 'fortnights'])
		);
	}

	public function testADatePropertyTheCallerMayNotReadRefusesTheMetric(): void {
		$this->objects->expects($this->never())->method('searchObjectsPaginated');
		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('geheim_op');

		$this->service()->average(
			source: self::source(),
			call: self::call(args: ['later' => 'geheim_op', 'earlier' => '@self.created', 'unit' => 'days'])
		);
	}

	public function testAnUnreadableSchemaRefusesTheMetric(): void {
		$this->permissions->method('checkPermission')->willThrowException(new NotAuthorizedException('no'));
		$this->objects->expects($this->never())->method('searchObjectsPaginated');
		$this->expectException(NotAuthorizedException::class);

		$this->service()->average(
			source: self::source(),
			call: self::call(args: ['later' => '@self.updated', 'earlier' => '@self.created', 'unit' => 'days'])
		);
	}

	public function testTooManyObjectsAreRefusedRatherThanCountedInPart(): void {
		$this->objects->method('searchObjectsPaginated')->willReturn(['total' => 50001, 'results' => []]);
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('narrow the period');

		$this->service()->average(
			source: self::source(),
			call: self::call(args: ['later' => '@self.updated', 'earlier' => '@self.created', 'unit' => 'days'])
		);
	}

	public function testTheFilterSpellingAndAnExactValue(): void {
		$this->assertSame(
			['status' => 'open', '@self' => ['owner' => 'jan', 'updated' => ['gt' => '2026-01-01']]],
			ReportRowFields::searchParams(filter: ['status' => ['eq' => 'open'], '_owner' => 'jan', '@self.updated' => ['gt' => '2026-01-01']])
		);

		$this->expectException(InvalidArgumentException::class);
		ReportRowFields::searchParams(filter: ['_created' => ['eq' => '2026-01-01', 'gte' => '2026-01-01']]);
	}

	public function testTheAverageInWorkingDaysUsesTheCalendarCounter(): void {
		$this->objects->method('searchObjectsPaginated')->willReturn([
			'total' => 3,
			'results' => [
				self::row(created: '2027-03-05T09:00:00+00:00', updated: '2027-03-09T09:00:00+00:00'),
				self::row(created: '2027-03-01T09:00:00+00:00', updated: '2027-03-04T09:00:00+00:00'),
				self::row(created: '2027-03-01T09:00:00+00:00', updated: null),
			],
		]);
		$asked = [];
		$workdays = new class($asked) implements \OCA\OpenRegister\Kernel\Contracts\ReportWorkdaysInterface {
			public function __construct(private array &$asked) {
			}

			public function counter(?string $calendar): \Closure {
				$this->asked[] = $calendar;
				// Stand-in calendar: whole days between the dates, so the test checks the averaging.
				return static fn (\DateTimeInterface $later, \DateTimeInterface $earlier): int => (int)$earlier->diff($later)->format('%r%a');
			}
		};
		$service = new ReportDateDifference(reader: $this->rowReader(), workdays: $workdays);

		$average = $service->average(
			source: self::source(),
			call: self::call(args: ['later' => '@self.updated', 'earlier' => '@self.created', 'unit' => 'workdays', 'calendar' => 'nl'])
		);

		$this->assertEqualsWithDelta(3.5, $average, 0.0001, '(4 + 3) / 2; the object without an update does not count');
		$this->assertSame(['nl'], $asked, 'the calendar is resolved once per render');
	}

	public function testWorkingDaysWithoutACalendarAreRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('DATEDIFF_WORKDAYS needs a working calendar');
		$this->service()->average(source: self::source(), call: self::call(args: ['later' => 'a', 'earlier' => 'b', 'unit' => 'workdays']));
	}

	/**
	 * A DATEDIFF call as ReportObjectMetrics hands it over: the narrowed filter and the arguments.
	 *
	 * @param array<string, string> $args   The later and earlier field and the unit.
	 * @param array<string, mixed>  $filter The section filter, narrowed to the period.
	 *
	 * @return array{filter: array<string, mixed>, args: array<string, string>}
	 */
	private static function call(array $args, array $filter=[]): array {
		return ['filter' => $filter, 'args' => $args];
	}

	public function testTodayIsTheRunsMomentAndIsNotReadAsAField(): void {
		$tenDaysAgo = (new \DateTimeImmutable('now'))->modify('-10 days')->format(DATE_ATOM);
		$this->objects->method('searchObjectsPaginated')->willReturn([
			'total' => 2,
			'results' => [self::row(created: $tenDaysAgo, updated: null), self::row(created: 'not a date', updated: null)],
		]);

		$ages = $this->service()->values(
			span: new ReportValueSpan(
				source: self::source(),
				read: ['value' => ['dates' => ['later' => 'TODAY', 'earlier' => '@self.created', 'unit' => 'days']]]
			)
		);

		$this->assertCount(1, $ages, 'an object without a readable date has no age');
		$this->assertEqualsWithDelta(10.0, $ages[0], 0.01);
	}

	public function testANumericFieldGivesOneValuePerObjectThatHasOne(): void {
		$this->objects->method('searchObjectsPaginated')->willReturn([
			'total' => 4,
			'results' => [['amount' => 3], ['amount' => '4.5'], ['amount' => 'n/a'], ['other' => 1]],
		]);

		$span = new ReportValueSpan(source: self::source(), read: ['value' => ['field' => 'amount']]);
		$this->assertSame([3.0, 4.5], $this->service()->values(span: $span));
	}

	public function testAnUnknownUnitIsRefusedForValuesToo(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->service()->values(
			span: new ReportValueSpan(source: self::source(), read: ['value' => ['dates' => ['later' => 'a', 'earlier' => 'b', 'unit' => 'fortnights']]])
		);
	}

	/**
	 * TODAY is one moment per read: it is taken once, and every object's age is measured from it.
	 *
	 * @spec openspec/changes/histogram-labels-and-early-check/specs/rapportage-bi-export/spec.md
	 */
	public function testTodayIsOneMomentPerRead(): void {
		$this->objects->method('searchObjectsPaginated')->willReturn([
			'total' => 2,
			'results' => [
				self::row(created: '2026-03-01T10:00:00+00:00', updated: null),
				self::row(created: '2026-03-07T10:00:00+00:00', updated: null),
			],
		]);
		$service = new class($this->service()) extends ReportDateDifference {
			public int $asked = 0;

			public function __construct(ReportDateDifference $inner) {
				parent::__construct(reader: (fn () => $this->reader)->call($inner));
			}

			protected function now(): \DateTimeInterface {
				$this->asked++;
				return new \DateTimeImmutable('2026-03-08T10:00:00+00:00');
			}
		};

		$span = new \OCA\OpenRegister\Search\Service\Reporting\ReportValueSpan(
			source: self::source(),
			read: ['filter' => [], 'value' => ['dates' => ['later' => 'TODAY', 'earlier' => '@self.created', 'unit' => 'days']]]
		);

		$this->assertSame([7.0, 1.0], $service->values(span: $span));
		$this->assertSame(1, $service->asked, 'the moment is taken once for the whole read');
	}
}//end class
