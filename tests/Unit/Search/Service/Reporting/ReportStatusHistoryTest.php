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
use OCA\OpenRegister\Search\Service\Reporting\ReportReadGuard;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportStatusHistory;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\PropertyRbacHandlerInterface;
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

	private static function source(string $field='status'): ReportSectionSource {
		return new ReportSectionSource(
			template: ['dataSource' => ['register' => 'zaken', 'schema' => 'meldingen', 'statusHistory' => ['field' => $field]]],
			section: []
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
			source: self::source(),
			section: ['type' => 'grouped', 'groupBy' => 'status', 'metric' => 'avg', 'durationUnit' => 'days'],
			filter: []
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
			source: self::source(),
			section: ['type' => 'grouped', 'groupBy' => 'transition'],
			filter: []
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
		$from = $service->groups(source: self::source(), section: ['groupBy' => 'from'], filter: []);
		$to = $service->groups(source: self::source(), section: ['groupBy' => 'to', 'rows' => ['nieuw', 'in_behandeling', 'afgehandeld', 'gesloten']], filter: []);

		self::assertSame(['nieuw' => 3, 'in_behandeling' => 2], self::byKey($from));
		self::assertSame(['nieuw' => 1, 'in_behandeling' => 3, 'afgehandeld' => 1, 'gesloten' => 0], self::byKey($to));
	}

	public function testATotalSectionMeasuresEveryTransition(): void {
		$service = $this->service();
		$count = $service->groups(source: self::source(), section: ['type' => 'total', 'title' => 'Overgangen'], filter: []);
		$longest = $service->groups(source: self::source(), section: ['type' => 'total', 'metric' => 'max', 'durationUnit' => 'hours'], filter: []);

		self::assertSame([['key' => 'Overgangen', 'value' => 5]], $count);
		self::assertSame([['key' => 'Total', 'value' => 72.0]], $longest);
	}

	public function testAFieldTheCallerMayNotReadIsRefused(): void {
		$this->expectException(NotAuthorizedException::class);
		$this->service()->groups(source: self::source(field: 'geheim'), section: ['groupBy' => 'status'], filter: []);
	}

	public function testTheFilterReachesTheObjectSearch(): void {
		$service = $this->service();
		$this->objects->expects($this->atLeastOnce())->method('buildSearchQuery')
			->with($this->callback(static fn (array $params): bool => ($params['zaaktype'] ?? null) === 'melding'));

		$service->groups(source: self::source(), section: ['groupBy' => 'status'], filter: ['zaaktype' => 'melding']);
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
			'unknown metric' => [['groupBy' => 'status', 'metric' => 'median']],
			'unknown unit' => [['groupBy' => 'status', 'metric' => 'avg', 'durationUnit' => 'fortnights']],
		];
	}

	/**
	 * @dataProvider refusedSections
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('refusedSections')]
	public function testASectionAStatusHistoryCannotAnswerIsRefusedBeforeAnythingIsRead(array $section): void {
		$this->objects->expects($this->never())->method('searchObjectsPaginated');
		$this->expectException(InvalidArgumentException::class);
		$this->service()->groups(source: self::source(), section: $section, filter: []);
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
		self::assertSame([['from' => 'a', 'to' => 'b', 'duration' => 86400]], ReportStatusHistory::transitions(changes: $changes));
	}

	public function testAnImportedChangeCountsAtTheMomentItHappened(): void {
		// Both rows were written by one import on 1 March; occurredAt holds when the status really changed.
		$changes = ReportStatusHistory::changesOf(
			entries: [
				['id' => 2, 'created' => '2026-03-01T00:00:00+00:00', 'occurredAt' => '2025-06-04T00:00:00+00:00', 'changed' => ['status' => ['old' => 'a', 'new' => 'b']]],
				['id' => 1, 'created' => '2026-03-01T00:00:00+00:00', 'occurredAt' => '2025-06-01T00:00:00+00:00', 'changed' => ['status' => ['old' => null, 'new' => 'a']]],
			],
			field: 'status'
		);

		self::assertSame([['from' => 'a', 'to' => 'b', 'duration' => 3 * 86400]], ReportStatusHistory::transitions(changes: $changes));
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
