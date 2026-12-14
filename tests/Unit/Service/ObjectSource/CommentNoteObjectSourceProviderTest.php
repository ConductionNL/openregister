<?php

/**
 * Tests for CommentNoteObjectSourceProvider: the acting user's own notes on
 * objects as `nc-note` virtual objects.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-source-providers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Db\MagicMapper\MagicCrossTableReaderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ObjectSource\CommentNoteObjectSourceProvider;
use OCA\OpenRegister\Service\ObjectSource\SourcedTable;
use OCP\App\IAppManager;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The acting user's notes, newest first, with the noted object's title.
 */
class CommentNoteObjectSourceProviderTest extends TestCase {

	/**
	 * The named parameters the last query bound, in order.
	 *
	 * @var array<int, mixed>
	 */
	private array $bound = [];

	/**
	 * The uuid chunks the noted-object lookup was asked for, in order.
	 *
	 * @var array<int, array<int, string>>
	 */
	private array $lookedUp = [];

	/**
	 * How many comment queries ran.
	 *
	 * @var int
	 */
	private int $queries = 0;

	/**
	 * A provider over the given comment rows and noted objects.
	 *
	 * @param array<int, array<string, mixed>> $comments The comment rows the query returns.
	 * @param array<int, ObjectEntity>         $objects  The objects the uuid lookup finds.
	 * @param bool                             $loggedIn Whether a user is signed in.
	 * @param bool                             $dbFails  Whether the query throws.
	 *
	 * @return CommentNoteObjectSourceProvider The provider under test.
	 */
	private function provider(array $comments, array $objects = [], bool $loggedIn = true, bool $dbFails = false, bool $lookupFails = false): CommentNoteObjectSourceProvider {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturnCallback(fn (string $app): bool => $app === 'comments');

		$userSession = $this->createMock(IUserSession::class);
		$user = null;
		if ($loggedIn === true) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn('wouter.dijkstra');
		}

		$userSession->method('getUser')->willReturn($user);

		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturn('1 = 1');

		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn($comments);

		$qb = $this->createMock(IQueryBuilder::class);
		foreach (['select', 'from', 'where', 'andWhere', 'orderBy', 'addOrderBy', 'setMaxResults'] as $method) {
			$qb->method($method)->willReturnSelf();
		}

		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(function (mixed $value): string {
			$this->bound[] = $value;
			return ':p' . count($this->bound);
		});
		if ($dbFails === true) {
			$qb->method('executeQuery')->willThrowException(new RuntimeException('no table'));
		} else {
			$qb->method('executeQuery')->willReturnCallback(function () use ($result): IResult {
				$this->queries++;
				return $result;
			});
		}

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		$reader = $this->createMock(MagicCrossTableReaderInterface::class);
		$reader->method('findMultipleAcrossAllMagicTables')->willReturnCallback(function (array $uuids) use ($objects, $lookupFails): array {
			$this->lookedUp[] = $uuids;
			if ($lookupFails === true) {
				throw new RuntimeException('magic tables unreadable');
			}

			return array_values(array_filter($objects, fn (ObjectEntity $o): bool => in_array($o->getUuid(), $uuids, true)));
		});

		return new CommentNoteObjectSourceProvider(
			appManager: $appManager,
			db: $db,
			userSession: $userSession,
			objects: $reader,
			logger: new NullLogger(),
		);
	}//end provider()

	/**
	 * The register and schema the provider is bound to.
	 *
	 * @return SourcedTable The bound source.
	 */
	private function source(): SourcedTable {
		$register = new Register();
		$register->setId(7);
		$schema = new Schema();
		$schema->setId(70);

		return new SourcedTable(table: new RegisterSchema(register: $register, schema: $schema));
	}//end source()

	/**
	 * A noted object.
	 *
	 * @param string $uuid The object's uuid.
	 * @param string $name The object's title.
	 *
	 * @return ObjectEntity The object.
	 */
	private static function object(string $uuid, string $name): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setName($name);
		$object->setRegister('3');
		$object->setSchema('12');

		return $object;
	}//end object()

	/**
	 * A note row carries its text, its object's title and location, and an ISO moment.
	 *
	 * @return void
	 */
	public function testNotesCarryTheirObjectTitle(): void {
		$provider = $this->provider(
			comments: [
				['id' => 42, 'message' => 'Koepel vraagt om eerdere invoering', 'object_id' => 'case-1', 'creation_timestamp' => '2026-12-03 09:15:00'],
				['id' => 41, 'message' => 'Losse notitie', 'object_id' => 'gone', 'creation_timestamp' => '2026-12-02 08:00:00'],
			],
			objects: [self::object(uuid: 'case-1', name: 'MVZ-2026-4021 Wet digitale toegang overheid')]
		);

		$rows = array_map(fn (ObjectEntity $o): array => $o->getObject(), $provider->findAll($this->source()));

		$this->assertCount(2, $rows);
		$this->assertSame('42', $rows[0]['id']);
		$this->assertSame('Koepel vraagt om eerdere invoering', $rows[0]['message']);
		$this->assertSame('MVZ-2026-4021 Wet digitale toegang overheid', $rows[0]['objectTitle']);
		$this->assertSame(3, $rows[0]['registerId']);
		$this->assertSame(12, $rows[0]['schemaId']);
		$this->assertSame('2026-12-03T09:15:00+00:00', $rows[0]['created']);
		$this->assertSame('', $rows[1]['objectTitle']);
		$this->assertNull($rows[1]['registerId']);
	}//end testNotesCarryTheirObjectTitle()

	/**
	 * The query reads only the acting user's comments on OpenRegister objects.
	 *
	 * @return void
	 */
	public function testReadsOnlyTheActingUsersOwnNotes(): void {
		$provider = $this->provider(comments: []);
		$provider->findAll($this->source());

		$this->assertSame(['openregister', 'users', 'wouter.dijkstra', 'comment'], $this->bound);
	}//end testReadsOnlyTheActingUsersOwnNotes()

	/**
	 * Find by comment id; the count is of every note.
	 *
	 * @return void
	 */
	public function testFindAndCount(): void {
		$provider = $this->provider(comments: [
			['id' => 5, 'message' => 'a', 'object_id' => 'x', 'creation_timestamp' => '2026-12-01 10:00:00'],
			['id' => 6, 'message' => 'b', 'object_id' => 'y', 'creation_timestamp' => '2026-12-01 11:00:00'],
		]);

		$this->assertSame('b', $provider->find($this->source(), '6')?->getObject()['message']);
		$this->assertNull($provider->find($this->source(), '99'));
		$this->assertSame(2, $provider->count($this->source()));
	}//end testFindAndCount()

	/**
	 * A one-note page looks up that note's object only, and the count looks up none: the lookup scans every
	 * magic table, so a 'my notes' widget read of one note must not pay it for every note.
	 *
	 * @return void
	 */
	public function testAPageLooksUpOnlyItsOwnObjects(): void {
		$comments = [];
		$objects  = [];
		for ($i = 60; $i > 0; $i--) {
			$comments[] = ['id' => $i, 'message' => 'n' . $i, 'object_id' => 'case-' . $i, 'creation_timestamp' => '2026-12-01 10:00:00'];
			$objects[]  = self::object(uuid: 'case-' . $i, name: 'Case ' . $i);
		}

		$provider = $this->provider(comments: $comments, objects: $objects);

		$page = $provider->findAll($this->source(), ['limit' => 1]);
		$this->assertCount(1, $page);
		$this->assertSame('Case 60', $page[0]->getObject()['objectTitle']);
		$this->assertSame([['case-60']], $this->lookedUp);

		$this->assertSame(60, $provider->count($this->source(), ['limit' => 1]));
		$this->assertSame([['case-60']], $this->lookedUp, 'count reads no titles');

		$this->assertSame('Case 2', $provider->findAll($this->source(), ['limit' => 1, 'offset' => 58])[0]->getObject()['objectTitle']);
		$this->assertSame('n7', $provider->find($this->source(), '7')?->getObject()['message']);
		$this->assertSame([['case-60'], ['case-2'], ['case-7']], $this->lookedUp);
		$this->assertSame(1, $this->queries, 'the comments are read once per request');
	}//end testAPageLooksUpOnlyItsOwnObjects()

	/**
	 * Nobody signed in, or a failing read, is an empty list.
	 *
	 * @return void
	 */
	public function testFailsClosedToEmpty(): void {
		$this->assertSame([], $this->provider(comments: [['id' => 1]], loggedIn: false)->findAll($this->source()));
		$this->assertSame([], $this->provider(comments: [], dbFails: true)->findAll($this->source()));
	}//end testFailsClosedToEmpty()

	/**
	 * The provider id and its gate on the comments app.
	 *
	 * @return void
	 */
	public function testIdAndGate(): void {
		$provider = $this->provider(comments: []);

		$this->assertSame('notes-source', $provider->getId());
		$this->assertTrue($provider->isEnabled());
	}//end testIdAndGate()
	/**
	 * A failing object lookup costs only the titles: the notes still come back.
	 *
	 * @return void
	 */
	public function testAFailingObjectLookupStillListsTheNotes(): void {
		$provider = $this->provider(
			comments: [['id' => 42, 'message' => 'Notitie', 'object_id' => 'case-1', 'creation_timestamp' => '2026-12-03 09:15:00']],
			objects: [self::object(uuid: 'case-1', name: 'Zaak')],
			lookupFails: true
		);

		$rows = array_map(fn (ObjectEntity $o): array => $o->getObject(), $provider->findAll($this->source()));

		$this->assertCount(1, $rows);
		$this->assertSame('Notitie', $rows[0]['message']);
		$this->assertSame('', $rows[0]['objectTitle']);
		$this->assertSame([['case-1']], $this->lookedUp);
	}//end testAFailingObjectLookupStillListsTheNotes()
}//end class
