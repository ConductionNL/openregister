<?php

/**
 * RecentlyActiveUsers: the users who can hold a live connection right now.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * The audience of a collection hint that names no reader groups.
 *
 * The notify_push server delivers a custom message to one user at a time: a message
 * without a `user` is refused by the push server ("missing field `user`"),
 * so an untargeted broadcast never reaches anybody. An open collection (or an
 * import's collection flush) therefore goes to the users who used a session
 * within the session lifetime, the only ones who can have a socket open.
 * The hint carries slugs and an action only; what a user may see is decided
 * when the client refetches through the RBAC-filtered API.
 *
 * @spec openspec/specs/realtime-updates/spec.md
 */
class RecentlyActiveUsers {

	/**
	 * How far back a session counts as live: Nextcloud's default session lifetime.
	 */
	public const WINDOW_SECONDS = 86400;

	/**
	 * At most this many recipients per hint, so one write never fans out without bound.
	 */
	public const MAX_USERS = 2000;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db     Database holding the session tokens.
	 * @param ITimeFactory    $time   Clock.
	 * @param LoggerInterface $logger Logger.
	 *
	 * @spec openspec/specs/realtime-updates/spec.md
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly ITimeFactory $time,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The ids of users with a session token used within the window, most recent first.
	 *
	 * Soft-fails to an empty list: a missed hint must never break a write.
	 *
	 * @return array<string> User ids, at most MAX_USERS.
	 *
	 * @spec openspec/specs/realtime-updates/spec.md
	 */
	public function userIds(): array {
		try {
			return $this->readUserIds();
		} catch (\Throwable $e) {
			$this->logger->debug(
				message: '[RecentlyActiveUsers] Could not read the live sessions; no hint audience',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return [];
		}
	}//end userIds()

	/**
	 * The users with a session token used within the window, most recent first, at most MAX_USERS.
	 *
	 * @return list<string> The user ids.
	 */
	private function readUserIds(): array {
		$result = $this->recentSessionsQuery()->executeQuery();
		$ids    = [];
		while (($row = $result->fetch()) !== false) {
			$ids[] = (string) $row['uid'];
		}

		$result->closeCursor();
		return $ids;
	}//end readUserIds()

	/**
	 * The query for the users with a session token used within the window, most recent first.
	 *
	 * @return IQueryBuilder The query.
	 */
	private function recentSessionsQuery(): IQueryBuilder {
		$query = $this->db->getQueryBuilder();
		$query->select('uid')
			->selectAlias($query->func()->max('last_activity'), 'seen')
			->from('authtoken')
			->where($query->expr()->gte('last_activity', $query->createNamedParameter($this->time->getTime() - self::WINDOW_SECONDS)))
			->groupBy('uid')
			->orderBy('seen', 'DESC')
			->setMaxResults(self::MAX_USERS);

		return $query;
	}//end recentSessionsQuery()
}//end class
