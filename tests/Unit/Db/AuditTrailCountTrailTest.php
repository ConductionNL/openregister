<?php

/**
 * The audit-trail list count is counted in the database with the list's filters.
 *
 * Runs AuditTrailMapper::countTrail() and findTrail() over a migrated in-memory
 * SQLite table: for every filter shape the list accepts, the count equals the
 * number of rows the unbounded list returns.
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
 * @spec openspec/changes/archive/2026-12-05-audit-trail-list-counts-in-the-database/tasks.md#task-1.1
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use InvalidArgumentException;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * countTrail() counts what findTrail() lists, for every filter shape.
 */
class AuditTrailCountTrailTest extends TestCase {

	/**
	 * The mapper under test, on a migrated in-memory SQLite table.
	 *
	 * @var AuditTrailMapper
	 */
	private AuditTrailMapper $mapper;

	protected function setUp(): void {
		$database     = new MigratedSqliteDatabase(test: $this, tables: ['openregister_audit_trails']);
		$this->mapper = new AuditTrailMapper(
			db: $database->idbConnection(),
			services: new AuditTrailMapperServices(
				container: $this->createMock(ContainerInterface::class),
				logger: new NullLogger(),
				userSession: $this->createMock(IUserSession::class),
				request: $this->createMock(IRequest::class)
			)
		);

		$rows = [
			['object' => 'obj-1', 'action' => 'create', 'run' => 'run-a', 'minute' => 1],
			['object' => 'obj-1', 'action' => 'update', 'run' => null, 'minute' => 2],
			['object' => 'obj-2', 'action' => 'create', 'run' => 'run-a', 'minute' => 3],
			['object' => 'obj-2', 'action' => 'portaliq.submitted', 'run' => null, 'minute' => 4],
			['object' => null, 'action' => 'delete', 'run' => null, 'minute' => 5],
		];
		foreach ($rows as $index => $row) {
			$database->insert(
				'openregister_audit_trails',
				[
					'id'          => $index + 1,
					'uuid'        => sprintf('cccccccc-cccc-4ccc-8ccc-%012d', $index + 1),
					'object_uuid' => $row['object'],
					'action'      => $row['action'],
					'created'     => sprintf('2026-10-14 11:%02d:00', $row['minute']),
					'changed'     => '{}',
					'flow_run'    => $row['run'],
				]
			);
		}
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: int}>
	 */
	public static function filters(): array {
		return [
			'no filter'                  => [[], 5],
			'equality'                   => [['object_uuid' => 'obj-1'], 2],
			'comma list'                 => [['action' => 'create,update'], 3],
			'array list'                 => [['action' => ['create', 'delete']], 3],
			'action prefix'              => [['action' => 'portaliq.*'], 1],
			'IS NULL'                    => [['object_uuid' => 'IS NULL'], 1],
			'IS NOT NULL'                => [['flowRun' => 'IS NOT NULL'], 2],
			'alias'                      => [['flowRun' => 'run-a'], 2],
			'created range'              => [['created' => ['gte' => '2026-10-14 11:02:00', 'lt' => '2026-10-14 11:04:00']], 2],
			'system variable ignored'    => [['_limit' => 1, 'object_uuid' => 'obj-2'], 2],
			'unknown column ignored'     => [['nonsense' => 'x'], 5],
			'two filters'                => [['object_uuid' => 'obj-2', 'action' => 'create'], 1],
			'no match'                   => [['object_uuid' => 'obj-9'], 0],
		];
	}

	/**
	 * The count equals the number of rows the unbounded list returns.
	 *
	 * @param array<string, mixed> $filters  The list filters.
	 * @param int                  $expected The number of matching rows.
	 *
	 * @return void
	 */
	#[DataProvider('filters')]
	public function testTheCountIsTheNumberOfRowsTheListReturns(array $filters, int $expected): void {
		$this->assertCount($expected, $this->mapper->findTrail(ListQuery::unbounded($filters, ['created' => 'DESC'])));
		$this->assertSame($expected, $this->mapper->countTrail($filters));
	}

	public function testAnUnsupportedCreatedOperatorIsRefusedAsByTheList(): void {
		$this->expectException(InvalidArgumentException::class);

		$this->mapper->countTrail(['created' => ['gt' => '2026-10-14 11:00:00']]);
	}
}//end class
