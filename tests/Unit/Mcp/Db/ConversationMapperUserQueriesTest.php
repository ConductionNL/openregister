<?php

/**
 * ConversationMapperUserQueriesTest
 *
 * Direct tests of the ConversationMapper queries no test called:
 * findDeletedByUser, countByUser, countDeletedByUser and
 * findTitlesByUserAgent, read off a recording query builder.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Value\ConversationScope;
use OCA\OpenRegister\Kernel\Contracts\Value\TitleClaim;
use OCA\OpenRegister\Mcp\Db\ConversationMapper;
use OCA\OpenRegister\Tests\Unit\Db\RecordingQueryBuilderTrait;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/**
 * A user's conversations as {@see ConversationMapper} queries them.
 */
class ConversationMapperUserQueriesTest extends TestCase {
	use RecordingQueryBuilderTrait;

	/**
	 * A mapper over a recording connection, with an empty log.
	 *
	 * @return ConversationMapper
	 */
	private function mapper(): ConversationMapper {
		$this->queryLog = [];
		$this->builderCount = 0;
		$this->parameterCount = 0;
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn () => $this->recordingBuilder());

		return new ConversationMapper($db, $this->createMock(IEventDispatcher::class));
	}//end mapper()

	/**
	 * The recorded calls, one per line.
	 *
	 * @return string
	 */
	private function log(): string {
		return implode("\n", $this->queryLog);
	}//end log()

	/**
	 * The bin: only the user's deleted conversations, newest deletion first, paged.
	 *
	 * @return void
	 */
	public function testFindDeletedByUserIsTheUsersBinPaged(): void {
		$mapper = $this->mapper();
		$this->queuedRows = [[['id' => 4, 'user_id' => 'alice', 'title' => 'Oud']]];

		$found = $mapper->findDeletedByUser(new ConversationScope(userId: 'alice'), new ListQuery(limit: 10, offset: 20));

		$this->assertCount(1, $found);
		$this->assertSame(4, $found[0]->getId());
		$log = $this->log();
		$this->assertStringContainsString('from(openregister_conversations, NULL)', $log);
		$this->assertStringContainsString('where(eq(user_id, :p1, NULL))', $log);
		$this->assertStringContainsString(':p1 = alice', $log);
		$this->assertStringContainsString('andWhere(isNotNull(deleted_at))', $log);
		$this->assertStringContainsString('orderBy(deleted_at, DESC)', $log);
		$this->assertStringContainsString('setMaxResults(10)', $log);
		$this->assertStringContainsString('setFirstResult(20)', $log);
		$this->assertStringNotContainsString('organisation', $log);
	}//end testFindDeletedByUserIsTheUsersBinPaged()

	/**
	 * Without an offset the bin starts at 0; with an organisation it is narrowed to it.
	 *
	 * @return void
	 */
	public function testFindDeletedByUserNarrowsToTheOrganisation(): void {
		$mapper = $this->mapper();
		$this->queuedRows = [[]];

		$mapper->findDeletedByUser(new ConversationScope(userId: 'alice', organisation: 'org-1'), new ListQuery(limit: 5));

		$log = $this->log();
		$this->assertStringContainsString('andWhere(eq(organisation, :p2, NULL))', $log);
		$this->assertStringContainsString(':p2 = org-1', $log);
		$this->assertStringContainsString('setFirstResult(0)', $log);
	}//end testFindDeletedByUserNarrowsToTheOrganisation()

	/**
	 * The count leaves deleted conversations out unless asked, and narrows to the organisation.
	 *
	 * @return void
	 */
	public function testCountByUserCountsLiveConversations(): void {
		$mapper = $this->mapper();
		$this->queuedRows = [[['count' => '7']]];

		$this->assertSame(7, $mapper->countByUser(new ConversationScope(userId: 'alice', organisation: 'org-1')));
		$log = $this->log();
		$this->assertStringContainsString('where(eq(user_id, :p1, NULL))', $log);
		$this->assertStringContainsString('andWhere(eq(organisation, :p2, NULL))', $log);
		$this->assertStringContainsString('andWhere(isNull(deleted_at))', $log);
	}//end testCountByUserCountsLiveConversations()

	/**
	 * With includeDeleted the count takes deleted conversations too.
	 *
	 * @return void
	 */
	public function testCountByUserIncludingDeleted(): void {
		$mapper = $this->mapper();
		$this->queuedRows = [[['count' => 9]]];

		$this->assertSame(9, $mapper->countByUser(new ConversationScope(userId: 'alice', includeDeleted: true)));
		$this->assertStringNotContainsString('deleted_at', $this->log());
		$this->assertStringNotContainsString('organisation', $this->log());
	}//end testCountByUserIncludingDeleted()

	/**
	 * The bin's count: only deleted conversations of the user, in the organisation when given.
	 *
	 * @return void
	 */
	public function testCountDeletedByUserCountsTheBin(): void {
		$mapper = $this->mapper();
		$this->queuedRows = [[['count' => '2']]];

		$this->assertSame(2, $mapper->countDeletedByUser(new ConversationScope(userId: 'bob', organisation: 'org-2')));
		$log = $this->log();
		$this->assertStringContainsString(':p1 = bob', $log);
		$this->assertStringContainsString('andWhere(isNotNull(deleted_at))', $log);
		$this->assertStringContainsString('andWhere(eq(organisation, :p2, NULL))', $log);
		$this->assertStringNotContainsString('isNull(deleted_at)', str_replace('isNotNull(deleted_at)', '', $log));
	}//end testCountDeletedByUserCountsTheBin()

	/**
	 * Titles taken by the user's live conversations with the agent that start with the base title; null titles skipped.
	 *
	 * @return void
	 */
	public function testFindTitlesByUserAgentListsTakenTitles(): void {
		$mapper = $this->mapper();
		$this->queuedRows = [[['title' => 'Nieuw gesprek'], ['title' => null], ['title' => 'Nieuw gesprek (2)']]];

		$titles = $mapper->findTitlesByUserAgent(new TitleClaim(baseTitle: 'Nieuw gesprek', userId: 'alice', agentId: 3));

		$this->assertSame(['Nieuw gesprek', 'Nieuw gesprek (2)'], $titles);
		$log = $this->log();
		$this->assertStringContainsString('select(title)', $log);
		$this->assertStringContainsString('where(eq(user_id, :p1, NULL))', $log);
		$this->assertStringContainsString('andWhere(eq(agent_id, :p2, NULL))', $log);
		$this->assertStringContainsString(':p2 = 3', $log);
		$this->assertStringContainsString('andWhere(like(title, :p3, NULL))', $log);
		$this->assertStringContainsString(':p3 = Nieuw gesprek%', $log);
		$this->assertStringContainsString('andWhere(isNull(deleted_at))', $log);
	}//end testFindTitlesByUserAgentListsTakenTitles()
}//end class
