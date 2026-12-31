<?php

/**
 * PollRowReader
 *
 * Reads NC Polls' own tables (`oc_polls_polls`, `oc_polls_options`,
 * `oc_polls_votes`) for {@see PollLinkService}: one live poll, its deadline
 * and counts, its options and votes, and the caller's own polls for the
 * picker. A failed read is logged and reads as empty, so a link survives an
 * uninstalled or broken Polls app.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTime;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Throwable;

/**
 * Reads polls, options and votes from the NC Polls tables.
 */
final class PollRowReader {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection      $db      Database connection.
	 * @param LinkServiceRuntimeInterface $runtime The current user and the logger.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LinkServiceRuntimeInterface $runtime,
	) {
	}//end __construct()

	/**
	 * Fetch a poll row from `oc_polls_polls`.
	 *
	 * @param int $pollId Poll id.
	 *
	 * @return array<string,mixed>|null
	 */
	public function fetchPollRow(int $pollId): ?array {
		try {
			$qb = $this->db->getQueryBuilder();
			$qb->select('id', 'title', 'type', 'expire', 'owner', 'deleted')->from('polls_polls');
			$this->whereLivePoll(qb: $qb, pollId: $pollId);
			$row = $qb->executeQuery()->fetch();
			if ($row === false) {
				return null;
			}

			return $row;
		} catch (Throwable $e) {
			$this->runtime->logger()->debug('fetchPollRow failed: ' . $e->getMessage());
			return null;
		}
	}//end fetchPollRow()

	/**
	 * The live deadline, closed flag and tallies of a poll row.
	 *
	 * @param int                 $pollId  Poll id.
	 * @param array<string,mixed> $pollRow The `polls_polls` row.
	 *
	 * @return array{deadline:?DateTime,closed:bool,voterCount:int,optionCount:int}
	 */
	public function liveStats(int $pollId, array $pollRow): array {
		$deadline = $this->expireToDateTime(expire: (int)($pollRow['expire'] ?? 0));

		return [
			'deadline' => $deadline,
			'closed' => ($deadline !== null && $deadline->getTimestamp() <= time()),
			'voterCount' => $this->fetchVoterCount(pollId: $pollId),
			'optionCount' => $this->fetchOptionCount(pollId: $pollId),
		];
	}//end liveStats()

	/**
	 * The non-deleted `polls_options` rows of a poll, in their display order.
	 *
	 * @param int $pollId Poll id.
	 *
	 * @return array<int,array<string,mixed>> Rows with id and poll_option_text.
	 */
	public function liveOptionRows(int $pollId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'poll_option_text')->from('polls_options');
		$this->whereLiveRowsOf(qb: $qb, pollId: $pollId);
		$qb->orderBy('order', 'ASC');

		return $qb->executeQuery()->fetchAll();
	}//end liveOptionRows()

	/**
	 * The non-deleted `polls_votes` rows of a poll.
	 *
	 * @param int $pollId Poll id.
	 *
	 * @return array<int,array<string,mixed>> Rows with vote_option_text, vote_answer and user_id.
	 */
	public function liveVoteRows(int $pollId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('vote_option_text', 'vote_answer', 'user_id')->from('polls_votes');
		$this->whereLiveRowsOf(qb: $qb, pollId: $pollId);

		return $qb->executeQuery()->fetchAll();
	}//end liveVoteRows()

	/**
	 * The user's non-deleted polls, newest first, or none when the query fails.
	 *
	 * @param string      $uid    Owner user id.
	 * @param string|null $search Optional title-substring filter.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function ownedPollRows(string $uid, ?string $search): array {
		try {
			return $this->ownedPollsQuery(uid: $uid, search: $search)->executeQuery()->fetchAll();
		} catch (Throwable $e) {
			$this->runtime->logger()->warning('PollLinkService::getAvailablePolls failed: ' . $e->getMessage());
			return [];
		}
	}//end ownedPollRows()

	/**
	 * The query for the user's non-deleted polls, newest first.
	 *
	 * @param string      $uid    Owner user id.
	 * @param string|null $search Optional title-substring filter.
	 *
	 * @return IQueryBuilder
	 */
	private function ownedPollsQuery(string $uid, ?string $search): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'title', 'type', 'expire')
			->from('polls_polls')
			->where($qb->expr()->eq('owner', $qb->createNamedParameter($uid)))
			->andWhere($qb->expr()->eq('deleted', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'DESC');

		if ($search !== null && $search !== '') {
			$qb->andWhere($qb->expr()->iLike('title', $qb->createNamedParameter('%' . $search . '%')));
		}

		return $qb;
	}//end ownedPollsQuery()

	/**
	 * Restrict a `polls_polls` query to one poll, when it is not deleted.
	 *
	 * @param IQueryBuilder $qb     The query being built.
	 * @param int           $pollId Poll id.
	 *
	 * @return void
	 */
	private function whereLivePoll(IQueryBuilder $qb, int $pollId): void {
		$qb->where($qb->expr()->eq('id', $qb->createNamedParameter($pollId, IQueryBuilder::PARAM_INT)));
		$this->andNotDeleted(qb: $qb);
	}//end whereLivePoll()

	/**
	 * Restrict a query on a poll's child table (`poll_id`) to the non-deleted rows of one poll.
	 *
	 * @param IQueryBuilder $qb     The query being built.
	 * @param int           $pollId Poll id.
	 *
	 * @return void
	 */
	private function whereLiveRowsOf(IQueryBuilder $qb, int $pollId): void {
		$qb->where($qb->expr()->eq('poll_id', $qb->createNamedParameter($pollId, IQueryBuilder::PARAM_INT)));
		$this->andNotDeleted(qb: $qb);
	}//end whereLiveRowsOf()

	/**
	 * Keep only rows that are not deleted.
	 *
	 * @param IQueryBuilder $qb The query being built.
	 *
	 * @return void
	 */
	private function andNotDeleted(IQueryBuilder $qb): void {
		$qb->andWhere($qb->expr()->eq('deleted', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)));
	}//end andNotDeleted()

	/**
	 * Distinct user count that has cast at least one non-deleted vote.
	 *
	 * @param int $pollId Poll id.
	 *
	 * @return int
	 */
	private function fetchVoterCount(int $pollId): int {
		try {
			$qb = $this->db->getQueryBuilder();
			$qb->selectDistinct('user_id')->from('polls_votes');
			$this->whereLiveRowsOf(qb: $qb, pollId: $pollId);
			return count($qb->executeQuery()->fetchAll());
		} catch (Throwable $e) {
			return 0;
		}
	}//end fetchVoterCount()

	/**
	 * Count of non-deleted options on a poll.
	 *
	 * @param int $pollId Poll id.
	 *
	 * @return int
	 */
	private function fetchOptionCount(int $pollId): int {
		try {
			$qb = $this->db->getQueryBuilder();
			$qb->select($qb->func()->count('*', 'cnt'))->from('polls_options');
			$this->whereLiveRowsOf(qb: $qb, pollId: $pollId);
			// A missing count (false or null) casts to 0.
			return (int)$qb->executeQuery()->fetchOne();
		} catch (Throwable $e) {
			return 0;
		}
	}//end fetchOptionCount()

	/**
	 * Convert a Polls `expire` epoch column to a DateTime.
	 *
	 * Polls treats 0 as "no deadline".
	 *
	 * @param int $expire Epoch seconds or zero.
	 *
	 * @return DateTime|null
	 */
	private function expireToDateTime(int $expire): ?DateTime {
		if ($expire <= 0) {
			return null;
		}

		try {
			return new DateTime('@' . $expire);
		} catch (Throwable $e) {
			return null;
		}
	}//end expireToDateTime()
}//end class
