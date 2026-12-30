<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Chat;

use OCA\OpenRegister\Service\Chat\OrganisationChatStats;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IFunctionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\IResult;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/**
 * Counts per organisation, scoped by the organisation column.
 */
class OrganisationChatStatsTest extends TestCase {

	/**
	 * Build a connection whose queries answer by table.
	 *
	 * @param array<string, mixed> $answers Count per table, plus 'ids' for the conversation id query.
	 * @param list<string>         $tables  Receives the tables queried, in order.
	 *
	 * @return IDBConnection The mock connection.
	 */
	private function connection(array $answers, array &$tables): IDBConnection {
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(function () use ($answers, &$tables) {
			$qb = $this->createMock(originalClassName: IQueryBuilder::class);
			$qb->method('func')->willReturn($this->createMock(originalClassName: IFunctionBuilder::class));
			$qb->method('expr')->willReturn($this->createMock(originalClassName: IExpressionBuilder::class));
			$qb->method('select')->willReturnSelf();
			$qb->method('where')->willReturnSelf();
			$qb->method('createNamedParameter')->willReturn(':p');
			$qb->method('from')->willReturnCallback(function (string $table) use ($qb, &$tables) {
				$tables[] = $table;
				return $qb;
			});
			$qb->method('executeQuery')->willReturnCallback(function () use ($answers, &$tables) {
				$table  = end($tables);
				$result = $this->createMock(originalClassName: IResult::class);
				$rows   = ($answers['ids'] ?? []);
				if ($table === 'openregister_conversations' && count($tables) === 3) {
					$queue = array_map(fn (int $id) => ['id' => $id], $rows);
					$result->method('fetch')->willReturnCallback(function () use (&$queue) {
						return array_shift($queue) ?? false;
					});
					return $result;
				}

				$result->method('fetchOne')->willReturn($answers[$table]);
				return $result;
			});
			return $qb;
		});
		return $db;
	}//end connection()

	/**
	 * Agents, conversations and messages are counted; messages via the conversation ids.
	 *
	 * @return void
	 */
	public function testCountsAgentsConversationsAndMessages(): void {
		$tables = [];
		$stats  = new OrganisationChatStats(db: $this->connection(
			answers: ['openregister_agents' => '3', 'openregister_conversations' => '2', 'openregister_messages' => '11', 'ids' => [5, 6]],
			tables: $tables
		));

		$this->assertSame(
			expected: ['total_agents' => 3, 'total_conversations' => 2, 'total_messages' => 11],
			actual: $stats->forOrganisation(organisationUuid: 'org-1')
		);
		$this->assertSame(
			expected: ['openregister_agents', 'openregister_conversations', 'openregister_conversations', 'openregister_messages'],
			actual: $tables
		);
	}//end testCountsAgentsConversationsAndMessages()

	/**
	 * An organisation without conversations has no messages and the message query never runs.
	 *
	 * @return void
	 */
	public function testNoConversationsMeansNoMessageQuery(): void {
		$tables = [];
		$stats  = new OrganisationChatStats(db: $this->connection(
			answers: ['openregister_agents' => '1', 'openregister_conversations' => '0', 'ids' => []],
			tables: $tables
		));

		$this->assertSame(
			expected: ['total_agents' => 1, 'total_conversations' => 0, 'total_messages' => 0],
			actual: $stats->forOrganisation(organisationUuid: 'org-2')
		);
		$this->assertNotContains(needle: 'openregister_messages', haystack: $tables);
	}//end testNoConversationsMeansNoMessageQuery()
}//end class
