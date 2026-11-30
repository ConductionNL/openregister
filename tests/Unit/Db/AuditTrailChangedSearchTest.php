<?php

/**
 * The audit trail's search on `changed` runs through the platform's LIKE operator.
 *
 * Found live on PostgreSQL: `changed` is a json column there and a plain
 * `changed LIKE ?` fails with "operator does not exist: json ~~ unknown", so
 * every reader of the search (hermiq's run analytics) answered 500.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * The search term on `changed`, over a migrated SQLite table.
 */
class AuditTrailChangedSearchTest extends TestCase {

	/**
	 * The migrated database.
	 *
	 * @var MigratedSqliteDatabase
	 */
	private MigratedSqliteDatabase $database;

	/**
	 * The mapper under test.
	 *
	 * @var AuditTrailMapper
	 */
	private AuditTrailMapper $mapper;

	/**
	 * Three entries: two runs of different agents and one with a literal percent sign.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase(test: $this, tables: ['openregister_audit_trails']);
		$this->mapper   = new AuditTrailMapper(
			db: $this->database->idbConnection(),
			services: new AuditTrailMapperServices(
				container: $this->createMock(originalClassName: ContainerInterface::class),
				logger: new NullLogger(),
				userSession: $this->createMock(originalClassName: IUserSession::class),
				request: $this->createMock(originalClassName: IRequest::class)
			)
		);

		$changed = [
			1 => '{"agentId":"Agent-ONE","status":"ok"}',
			2 => '{"agentId":"agent-two","status":"ok"}',
			3 => '{"note":"100% done"}',
		];
		foreach ($changed as $id => $json) {
			$this->database->insert(
				table: 'openregister_audit_trails',
				row: [
					'id'          => $id,
					'uuid'        => sprintf('cccccccc-cccc-4ccc-8ccc-%012d', $id),
					'object_uuid' => 'obj-' . $id,
					'action'      => 'run',
					'created'     => sprintf('2026-11-28 11:%02d:00', $id),
					'changed'     => $json,
				]
			);
		}
	}//end setUp()

	/**
	 * The ids the search finds, in id order.
	 *
	 * @param string $search The term.
	 *
	 * @return array<int, int>
	 */
	private function ids(string $search): array {
		$rows = $this->mapper->findAll(filters: ['action' => ['run']], sort: ['id' => 'ASC'], search: $search);

		return array_map(static fn (AuditTrail $row): int => (int)$row->getId(), $rows);
	}//end ids()

	/**
	 * A term inside the JSON finds its entry, ignoring case.
	 *
	 * @return void
	 */
	public function testATermInsideChangedFindsItsEntryIgnoringCase(): void {
		$this->assertSame(expected: [1], actual: $this->ids(search: 'agent-one'));
		$this->assertSame(expected: [2], actual: $this->ids(search: 'AGENT-TWO'));
	}//end testATermInsideChangedFindsItsEntryIgnoringCase()

	/**
	 * A percent sign in the term is matched literally, not as a wildcard.
	 *
	 * @return void
	 */
	public function testAPercentSignIsMatchedLiterally(): void {
		$this->assertSame(expected: [3], actual: $this->ids(search: '100%'));
		$this->assertSame(expected: [], actual: $this->ids(search: 'agent%two'));
	}//end testAPercentSignIsMatchedLiterally()

	/**
	 * Without a term every entry of the action comes back.
	 *
	 * @return void
	 */
	public function testNoTermAddsNoCondition(): void {
		$this->assertSame(expected: [1, 2, 3], actual: $this->ids(search: ''));
	}//end testNoTermAddsNoCondition()
}//end class
