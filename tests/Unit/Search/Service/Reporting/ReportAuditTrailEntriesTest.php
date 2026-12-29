<?php

/**
 * Unit tests for ReportAuditTrailEntries: an audit trail section that lists its entries.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/report-audit-trail-entries/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-audit-trail-entries
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\ObjectNamesByUuidInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailEntries;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailEntries::class)]
class ReportAuditTrailEntriesTest extends TestCase {

	private const ENTRIES = [
		[
			'id' => 4, 'created' => '2026-02-01T09:00:00+00:00', 'action' => 'update', 'objectUuid' => 'u-1', 'user' => 'ann', 'userName' => 'Ann',
			'changed' => ['title' => ['old' => 'a', 'new' => 'b'], 'status' => ['old' => 'x', 'new' => 'y']],
		],
		[
			'id' => 2, 'created' => '2026-03-01T09:00:00+00:00', 'action' => 'create', 'objectUuid' => 'u-2', 'user' => 'bob', 'userName' => 'Bob',
			'changed' => [],
		],
		[
			'id' => 1, 'created' => '2026-02-01T09:00:00+00:00', 'action' => 'create', 'objectUuid' => 'u-1', 'user' => 'ann', 'userName' => 'Ann',
			'changed' => null,
		],
	];

	private static function generated(array $entries): iterable {
		yield from $entries;
	}

	public function testEachEntryIsOneRowNewestFirstThenTheLaterIdFirst(): void {
		$table = (new ReportAuditTrailEntries())->table(['created', 'action', 'user'], self::generated(self::ENTRIES))['table'];

		$this->assertSame(['created', 'action', 'user'], $table['columns']);
		$this->assertSame(
			[
				['2026-03-01T09:00:00+00:00', 'create', 'bob'],
				['2026-02-01T09:00:00+00:00', 'update', 'ann'],
				['2026-02-01T09:00:00+00:00', 'create', 'ann'],
			],
			$table['rows']
		);
	}

	public function testTheChangedColumnNamesTheChangedFieldsNeverTheirValues(): void {
		$rows = (new ReportAuditTrailEntries())->table(['action', 'changed'], self::ENTRIES)['table']['rows'];

		$this->assertSame(['create', ''], $rows[0]);
		$this->assertSame(['update', 'title, status'], $rows[1]);
		$this->assertSame(['create', ''], $rows[2]);
	}

	public function testObjectNamesAreReadOnceForTheListedObjects(): void {
		$names = $this->createMock(ObjectNamesByUuidInterface::class);
		$names->expects($this->once())->method('namesByUuid')->with(['u-2', 'u-1'])->willReturn(['u-1' => 'Melding 1', 'u-2' => 'Melding 2']);

		$rows = (new ReportAuditTrailEntries($names))->table(['objectUuid', 'objectName'], self::ENTRIES)['table']['rows'];

		$this->assertSame([['u-2', 'Melding 2'], ['u-1', 'Melding 1'], ['u-1', 'Melding 1']], $rows);
	}

	public function testWithoutObjectNameNoNamesAreReadAndAFailedReadLeavesThemEmpty(): void {
		$unused = $this->createMock(ObjectNamesByUuidInterface::class);
		$unused->expects($this->never())->method('namesByUuid');
		(new ReportAuditTrailEntries($unused))->table(['action'], self::ENTRIES);

		$failing = $this->createMock(ObjectNamesByUuidInterface::class);
		$failing->method('namesByUuid')->willThrowException(new RuntimeException('down'));
		$rows = (new ReportAuditTrailEntries($failing))->table(['objectName'], self::ENTRIES)['table']['rows'];

		$this->assertSame([[''], [''], ['']], $rows);
	}

	public function testAnEmptyPeriodGivesATableWithoutRows(): void {
		$data = (new ReportAuditTrailEntries())->table(['action'], []);

		$this->assertSame(['groups' => [], 'table' => ['columns' => ['action'], 'rows' => []]], $data);
	}

	public function testTheColumnsAreKeptInTheSectionsOrder(): void {
		$this->assertSame(['user', 'created'], (new ReportAuditTrailEntries())->columns(['columns' => ['user', 'created']]));
	}

	/**
	 * @param array<string, mixed> $section The section.
	 * @param string               $named   What the message names.
	 *
	 * @return void
	 */
	#[DataProvider('refusedColumns')]
	public function testAColumnTheReadableTrailDoesNotCarryIsRefused(array $section, string $named): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($named);

		(new ReportAuditTrailEntries())->columns($section);
	}

	public static function refusedColumns(): array {
		return [
			'the address the scoped list withholds' => [['columns' => ['action', 'ipAddress']], 'ipAddress'],
			'the session' => [['columns' => ['session']], 'session'],
			'no columns' => [['type' => 'entries'], 'MUST name its columns'],
			'an empty list' => [['columns' => []], 'MUST name its columns'],
		];
	}
}
