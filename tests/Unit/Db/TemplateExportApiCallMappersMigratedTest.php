<?php

/**
 * The record template, subject export and API call mappers against their migrated tables.
 *
 * RecordTemplateMapper, SubjectExportMapper and ApiCallRecordMapper were only
 * reached through mocked query builders or the services above them. These
 * tests run their queries as SQL on the tables the migrations create: record
 * templates a user can reach (own, public or shared) newest first and narrowed
 * by register and schema, stamped on insert and update; subject exports created
 * from arrays with uuid, status and times filled in, found by id and uuid and
 * restamped on save; API calls counted per key (a second call adds to the same
 * row), listed per period and version by call count, their callers per route
 * prefix summed and counted, and pruned.
 *
 * It needs a Nextcloud server's classes for the migrated table, like the other
 * MigratedSqliteDatabase tests, so it runs in CI and not in a bare clone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Kernel\Contracts\Core\RouteCallWindow;
use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Db\ApiCall\ApiCallPeriod;
use OCA\OpenRegister\Db\ApiCallKey;
use OCA\OpenRegister\Db\ApiCallRecord;
use OCA\OpenRegister\Db\ApiCallRecordMapper;
use OCA\OpenRegister\Db\ApiCallRoute;
use OCA\OpenRegister\Db\RecordTemplate;
use OCA\OpenRegister\Db\RecordTemplateMapper;
use OCA\OpenRegister\Db\SchemaChangelog;
use OCA\OpenRegister\Db\SubjectExport;
use OCA\OpenRegister\Db\SubjectExportMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\RecordTemplateMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\SubjectExportMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\ApiCallRecordMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\RecordTemplate::class)]
#[UsesClass(\OCA\OpenRegister\Db\SubjectExport::class)]
#[UsesClass(\OCA\OpenRegister\Db\ApiCallRecord::class)]
#[UsesClass(\OCA\OpenRegister\Db\ApiCallKey::class)]
#[UsesClass(\OCA\OpenRegister\Db\ApiCall\ApiCallPeriod::class)]
#[UsesClass(\OCA\OpenRegister\Db\ApiCall\ApiCallTally::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\RouteCallWindow::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaChangelog::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\HydrationKey::class)]
#[UsesClass(\OCA\OpenRegister\Db\ApiCallRoute::class)]
class TemplateExportApiCallMappersMigratedTest extends TestCase {

	private MigratedSqliteDatabase $database;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase(
			$this,
			['openregister_record_templates', 'openregister_subject_exports', 'openregister_api_calls']
		);
	}//end setUp()

	/**
	 * Store a record template and backdate its creation time.
	 *
	 * @param RecordTemplateMapper $mapper  The mapper.
	 * @param string               $name    The template name.
	 * @param string               $owner   The owner.
	 * @param string               $created The creation time to store.
	 * @param array                $extra   Public flag, shares, register and schema.
	 *
	 * @return RecordTemplate
	 */
	private function template(RecordTemplateMapper $mapper, string $name, string $owner, string $created, array $extra=[]): RecordTemplate {
		$row = new RecordTemplate();
		$row->setName($name);
		$row->setOwner($owner);
		$row->setRegister($extra['register'] ?? 'r1');
		$row->setSchema($extra['schema'] ?? 's1');
		$row->setIsPublic($extra['public'] ?? false);
		if (isset($extra['shared']) === true) {
			$row->setSharedWith($extra['shared']);
		}

		$stored = $mapper->insert($row);
		$this->database->connection()->executeStatement(
			'UPDATE openregister_record_templates SET created = ? WHERE id = ?',
			[$created, $stored->getId()]
		);
		return $stored;
	}//end template()

	/**
	 * A user reaches own, public and shared templates newest first; register and schema narrow them.
	 *
	 * @return void
	 */
	public function testRecordTemplatesReachableNarrowedAndStamped(): void {
		$mapper = new RecordTemplateMapper(db: $this->database->idbConnection());
		$mine   = $this->template($mapper, 'mine', 'alice', '2026-01-01 10:00:00');
		$this->template($mapper, 'public', 'bob', '2026-01-02 10:00:00', ['public' => true, 'schema' => 's2']);
		$this->template($mapper, 'shared', 'bob', '2026-01-03 10:00:00', ['shared' => ['groups' => ['team']], 'register' => 'r2']);
		$this->template($mapper, 'private', 'bob', '2026-01-04 10:00:00');

		$names = static fn (array $rows): array => array_map(static fn (RecordTemplate $row): string => (string) $row->getName(), $rows);
		self::assertSame(['shared', 'public', 'mine'], $names($mapper->findCandidates(userId: 'alice')));
		self::assertSame(['private', 'shared', 'public'], $names($mapper->findCandidates(userId: 'bob')));
		self::assertSame(['public', 'mine'], $names($mapper->findCandidates(userId: 'alice', query: new ListQuery(filters: ['register' => 'r1']))));
		self::assertSame(['mine'], $names($mapper->findCandidates(userId: 'alice', query: new ListQuery(filters: ['register' => 'r1', 'schema' => 's1']))));
		self::assertSame(['shared', 'public', 'mine'], $names($mapper->findCandidates(userId: 'alice', query: new ListQuery(filters: ['register' => '', 'schema' => null]))));

		self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string) $mine->getUuid());
		self::assertNotNull($mine->getUpdated());
		$found = $mapper->findByUuid(uuid: (string) $mine->getUuid());
		self::assertSame('2026-01-01', $found->getCreated()->format('Y-m-d'));
		$found->setUpdated(new DateTime('2020-01-01 00:00:00'));
		$found->setName('renamed');
		self::assertNotSame('2020', $mapper->update($found)->getUpdated()->format('Y'));
		self::assertSame('renamed', $mapper->findByUuid(uuid: (string) $mine->getUuid())->getName());

		$given = new RecordTemplate();
		$given->setUuid('given-uuid');
		$given->setName('given');
		$given->setOwner('carol');
		$given->setRegister('r1');
		$given->setSchema('s1');
		self::assertSame('given-uuid', $mapper->insert($given)->getUuid());

		$this->expectException(DoesNotExistException::class);
		$mapper->findByUuid(uuid: 'missing');
	}//end testRecordTemplatesReachableNarrowedAndStamped()

	/**
	 * Insert and update refuse any other entity.
	 *
	 * @return void
	 */
	public function testRecordTemplateMapperRefusesOtherEntities(): void {
		$mapper  = new RecordTemplateMapper(db: $this->database->idbConnection());
		$refused = 0;
		// The foreign entity carries an id, so update() would otherwise reach the query.
		$foreign = new SchemaChangelog();
		$foreign->setId(1);
		foreach (['insert', 'update'] as $write) {
			try {
				$mapper->$write($foreign);
			} catch (InvalidArgumentException) {
				$refused++;
			}
		}

		self::assertSame(2, $refused);
	}//end testRecordTemplateMapperRefusesOtherEntities()

	/**
	 * An export is created with uuid, pending status and times unless given; found by id and uuid; save restamps.
	 *
	 * @return void
	 */
	public function testSubjectExportsCreatedFoundAndSaved(): void {
		$mapper  = new SubjectExportMapper(db: $this->database->idbConnection());
		$created = $mapper->createFromArray(data: ['subject' => 'bsn-1', 'requestedBy' => 'alice']);
		self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string) $created->getUuid());
		self::assertSame(SubjectExport::STATUS_PENDING, $created->getStatus());
		self::assertNotNull($created->getCreated());
		self::assertNotNull($created->getUpdated());

		$given = $mapper->createFromArray(
			data: ['subject' => 'bsn-2', 'uuid' => 'given-uuid', 'status' => SubjectExport::STATUS_READY, 'created' => new DateTime('2020-01-01 00:00:00')]
		);
		self::assertSame('given-uuid', $given->getUuid());
		self::assertSame(SubjectExport::STATUS_READY, $given->getStatus());
		self::assertSame('2020', $given->getCreated()->format('Y'));
		self::assertNotSame('2020', $given->getUpdated()->format('Y'));

		self::assertSame('bsn-1', $mapper->find(id: (int) $created->getId())->getSubject());
		self::assertSame('bsn-2', $mapper->findByUuid(uuid: 'given-uuid')->getSubject());
		self::assertSame('ready', $mapper->findByUuid(uuid: 'given-uuid')->getStatus());

		$given->setObjectCount(7);
		$given->setUpdated(new DateTime('2020-01-01 00:00:00'));
		self::assertNotSame('2020', $mapper->save(export: $given)->getUpdated()->format('Y'));
		self::assertSame(7, $mapper->find(id: (int) $given->getId())->getObjectCount());

		$missing = 0;
		foreach ([static fn () => $mapper->find(id: 999), static fn () => $mapper->findByUuid(uuid: 'missing')] as $lookup) {
			try {
				$lookup();
			} catch (DoesNotExistException) {
				$missing++;
			}
		}

		self::assertSame(2, $missing);
	}//end testSubjectExportsCreatedFoundAndSaved()

	/**
	 * Calls count per full key into one row; a period lists by call count, narrowed by version and capped.
	 *
	 * @return void
	 */
	public function testApiCallsCountedAndListedPerPeriod(): void {
		$mapper = new ApiCallRecordMapper(db: $this->database->idbConnection());
		$first  = new DateTime('2026-01-01 10:00:00');
		$later  = new DateTime('2026-01-05 10:00:00');

		self::assertTrue($mapper->count(key: new ApiCallKey('alice', new ApiCallRoute('/api/objects', 'GET'), '1'), moment: $first));
		self::assertTrue($mapper->count(key: new ApiCallKey('alice', new ApiCallRoute('/api/objects', 'GET'), '1'), moment: $later, calls: 4));
		self::assertTrue($mapper->count(key: new ApiCallKey('alice', new ApiCallRoute('/api/objects', 'GET'), '1'), moment: $later, calls: 0));
		self::assertTrue($mapper->count(key: new ApiCallKey('alice', new ApiCallRoute('/api/objects', 'POST'), '1'), moment: $first, calls: 2));
		self::assertTrue($mapper->count(key: new ApiCallKey('alice', new ApiCallRoute('/api/objects', 'GET'), '2'), moment: $first, calls: 3));
		self::assertTrue($mapper->count(key: new ApiCallKey('alice', new ApiCallRoute('/api/objects', 'GET'), '1', 'cli'), moment: $first, calls: 9));

		$rows = $this->database->connection()->fetchAllAssociative('SELECT method, api_version, client, call_count, first_seen, last_seen FROM openregister_api_calls ORDER BY id');
		self::assertCount(4, $rows);
		self::assertSame(6, (int) $rows[0]['call_count']);
		self::assertSame('2026-01-01 10:00:00', $rows[0]['first_seen']);
		self::assertSame('2026-01-05 10:00:00', $rows[0]['last_seen']);

		$counts = static fn (array $found): array => array_map(static fn (ApiCallRecord $row): int => (int) $row->getCallCount(), $found);
		self::assertSame([9, 6, 3, 2], $counts($mapper->findInPeriod(period: new ApiCallPeriod(from: new DateTime('2026-01-01'), to: new DateTime('2026-01-06')))));
		self::assertSame([3], $counts($mapper->findInPeriod(period: new ApiCallPeriod(from: new DateTime('2026-01-01'), to: new DateTime('2026-01-06'), apiVersion: '2'))));
		self::assertSame([9, 6], $counts($mapper->findInPeriod(period: new ApiCallPeriod(from: new DateTime('2026-01-01'), to: new DateTime('2026-01-06'), apiVersion: '', limit: 2))));
		self::assertSame([9], $counts($mapper->findInPeriod(period: new ApiCallPeriod(from: new DateTime('2026-01-01'), to: new DateTime('2026-01-06'), limit: 0))));
		self::assertSame([6], $counts($mapper->findInPeriod(period: new ApiCallPeriod(from: new DateTime('2026-01-02'), to: new DateTime('2026-01-06')))));
		self::assertSame([6], $counts($mapper->findInPeriod(period: new ApiCallPeriod(from: $later, to: $later))));
		self::assertSame([9, 3, 2], $counts($mapper->findInPeriod(period: new ApiCallPeriod(from: new DateTime('2025-12-01'), to: new DateTime('2026-01-02')))));
	}//end testApiCallsCountedAndListedPerPeriod()

	/**
	 * Callers of a route prefix (the route itself or below it, never a sibling) are summed, ordered and counted; prune drops old rows.
	 *
	 * @return void
	 */
	public function testApiCallersOfRoutesSummedCountedAndPruned(): void {
		$mapper = new ApiCallRecordMapper(db: $this->database->idbConnection());
		$at     = new DateTime('2026-01-05 10:00:00');
		$mapper->count(key: new ApiCallKey('alice', new ApiCallRoute('/api/objects', 'GET'), '1'), moment: $at, calls: 2);
		$mapper->count(key: new ApiCallKey('alice', new ApiCallRoute('/api/objects/42', 'PUT'), '1'), moment: new DateTime('2026-01-06 10:00:00'), calls: 3);
		$mapper->count(key: new ApiCallKey('bob', new ApiCallRoute('/api/objects/7', 'GET'), '1'), moment: $at, calls: 5);
		$mapper->count(key: new ApiCallKey('carol', new ApiCallRoute('/api/objectsX', 'GET'), '1'), moment: $at, calls: 50);
		$mapper->count(key: new ApiCallKey('dave', new ApiCallRoute('/api/objects', 'GET'), '1'), moment: new DateTime('2025-01-01'), calls: 70);
		$mapper->count(key: new ApiCallKey('erin', new ApiCallRoute('/api/objects', 'GET'), '1'), moment: $at, calls: 5);
		$mapper->count(key: new ApiCallKey('frank', new ApiCallRoute('/api/obj%cts', 'GET'), '1'), moment: $at, calls: 80);

		$from    = new DateTime('2026-01-01');
		$callers = $mapper->findCallersOfRoutes(window: new RouteCallWindow(prefixes: ['/api/objects', '/api/objects'], from: $from));
		self::assertSame(['alice', 'bob', 'erin'], array_column($callers, 'principal'));
		self::assertSame([5, 5, 5], array_column($callers, 'calls'));
		self::assertSame((new DateTime('2026-01-06 10:00:00'))->format(DATE_ATOM), $callers[0]['lastSeen']);
		self::assertSame(['alice'], array_column($mapper->findCallersOfRoutes(window: new RouteCallWindow(prefixes: ['/api/objects'], from: $from), limit: 1), 'principal'));
		self::assertSame(['alice'], array_column($mapper->findCallersOfRoutes(window: new RouteCallWindow(prefixes: ['/api/objects'], from: $from), limit: 0), 'principal'));
		self::assertSame([], $mapper->findCallersOfRoutes(window: new RouteCallWindow(prefixes: [], from: $from)));

		self::assertSame(3, $mapper->countCallersOfRoutes(window: new RouteCallWindow(prefixes: ['/api/objects'], from: $from)));
		self::assertSame(4, $mapper->countCallersOfRoutes(window: new RouteCallWindow(prefixes: ['/api/objects', '/api/objectsX'], from: $from)));
		self::assertSame(0, $mapper->countCallersOfRoutes(window: new RouteCallWindow(prefixes: [], from: $from)));
		self::assertSame(1, $mapper->countCallersOfRoutes(window: new RouteCallWindow(prefixes: ['/api/obj%cts'], from: $from)));

		self::assertSame(0, $mapper->pruneBefore(before: new DateTime('2025-01-01 00:00:00')));
		self::assertSame(1, $mapper->pruneBefore(before: new DateTime('2026-01-01')));
		self::assertSame(0, $mapper->pruneBefore(before: new DateTime('2026-01-01')));
		self::assertSame(3, $mapper->countCallersOfRoutes(window: new RouteCallWindow(prefixes: ['/api/objects'], from: new DateTime('2000-01-01'))));
	}//end testApiCallersOfRoutesSummedCountedAndPruned()
}//end class
