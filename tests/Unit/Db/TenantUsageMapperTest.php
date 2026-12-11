<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use InvalidArgumentException;
use OCA\OpenRegister\Db\TenantUsageMapper;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/**
 * The guard on the per-organisation usage delete.
 *
 * What the delete removes is pinned against a real database by
 * TenantPurgeScopeIntegrationTest. This pins the one thing that needs no
 * database: an empty uuid is refused before any query is built.
 */
class TenantUsageMapperTest extends TestCase {

	/**
	 * An empty or blank uuid never reaches the database.
	 *
	 * @return void
	 */
	public function testDeleteByOrganisationRefusesAnEmptyUuid(): void {
		foreach (['', '   '] as $blank) {
			$db = $this->createMock(IDBConnection::class);
			$db->expects($this->never())->method('getQueryBuilder');

			$mapper = new TenantUsageMapper($db);

			try {
				$mapper->deleteByOrganisation($blank);
				$this->fail('a blank uuid must be refused, not run: "' . $blank . '"');
			} catch (InvalidArgumentException $e) {
				$this->assertStringContainsString('without an organisation uuid', $e->getMessage());
			}
		}

	}//end testDeleteByOrganisationRefusesAnEmptyUuid()

	/**
	 * A purge removes the usage rows of the organisation it names and no other, and says how many went.
	 *
	 * @return void
	 */
	public function testDeleteByOrganisationRemovesOnlyThatOrganisationsRows(): void {
		$database = new \OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase(test: $this, tables: ['openregister_tenant_usage']);
		$rows = [
			['org-purged', '2026-11-01 00:00:00', 10, 100],
			['org-purged', '2026-12-01 00:00:00', 20, 200],
			['org-kept', '2026-12-01 00:00:00', 30, 300],
		];
		foreach ($rows as [$organisation, $period, $requests, $bytes]) {
			$database->insert(
				'openregister_tenant_usage',
				['organisation_uuid' => $organisation, 'period' => $period, 'request_count' => $requests, 'bandwidth_bytes' => $bytes]
			);
		}

		$mapper = new TenantUsageMapper($database->idbConnection());

		$this->assertSame(2, $mapper->deleteByOrganisation('org-purged'));
		$left = $database->connection()->fetchAllAssociative('SELECT organisation_uuid, request_count FROM openregister_tenant_usage');
		$this->assertSame([['organisation_uuid' => 'org-kept', 'request_count' => 30]], array_map(static fn (array $row): array => ['organisation_uuid' => $row['organisation_uuid'], 'request_count' => (int)$row['request_count']], $left));
		$this->assertSame(0, $mapper->deleteByOrganisation('org-purged'), 'a second purge finds nothing');
	}//end testDeleteByOrganisationRemovesOnlyThatOrganisationsRows()
}//end class
