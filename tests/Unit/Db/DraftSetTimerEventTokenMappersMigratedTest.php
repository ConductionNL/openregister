<?php

/**
 * Four small mappers against the tables the app's migrations create.
 *
 * The configuration draft set, timer event, case token and calendar feed token
 * mappers were only reached through mocked query builders. These tests run
 * their queries as SQL on `openregister_config_sets`,
 * `openregister_flow_timer_events`, `openregister_case_tokens` and
 * `openregister_calendar_feeds`: sets newest first narrowed by state, the
 * append-only timer history in time order, and token lookups.
 *
 * It needs a Nextcloud server's classes for the migrated table, like the other
 * MigratedSqliteDatabase tests, so it runs in CI and not in a bare clone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use InvalidArgumentException;
use LogicException;
use OCA\OpenRegister\Db\CalendarFeedToken;
use OCA\OpenRegister\Db\CalendarFeedTokenMapper;
use OCA\OpenRegister\Db\CaseToken;
use OCA\OpenRegister\Db\CaseTokenMapper;
use OCA\OpenRegister\Db\ConfigurationDraftSet;
use OCA\OpenRegister\Db\ConfigurationDraftSetMapper;
use OCA\OpenRegister\Db\FlowTimerEvent;
use OCA\OpenRegister\Db\FlowTimerEventMapper;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\ConfigurationDraftSetMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\FlowTimerEventMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\CaseTokenMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\CalendarFeedTokenMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\ConfigurationDraftSet::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowTimerEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\CaseToken::class)]
#[UsesClass(\OCA\OpenRegister\Db\CalendarFeedToken::class)]
#[UsesClass(\OCA\OpenRegister\Db\LinkColumn::class)]
#[UsesTrait(\OCA\OpenRegister\Db\SelectByColumnTrait::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\HydrationKey::class)]
class DraftSetTimerEventTokenMappersMigratedTest extends TestCase {

	private MigratedSqliteDatabase $database;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase(
			$this,
			[
				'openregister_config_sets',
				'openregister_flow_timer_events',
				'openregister_case_tokens',
				'openregister_calendar_feeds',
			]
		);
	}//end setUp()

	/**
	 * The ids of the given entities, in the order they came back.
	 *
	 * @param array $rows The entities.
	 *
	 * @return int[]
	 */
	private static function ids(array $rows): array {
		return array_map(static fn ($row): int => (int) $row->getId(), $rows);
	}//end ids()

	/**
	 * Sets start open with a uuid and stamps; listed newest first, narrowed by state, capped; found by uuid; save restamps.
	 *
	 * @return void
	 */
	public function testDraftSets(): void {
		$mapper = new ConfigurationDraftSetMapper(db: $this->database->idbConnection());
		$open   = $mapper->createFromArray(data: ['name' => 'one']);
		$done   = $mapper->createFromArray(data: ['name' => 'two', 'state' => ConfigurationDraftSet::STATE_DEPLOYED]);
		$given  = $mapper->createFromArray(data: ['name' => 'three', 'uuid' => 'given-uuid', 'created' => new DateTime('2026-01-02')]);

		self::assertSame(ConfigurationDraftSet::STATE_OPEN, $open->getState());
		self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string) $open->getUuid());
		self::assertNotNull($open->getCreated());
		self::assertSame('given-uuid', $given->getUuid());
		self::assertSame('2026-01-02', $given->getCreated()->format('Y-m-d'));

		self::assertSame(self::ids([$given, $done, $open]), self::ids($mapper->findAllSets()));
		self::assertSame(self::ids([$given, $open]), self::ids($mapper->findAllSets(state: ConfigurationDraftSet::STATE_OPEN)));
		self::assertSame(self::ids([$given]), self::ids($mapper->findAllSets(limit: 1)));
		self::assertSame($done->getId(), $mapper->findByUuid(uuid: (string) $done->getUuid())->getId());

		$given->setUpdated(new DateTime('2000-01-01'));
		$given->setState(ConfigurationDraftSet::STATE_APPROVED);
		$mapper->save(set: $given);
		$saved = $mapper->findByUuid(uuid: 'given-uuid');
		self::assertSame(ConfigurationDraftSet::STATE_APPROVED, $saved->getState());
		self::assertGreaterThan(2000, (int) $saved->getUpdated()->format('Y'));

		$this->expectException(DoesNotExistException::class);
		$mapper->findByUuid(uuid: 'missing');
	}//end testDraftSets()

	/**
	 * A timer event of the given type.
	 *
	 * @param string      $timer   The timer uuid.
	 * @param string      $type    The event type.
	 * @param string|null $created When it was created.
	 *
	 * @return FlowTimerEvent
	 */
	private static function event(string $timer, string $type, ?string $created=null): FlowTimerEvent {
		$event = new FlowTimerEvent();
		$event->setTimerUuid($timer);
		$event->setType($type);
		if ($created !== null) {
			$event->setCreated(new DateTime($created));
		}

		return $event;
	}//end event()

	/**
	 * Events are appended with a creation time and read per timer by time then id; changes and other entities are refused.
	 *
	 * @return void
	 */
	public function testTimerEvents(): void {
		$mapper = new FlowTimerEventMapper(db: $this->database->idbConnection());
		$late   = $mapper->insert(entity: self::event('t-1', 'extend', '2026-01-03'));
		$early  = $mapper->insert(entity: self::event('t-1', 'start', '2026-01-01'));
		$tie    = $mapper->insert(entity: self::event('t-1', 'pause', '2026-01-03'));
		$now    = $mapper->insert(entity: self::event('t-2', 'start'));

		self::assertNotNull($now->getCreated());
		self::assertSame(self::ids([$early, $late, $tie]), self::ids($mapper->findByTimer(timerUuid: 't-1')));
		self::assertSame([], $mapper->findByTimer(timerUuid: 't-9'));

		foreach (['update', 'delete'] as $method) {
			try {
				$mapper->$method($late);
				self::fail($method.' was accepted');
			} catch (LogicException $refusal) {
				self::assertStringContainsString('append-only', $refusal->getMessage());
			}
		}

		$this->expectException(InvalidArgumentException::class);
		$mapper->insert(entity: new CaseToken());
	}//end testTimerEvents()

	/**
	 * Case tokens by token and id (null when absent or empty); an object's tokens newest first.
	 *
	 * @return void
	 */
	public function testCaseTokens(): void {
		$mapper = new CaseTokenMapper(db: $this->database->idbConnection());
		$rows   = [];
		foreach ([['tok-1', 'obj-a', '2026-01-01'], ['tok-2', 'obj-a', '2026-01-03'], ['tok-3', 'obj-b', '2026-01-02']] as [$token, $object, $at]) {
			$row = new CaseToken();
			$row->setToken($token);
			$row->setObjectUuid($object);
			$row->setCreatedAt(new DateTime($at));
			$rows[$token] = $mapper->insert(entity: $row);
		}

		self::assertSame('obj-b', $mapper->findByToken(token: 'tok-3')->getObjectUuid());
		self::assertNull($mapper->findByToken(token: 'tok-9'));
		self::assertNull($mapper->findByToken(token: ''));
		self::assertSame('tok-2', $mapper->findById(id: (int) $rows['tok-2']->getId())->getToken());
		self::assertNull($mapper->findById(id: 999));
		self::assertSame(self::ids([$rows['tok-2'], $rows['tok-1']]), self::ids($mapper->findByObjectUuid(objectUuid: 'obj-a')));
		self::assertSame([], $mapper->findByObjectUuid(objectUuid: 'obj-z'));
	}//end testCaseTokens()

	/**
	 * Feed tokens by token and id (null when absent); a user's feeds newest first.
	 *
	 * @return void
	 */
	public function testCalendarFeedTokens(): void {
		$mapper = new CalendarFeedTokenMapper(db: $this->database->idbConnection());
		$rows   = [];
		foreach ([['feed-1', 'jan'], ['feed-2', 'piet'], ['feed-3', 'jan']] as [$token, $user]) {
			$row = new CalendarFeedToken();
			$row->setToken($token);
			$row->setUserId($user);
			$row->setScopeType('user');
			$row->setScopeId($user);
			$row->setCreatedAt(new DateTime('2026-01-01'));
			$rows[$token] = $mapper->insert(entity: $row);
		}

		self::assertSame('piet', $mapper->findByToken(token: 'feed-2')->getUserId());
		self::assertNull($mapper->findByToken(token: 'feed-9'));
		self::assertSame('feed-3', $mapper->findById(id: (int) $rows['feed-3']->getId())->getToken());
		self::assertNull($mapper->findById(id: 999));
		self::assertSame(self::ids([$rows['feed-3'], $rows['feed-1']]), self::ids($mapper->findByUser(userId: 'jan')));
		self::assertSame([], $mapper->findByUser(userId: 'klaas'));
	}//end testCalendarFeedTokens()
}//end class
