<?php

/**
 * OpenRegister OrganisationChatStats
 *
 * The agent, conversation and message counts of one organisation, read straight
 * from the chat tables.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Chat
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/chat-ai/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Chat;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Counts what one organisation owns in the chat tables.
 *
 * Messages have no organisation column of their own, so they are scoped via
 * the conversation ids of the organisation.
 *
 * @spec openspec/specs/chat-ai/spec.md
 */
class OrganisationChatStats {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db Database connection.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * The agent, conversation and message counts of one organisation.
	 *
	 * @param string $organisationUuid The organisation
	 *
	 * @return array{total_agents: int, total_conversations: int, total_messages: int}
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function forOrganisation(string $organisationUuid): array {
		return [
			'total_agents' => $this->countByOrganisation(table: 'openregister_agents', organisationUuid: $organisationUuid),
			'total_conversations' => $this->countByOrganisation(table: 'openregister_conversations', organisationUuid: $organisationUuid),
			'total_messages' => $this->countMessagesIn(
				conversationIds: $this->organisationConversationIds(organisationUuid: $organisationUuid)
			),
		];
	}//end forOrganisation()

	/**
	 * Count the rows of a table that belong to an organisation.
	 *
	 * @param string $table            The table with an `organisation` column.
	 * @param string $organisationUuid The organisation UUID.
	 *
	 * @return int The number of rows.
	 */
	private function countByOrganisation(string $table, string $organisationUuid): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('id', 'total'))
			->from($table)
			->where(
				$qb->expr()->eq('organisation', $qb->createNamedParameter($organisationUuid, IQueryBuilder::PARAM_STR))
			);

		return (int)$qb->executeQuery()->fetchOne();
	}//end countByOrganisation()

	/**
	 * The ids of the conversations that belong to an organisation.
	 *
	 * @param string $organisationUuid The organisation UUID.
	 *
	 * @return array<int, int> The conversation ids.
	 */
	private function organisationConversationIds(string $organisationUuid): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from('openregister_conversations')
			->where(
				$qb->expr()->eq('organisation', $qb->createNamedParameter($organisationUuid, IQueryBuilder::PARAM_STR))
			);

		$result = $qb->executeQuery();
		$conversationIds = [];
		while (($row = $result->fetch()) !== false) {
			$conversationIds[] = (int)$row['id'];
		}

		$result->closeCursor();

		return $conversationIds;
	}//end organisationConversationIds()

	/**
	 * Count the messages of the given conversations.
	 *
	 * An empty id list skips the query rather than issuing an invalid empty
	 * IN (...) clause.
	 *
	 * @param array<int, int> $conversationIds The conversation ids.
	 *
	 * @return int The number of messages.
	 */
	private function countMessagesIn(array $conversationIds): int {
		if (empty($conversationIds) === true) {
			return 0;
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('id', 'total'))
			->from('openregister_messages')
			->where(
				$qb->expr()->in(
					'conversation_id',
					$qb->createNamedParameter($conversationIds, IQueryBuilder::PARAM_INT_ARRAY)
				)
			);

		return (int)$qb->executeQuery()->fetchOne();
	}//end countMessagesIn()
}//end class
