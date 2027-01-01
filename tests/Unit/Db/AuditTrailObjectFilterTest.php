<?php

/**
 * The audit list's `object` filter takes the object's id or its UUID.
 *
 * The audit page's object field sends a UUID. Compared with the integer
 * `object` column it matched nothing on MySQL and failed the whole list on
 * PostgreSQL ("invalid input syntax for type integer"); a non-numeric value
 * now reads `object_uuid`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-the-audit-trail-page-browses-filters-and-exports-entries-req-ads-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

class AuditTrailObjectFilterTest extends TestCase {

	private MigratedSqliteDatabase $database;

	private AuditTrailMapper $mapper;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase($this, ['openregister_audit_trails']);

		$this->mapper = new AuditTrailMapper(
			db: $this->database->idbConnection(),
			services: new AuditTrailMapperServices(container: $this->createMock(ContainerInterface::class), logger: new NullLogger(), userSession: $this->createMock(IUserSession::class), request: $this->createMock(IRequest::class))
		);

		$rows = [
			[1, 41, '11111111-1111-4111-8111-111111111111'],
			[2, 41, '11111111-1111-4111-8111-111111111111'],
			[3, 42, '22222222-2222-4222-8222-222222222222'],
		];
		foreach ($rows as [$id, $object, $objectUuid]) {
			$this->database->insert(
				'openregister_audit_trails',
				[
					'id' => $id,
					'uuid' => sprintf('aaaaaaaa-aaaa-4aaa-8aaa-%012d', $id),
					'object' => $object,
					'object_uuid' => $objectUuid,
					'action' => 'update',
					'created' => sprintf('2026-12-05 10:%02d:00', $id),
					'changed' => '{}',
				]
			);
		}
	}//end setUp()

	/**
	 * The ids of the rows a filter keeps.
	 *
	 * @param array<string, mixed> $filters The filters.
	 *
	 * @return array<int, int>
	 */
	private function ids(array $filters): array {
		return array_map(
			static fn (AuditTrail $row): int => (int)$row->getId(),
			$this->mapper->findTrail(ListQuery::unbounded($filters, ['id' => 'ASC']))
		);
	}//end ids()

	public function testAnObjectUuidFiltersOnTheUuidColumn(): void {
		$this->assertSame([1, 2], $this->ids(['object' => '11111111-1111-4111-8111-111111111111']));
	}//end testAnObjectUuidFiltersOnTheUuidColumn()

	public function testAnObjectIdStillFiltersOnTheIdColumn(): void {
		$this->assertSame([3], $this->ids(['object' => '42']));
		$this->assertSame([3], $this->ids(['object' => 42]));
	}//end testAnObjectIdStillFiltersOnTheIdColumn()
}//end class
