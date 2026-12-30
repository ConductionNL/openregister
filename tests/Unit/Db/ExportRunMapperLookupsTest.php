<?php

/**
 * ExportRunMapper's lookups by uuid and file and its sweep read, on a migrated in-memory SQLite table.
 *
 * The sweep reads available runs whose expiry has come, soonest first; a
 * file's open run is its newest available one; a uuid names exactly one run.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\ExportRun;
use OCA\OpenRegister\Db\ExportRunMapper;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\ExportRunMapper::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\ExportRun::class)]
final class ExportRunMapperLookupsTest extends TestCase {

	/**
	 * The migrated in-memory database.
	 *
	 * @var MigratedSqliteDatabase
	 */
	private MigratedSqliteDatabase $database;

	/**
	 * The mapper under test.
	 *
	 * @var ExportRunMapper
	 */
	private ExportRunMapper $mapper;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase(test: $this, tables: [ExportRunMapper::TABLE]);
		$this->mapper   = new ExportRunMapper($this->database->idbConnection());

		$rows = [
			[1, 41, 'available', '2026-12-05 10:00:00'],
			[2, 41, 'available', '2026-12-05 08:00:00'],
			[3, 41, 'expired', '2026-12-01 08:00:00'],
			[4, 42, 'served', '2026-12-04 08:00:00'],
			[5, 43, 'available', null],
			[6, 44, 'available', '2026-12-06 09:00:00'],
		];
		foreach ($rows as [$id, $fileId, $status, $expires]) {
			$this->database->insert(
				ExportRunMapper::TABLE,
				['id' => $id, 'uuid' => sprintf('run-%d', $id), 'file_id' => $fileId, 'status' => $status, 'expires_at' => $expires]
			);
		}
	}//end setUp()

	private static function ids(array $runs): array {
		return array_map(static fn (ExportRun $run): int => (int) $run->getId(), $runs);
	}//end ids()

	public function testAUuidNamesOneRun(): void {
		$this->assertSame(4, $this->mapper->findByUuid('run-4')->getId());

		$this->expectException(DoesNotExistException::class);
		$this->mapper->findByUuid('run-9');
	}//end testAUuidNamesOneRun()

	public function testTheSweepReadsAvailableRunsWhoseExpiryHasComeSoonestFirst(): void {
		$due = $this->mapper->findDueForSweep(new DateTime('2026-12-05 10:00:00'));

		// Expired (3), served (4), no expiry (5) and later (6) stay out; the boundary is inclusive.
		$this->assertSame([2, 1], self::ids($due));
	}//end testTheSweepReadsAvailableRunsWhoseExpiryHasComeSoonestFirst()

	public function testTheSweepStopsAtTheLimit(): void {
		$this->assertSame([2], self::ids($this->mapper->findDueForSweep(new DateTime('2026-12-31'), 1)));
	}//end testTheSweepStopsAtTheLimit()

	public function testAFilesOpenRunIsItsNewestAvailableOne(): void {
		$this->assertSame(2, $this->mapper->findOpenForFile(41)?->getId());
		$this->assertNull($this->mapper->findOpenForFile(42), 'a served run is not open');
		$this->assertNull($this->mapper->findOpenForFile(99));
	}//end testAFilesOpenRunIsItsNewestAvailableOne()
}//end class
