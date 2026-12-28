<?php

/**
 * FollowUpAndAlertQueriesTest
 *
 * Direct tests of three mapper queries no test called, read off a recording
 * query builder: TimelineEntryMapper::findOpenFollowUps and
 * ::deleteForComment, and ViewMapper::findWithAlerts.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Tenancy\MapperTenancy;
use OCA\OpenRegister\Notifications\Db\TimelineEntryMapper;
use OCA\OpenRegister\Notifications\Db\TimelineEntryScope;
use OCA\OpenRegister\Search\Db\ViewMapper;
use OCA\OpenRegister\Search\Db\ViewMapperAccess;
use OCA\OpenRegister\Tests\Unit\Db\RecordingQueryBuilderTrait;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Open follow-ups, a comment's entries and alerting views, as their mappers query them.
 */
class FollowUpAndAlertQueriesTest extends TestCase {
	use RecordingQueryBuilderTrait;

	/**
	 * A recording connection, with an empty log.
	 *
	 * @return IDBConnection
	 */
	private function database(): IDBConnection {
		$this->queryLog = [];
		$this->builderCount = 0;
		$this->parameterCount = 0;
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn () => $this->recordingBuilder());
		$db->method('escapeLikeParameter')->willReturnCallback(static fn (string $value): string => addcslashes($value, '\\_%'));

		return $db;
	}//end database()

	/**
	 * The recorded calls, one per line.
	 *
	 * @return string
	 */
	private function log(): string {
		return implode("\n", $this->queryLog);
	}//end log()

	/**
	 * Open follow-ups oldest first, limited, on the scope's objects, not withdrawn, of the kind, visible to the reader's groups.
	 *
	 * @return void
	 */
	public function testOpenFollowUpsAreScopedAndOldestFirst(): void {
		$mapper = new TimelineEntryMapper($this->database());
		$this->queuedRows = [[['id' => 1, 'follow_up' => 'open'], ['id' => 2, 'follow_up' => 'open']]];

		$found = $mapper->findOpenFollowUps(new TimelineEntryScope(objectUuids: ['obj-1'], kind: 'call', limit: 25), ['kcc']);

		$this->assertSame([1, 2], array_map(static fn ($entry) => $entry->getId(), $found));
		$log = $this->log();
		$this->assertStringContainsString('eq(follow_up, :p1, NULL)', $log);
		$this->assertStringContainsString(':p1 = open', $log);
		$this->assertStringContainsString('orderBy(created, ASC)', $log);
		$this->assertStringContainsString('setMaxResults(25)', $log);
		$this->assertStringContainsString('in(object_uuid, :p2, NULL)', $log);
		$this->assertStringContainsString('andWhere(isNull(withdrawn_at))', $log);
		$this->assertStringContainsString('isNull(audience_groups)', $log);
		$this->assertStringContainsString('like(audience_groups, :p4, NULL)', $log);
		$this->assertStringContainsString(':p4 = %,kcc,%', $log);
		$this->assertStringContainsString(':p5 = call', $log);
	}//end testOpenFollowUpsAreScopedAndOldestFirst()

	/**
	 * Without objects or kind every open follow-up is read, still not withdrawn.
	 *
	 * @return void
	 */
	public function testOpenFollowUpsWithoutNarrowing(): void {
		$mapper = new TimelineEntryMapper($this->database());
		$this->queuedRows = [[]];

		$this->assertSame([], $mapper->findOpenFollowUps(new TimelineEntryScope()));
		$log = $this->log();
		$this->assertStringContainsString('setMaxResults(50)', $log);
		$this->assertStringNotContainsString('object_uuid', $log);
		$this->assertStringNotContainsString('kind', $log);
		$this->assertStringNotContainsString('like(audience_groups', $log);
		$this->assertStringContainsString('andWhere(isNull(withdrawn_at))', $log);
	}//end testOpenFollowUpsWithoutNarrowing()

	/**
	 * An empty object list means nothing: no query at all.
	 *
	 * @return void
	 */
	public function testOpenFollowUpsOnNoObjectsReadsNothing(): void {
		$mapper = new TimelineEntryMapper($this->database());

		$this->assertSame([], $mapper->findOpenFollowUps(new TimelineEntryScope(objectUuids: [])));
		$this->assertSame('', $this->log());
	}//end testOpenFollowUpsOnNoObjectsReadsNothing()

	/**
	 * Deleting a comment's entries deletes by comment id and answers the affected rows.
	 *
	 * @return void
	 */
	public function testDeleteForCommentDeletesByCommentId(): void {
		$mapper = new TimelineEntryMapper($this->database());

		$this->assertSame(1, $mapper->deleteForComment(42));
		$log = $this->log();
		$this->assertStringContainsString('delete(openregister_timeline_entries', $log);
		$this->assertStringContainsString('eq(comment_id, :p1, NULL)', $log);
		$this->assertStringContainsString(':p1 = 42', $log);
		$this->assertStringContainsString('executeStatement()', $log);
	}//end testDeleteForCommentDeletesByCommentId()

	/**
	 * Views with an alert, least recently evaluated first, limited.
	 *
	 * @return void
	 */
	public function testViewsWithAlertsLeastRecentlyEvaluatedFirst(): void {
		$mapper = new ViewMapper(
			$this->database(),
			new ViewMapperAccess(
				new MapperTenancy(
					$this->createMock(IDBConnection::class),
					$this->createMock(OrganisationMapper::class),
					$this->createMock(IUserSession::class),
					$this->createMock(IGroupManager::class)
				),
				$this->createMock(IAppConfig::class)
			),
			$this->createMock(IEventDispatcher::class)
		);
		$this->queuedRows = [[['id' => 3, 'name' => 'Te laat']]];

		$found = $mapper->findWithAlerts(20);

		$this->assertSame(3, $found[0]->getId());
		$log = $this->log();
		$this->assertStringContainsString('from(openregister_views, NULL)', $log);
		$this->assertStringContainsString('where(isNotNull(alert))', $log);
		$this->assertStringContainsString('orderBy(CASE WHEN alert_evaluated_at IS NULL THEN 0 ELSE 1 END, ASC)', $log);
		$this->assertStringContainsString('addOrderBy(alert_evaluated_at, ASC)', $log);
		$this->assertStringContainsString('setMaxResults(20)', $log);
	}//end testViewsWithAlertsLeastRecentlyEvaluatedFirst()
}//end class
