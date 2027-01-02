<?php

/**
 * Tests for ReportStatusHistory: time in status and transitions from the audit trail.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\AuditReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadGuard;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSpan;
use OCA\OpenRegister\Search\Service\Reporting\ReportStatusHistory;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface;
use OCA\OpenRegister\Service\Rbac\PropertyReadRules;
use OCA\OpenRegister\Service\Rbac\SchemaPermissionCheck;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ReportStatusHistoryTest extends TestCase {
	private ObjectOperationsInterface&MockObject $objects;

	private PropertyRbacHandlerInterface&MockObject $propertyRbac;

	/**
	 * Audit entries per object uuid, newest first as the mapper returns them.
	 *
	 * @var array<string, list<array<string, mixed>>>
	 */
	private array $trails = [];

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
		$this->propertyRbac = $this->createMock(PropertyRbacHandlerInterface::class);
		$this->propertyRbac->method('couldReadProperty')->willReturnCallback(
			static fn (Schema $schema, string $property): bool => $property !== 'geheim'
		);
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->objects->method('buildSearchQuery')->willReturnArgument(0);

		// Object a: nieuw (day 0) -> in_behandeling (day 2) -> afgehandeld (day 5).
		// Object b: nieuw (day 0) -> in_behandeling (day 1) -> nieuw (day 4) -> in_behandeling (day 6).
		// Object c: nieuw (day 0), never changed.
		$this->trails = [
			'a' => self::newestFirst([['nieuw', 0], ['in_behandeling', 2], ['afgehandeld', 5]]),
			'b' => self::newestFirst([['nieuw', 0], ['in_behandeling', 1], ['nieuw', 4], ['in_behandeling', 6]]),
			'c' => self::newestFirst([['nieuw', 0]]),
		];
	}

	private RegisterMapperInterface&MockObject $registers;

	private SchemaMapperInterface&MockObject $schemas;

	/**
	 * Audit entries for a list of [status, day], with an unrelated update in between, newest first.
	 *
	 * @param list<array{0: string, 1: int}> $changes The status values and the day they were set.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function newestFirst(array $changes): array {
		$entries = [];
		$previous = null;
		$id = 1;
		foreach ($changes as [$status, $day]) {
			$at = (new \DateTimeImmutable('2026-03-01T09:00:00+00:00'))->modify('+'.$day.' days')->format(DATE_ATOM);
			$entries[] = ['id' => $id++, 'action' => $previous === null ? 'create' : 'update', 'created' => $at, 'changed' => ['status' => ['old' => $previous, 'new' => $status]]];
			// A change to another field the same day is not a status change.
			$entries[] = ['id' => $id++, 'action' => 'update', 'created' => $at, 'changed' => ['titel' => ['old' => 'x', 'new' => 'y']]];
			$previous = $status;
		}

		return array_reverse($entries);
	}

	private function service(): ReportStatusHistory {
		$trail = $this->createMock(AuditReaderInterface::class);
		$trail->method('findChangesForObject')->willReturnCallback(fn (string $uuid): array => ($this->trails[$uuid] ?? []));

		$this->objects->method('searchObjectsPaginated')->willReturn([
			'total' => 3,
			'results' => [
				['status' => 'afgehandeld', '@self' => ['id' => 'a']],
				['status' => 'in_behandeling', '@self' => ['id' => 'b']],
				['status' => 'nieuw', '@self' => ['id' => 'c']],
			],
		]);

		return new ReportStatusHistory(
			reader: new ReportRowReader(
				registers: $this->registers,
				schemas: $this->schemas,
				objects: $this->objects,
				guard: new ReportReadGuard(
					permissions: new SchemaPermissionCheck($this->createMock(PermissionHandlerInterface::class)),
					propertyRbac: new PropertyReadRules($this->propertyRbac)
				)
			),
			trail: $trail
		);
	}

	/**
	 * @return array<string, int|float|null>
	 */
	private static function byKey(array $groups): array {
		return array_column($groups, 'value', 'key');
	}

	/**
	 * Scenario: Time in status. The averages equal a reference calculation.
	 */
	public function testTimeInStatusAveragesEqualTheReferenceCalculation(): void {
		$groups = $this->service()->groups(
			span: self::span(),
			section: ['type' => 'grouped', 'groupBy' => 'status', 'metric' => 'avg', 'durationUnit' => 'days']
		);

		// Reference: nieuw was left after 2 (a), 1 (b) and 2 (b, day 4 to 6) days; in_behandeling after 3 (a) and 3 (b).
		// c is still nieuw and a is still afgehandeld: a status not yet left counts in no duration.
		self::assertSame(['nieuw' => round(5 / 3, 4), 'in_behandeling' => 3.0], self::byKey($groups));
	}

	/**
	 * Scenario: Transitions. Each transition is counted once per occurrence.
	 */
	public function testEachTransitionIsCountedOncePerOccurrence(): void {
		$groups = $this->service()->groups(
			span: self::span(),
			section: ['type' => 'grouped', 'groupBy' => 'transition']
		);

		self::assertSame(
			[
				'nieuw → in_behandeling' => 3,
				'in_behandeling → afgehandeld' => 1,
				'in_behandeling → nieuw' => 1,
			],
			self::byKey($groups)
		);
	}

	public function testGroupsByFromAndByTo(): void {
		$service = $this->service();
		$from = $service->groups(span: self::span(), section: ['groupBy' => 'from']);
		$to = $service->groups(span: self::span(), section: ['groupBy' => 'to', 'rows' => ['nieuw', 'in_behandeling', 'afgehandeld', 'gesloten']]);

		self::assertSame(['nieuw' => 3, 'in_behandeling' => 2], self::byKey($from));
		self::assertSame(['nieuw' => 1, 'in_behandeling' => 3, 'afgehandeld' => 1, 'gesloten' => 0], self::byKey($to));
	}

	public function testATotalSectionMeasuresEveryTransition(): void {
		$service = $this->service();
		$count = $service->groups(span: self::span(), section: ['type' => 'total', 'title' => 'Overgangen']);
		$longest = $service->groups(span: self::span(), section: ['type' => 'total', 'metric' => 'max', 'durationUnit' => 'hours']);

		self::assertSame([['key' => 'Overgangen', 'value' => 5]], $count);
		self::assertSame([['key' => 'Total', 'value' => 72.0]], $longest);
	}

	/**
	 * Scenario: a move back into a status the case was in before is rework.
	 */
	public function testAMoveBackIntoAVisitedStatusIsRework(): void {
		$changes = [['value' => 'A', 'at' => 0], ['value' => 'B', 'at' => 60], ['value' => 'A', 'at' => 120]];

		self::assertSame([false, true], array_column(ReportStatusHistory::transitions(changes: $changes), 'rework'));
	}

	/**
	 * Scenario: a rework section counts per status how often a case came back into it.
	 */
	public function testARevisitSectionCountsReturnsPerStatus(): void {
		$groups = $this->service()->groups(span: self::span(), section: ['groupBy' => 'to', 'rework' => true]);

		// Only b comes back: in_behandeling -> nieuw on day 4, then nieuw -> in_behandeling on day 6.
		self::assertSame(['nieuw' => 1, 'in_behandeling' => 1], self::byKey($groups));
	}

	/**
	 * Scenario: a case that never returns to a status has no rework.
	 */
	public function testACaseThatNeverReturnsHasNoRework(): void {
		$changes = [['value' => 'nieuw', 'at' => 0], ['value' => 'in_behandeling', 'at' => 60], ['value' => 'afgehandeld', 'at' => 120]];

		self::assertSame([false, false], array_column(ReportStatusHistory::transitions(changes: $changes), 'rework'));
		self::assertSame(
			[['key' => 'Total', 'value' => 2]],
			$this->service()->groups(span: self::span(), section: ['type' => 'total', 'rework' => true])
		);
	}

	/**
	 * Scenario: the median per status is the middle visit duration, not the average.
	 */
	public function testTheMedianPerStatusIsTheMiddleVisitDuration(): void {
		$service = $this->service();
		$median = $service->groups(span: self::span(), section: ['groupBy' => 'status', 'metric' => 'median', 'durationUnit' => 'days']);
		$total = $service->groups(span: self::span(), section: ['type' => 'total', 'metric' => 'median', 'durationUnit' => 'days']);

		// nieuw was left after 1, 2 and 2 days (average 1.6667), in_behandeling after 3 and 3.
		self::assertSame(['nieuw' => 2.0, 'in_behandeling' => 3.0], self::byKey($median));
		// All five visits: 1, 2, 2, 3 and 3 days, average 2.2, median 2.
		self::assertSame([['key' => 'Total', 'value' => 2.0]], $total);
	}

	/**
	 * Scenario: P90 per status follows the PERCENTILE.INC rule of ReportDistribution.
	 */
	public function testP90PerStatusFollowsThePercentileIncRule(): void {
		$service = $this->service();
		$p90 = $service->groups(span: self::span(), section: ['type' => 'total', 'metric' => 'p90', 'durationUnit' => 'hours']);
		$perStatus = $service->groups(span: self::span(), section: ['groupBy' => 'status', 'metric' => 'p90', 'durationUnit' => 'hours']);

		// Sorted 24, 48, 48, 72 and 72 hours: rank 0.9 * 4 = 3.6 falls between 72 and 72.
		self::assertSame([['key' => 'Total', 'value' => 72.0]], $p90);
		// nieuw: 24, 48 and 48 hours, rank 0.9 * 2 = 1.8 falls between 48 and 48.
		self::assertSame(['nieuw' => 48.0, 'in_behandeling' => 72.0], self::byKey($perStatus));
	}

	/**
	 * Scenario: a status with one visit gets that visit's duration as median and as P90.
	 */
	public function testASingleVisitIsItsOwnMedianAndP90(): void {
		$service = $this->service();
		// Only case a reached afgehandeld, after 3 days in_behandeling.
		$section = ['groupBy' => 'to', 'durationUnit' => 'days'];

		self::assertSame(3.0, self::byKey($service->groups(span: self::span(), section: $section + ['metric' => 'median']))['afgehandeld']);
		self::assertSame(3.0, self::byKey($service->groups(span: self::span(), section: $section + ['metric' => 'p90']))['afgehandeld']);
	}

	/**
	 * Scenario: Bottleneck score per status. Median hours times visits, highest first.
	 */
	public function testTheBottleneckScoreIsMedianHoursTimesVisitsHighestFirst(): void {
		$groups = $this->service()->groups(span: self::span(), section: ['groupBy' => 'transition', 'metric' => 'bottleneck']);

		// nieuw -> in_behandeling: visits of 2, 1 and 2 days, median 48 hours, three visits.
		// The two other transitions have one visit of 3 days each: 72 hours, one visit, tied by key.
		self::assertSame(
			[
				['key' => 'nieuw → in_behandeling', 'value' => 144.0],
				['key' => 'in_behandeling → afgehandeld', 'value' => 72.0],
				['key' => 'in_behandeling → nieuw', 'value' => 72.0],
			],
			$groups
		);
		// The unit the section reads durations in does not change the score.
		self::assertSame($groups, $this->service()->groups(span: self::span(), section: ['groupBy' => 'transition', 'metric' => 'bottleneck', 'durationUnit' => 'days']));
	}

	public function testTheBottleneckScoreKeepsAnOrderTheSectionAsksFor(): void {
		$groups = $this->service()->groups(span: self::span(), section: ['groupBy' => 'transition', 'metric' => 'bottleneck', 'direction' => 'asc']);

		self::assertSame('nieuw → in_behandeling', end($groups)['key']);
	}

	/**
	 * Scenario: On a working clock. The median hours in the score are working hours.
	 */
	public function testTheBottleneckScoreOnAWorkingClockCountsWorkingHours(): void {
		$clock = ['days' => [1, 2, 3, 4, 5], 'from' => '09:00', 'to' => '17:00'];
		$groups = $this->service()->groups(span: self::span(workingClock: $clock), section: ['groupBy' => 'status', 'metric' => 'bottleneck']);

		// nieuw was left after 8, 0 and 16 working hours (median 8, three visits); in_behandeling after 24 and 24 (two visits).
		self::assertSame([['key' => 'in_behandeling', 'value' => 48.0], ['key' => 'nieuw', 'value' => 24.0]], $groups);
	}

	public function testAFieldTheCallerMayNotReadIsRefused(): void {
		$this->expectException(NotAuthorizedException::class);
		$this->service()->groups(span: self::span(field: 'geheim'), section: ['groupBy' => 'status']);
	}

	public function testTheFilterReachesTheObjectSearch(): void {
		$service = $this->service();
		$this->objects->expects($this->atLeastOnce())->method('buildSearchQuery')
			->with($this->callback(static fn (array $params): bool => ($params['zaaktype'] ?? null) === 'melding' && ($params['@self']['created'] ?? null) === ['gte' => '2026-01-01', 'lt' => '2027-01-01']));

		$service->groups(span: self::span(filters: ['zaaktype' => 'melding']), section: ['groupBy' => 'status']);
	}

	public function testAGroupedSectionIsOrderedAndCutAsItAsks(): void {
		$groups = $this->service()->groups(
			span: self::span(),
			section: ['type' => 'grouped', 'groupBy' => 'transition', 'limit' => 1, 'other' => 'Rest']
		);

		self::assertSame(
			[
				['key' => 'nieuw → in_behandeling', 'value' => 3],
				['key' => 'Rest', 'value' => 2, 'other' => true],
			],
			$groups
		);
	}

	/**
	 * The section's span: the source over the whole of 2026.
	 *
	 * @param string               $field   The status field.
	 * @param array<string, mixed> $filters The template's own filters.
	 */
	private static function span(string $field='status', array $filters=[], ?array $workingClock=null): ReportSectionSpan {
		return new ReportSectionSpan(
			source: new ReportSectionSource(
				template: ['dataSource' => ['register' => 'zaken', 'schema' => 'meldingen', 'statusHistory' => ['field' => $field], 'filters' => $filters] + ($workingClock === null ? [] : ['workingClock' => $workingClock])],
				section: []
			),
			period: new ReportPeriod('2026-01-01', '2026-12-31')
		);
	}

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function refusedSections(): array {
		return [
			'series' => [['type' => 'series']],
			'metric' => [['type' => 'metric', 'expression' => 'COUNT()']],
			'unknown grouping' => [['groupBy' => 'titel']],
			'second field' => [['groupBy' => 'from', 'columnBy' => 'to']],
			'unknown metric' => [['groupBy' => 'status', 'metric' => 'p75']],
			'unknown unit' => [['groupBy' => 'status', 'metric' => 'avg', 'durationUnit' => 'fortnights']],
			'rework not a flag' => [['groupBy' => 'to', 'rework' => 'yes']],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('refusedSections')]
	public function testASectionAStatusHistoryCannotAnswerIsRefusedBeforeAnythingIsRead(array $section): void {
		$this->objects->expects($this->never())->method('searchObjectsPaginated');
		$this->expectException(InvalidArgumentException::class);
		$this->service()->groups(span: self::span(), section: $section);
	}

	public function testChangesAreOrderedByTimeAndIgnoreOtherFieldsAndRepeats(): void {
		$changes = ReportStatusHistory::changesOf(
			entries: [
				['id' => 3, 'created' => '2026-03-03T00:00:00+00:00', 'changed' => ['status' => ['old' => 'b', 'new' => 'b']]],
				['id' => 1, 'created' => '2026-03-01T00:00:00+00:00', 'changed' => ['status' => ['old' => null, 'new' => 'a']]],
				['id' => 2, 'created' => '2026-03-02T00:00:00+00:00', 'changed' => ['status' => ['old' => 'a', 'new' => 'b']]],
				['id' => 4, 'created' => '2026-03-04T00:00:00+00:00', 'changed' => ['status' => ['old' => 'b', 'new' => ['x']]]],
				['id' => 5, 'created' => '2026-03-05T00:00:00+00:00', 'changed' => null],
			],
			field: 'status'
		);

		self::assertSame(['a', 'b', 'b'], array_column($changes, 'value'));
		self::assertSame([['from' => 'a', 'to' => 'b', 'duration' => 86400, 'rework' => false]], ReportStatusHistory::transitions(changes: $changes));
	}

	public function testTheSourceReadsStatusHistoryFromTheSectionOrTheTemplate(): void {
		$template = ['dataSource' => ['register' => 'zaken', 'schema' => 'meldingen', 'statusHistory' => 'status']];

		self::assertSame('status', (new ReportSectionSource(template: $template, section: []))->statusField);
		self::assertSame('fase', (new ReportSectionSource(template: $template, section: ['statusHistory' => ['field' => 'fase']]))->statusField);
		self::assertNull((new ReportSectionSource(template: ['dataSource' => ['register' => 'zaken', 'schema' => 'meldingen']], section: []))->statusField);

		$this->expectException(InvalidArgumentException::class);
		new ReportSectionSource(template: $template, section: ['statusHistory' => ['field' => '']]);
	}
}
