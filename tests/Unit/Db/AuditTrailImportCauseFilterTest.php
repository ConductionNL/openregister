<?php

/**
 * Filtering the audit trail on cause and run returns exactly one load's entries.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * Scenario: eight hundred records changed by one load.
 */
class AuditTrailImportCauseFilterTest extends TestCase {

	private const RUN = 'import-run-1';

	private const OTHER_RUN = 'import-run-2';

	private AuditTrailMapper $mapper;

	protected function setUp(): void {
		$database     = new MigratedSqliteDatabase(test: $this, tables: ['openregister_audit_trails']);
		$this->mapper = new AuditTrailMapper(
			db: $database->idbConnection(),
			services: new AuditTrailMapperServices(container: $this->createMock(ContainerInterface::class), logger: new NullLogger(), userSession: $this->createMock(IUserSession::class), request: $this->createMock(IRequest::class))
		);

		$id = 0;
		$add = function (string $cause, ?string $run, int $count) use ($database, &$id): void {
			for ($i = 0; $i < $count; $i++) {
				$id++;
				$database->insert(
					'openregister_audit_trails',
					[
						'id'          => $id,
						'uuid'        => sprintf('cccccccc-cccc-4ccc-8ccc-%012d', $id),
						'object_uuid' => 'obj-' . $id,
						'action'      => 'update',
						'created'     => '2026-10-14 11:00:00',
						'changed'     => '{}',
						'cause'       => $cause,
						'cause_run'   => $run,
					]
				);
			}
		};

		$add('import', self::RUN, 800);
		$add('import', self::OTHER_RUN, 5);
		$add('person', null, 7);
		$add('cascade', self::RUN, 3);
	}

	/**
	 * The load's eight hundred entries come back, and no others.
	 *
	 * @return void
	 */
	public function testTheLoadsEntriesAreReturnedAndNoOthers(): void {
		$filters = ['cause' => 'import', 'cause_run' => self::RUN];
		$rows    = $this->mapper->findTrail(ListQuery::unbounded($filters, ['id' => 'ASC']));

		$this->assertCount(800, $rows);
		foreach ($rows as $row) {
			$this->assertSame('import', $row->getCause());
			$this->assertSame(self::RUN, $row->getCauseRun());
		}

		$this->assertSame(800, $this->mapper->countTrail($filters));
	}
}//end class
