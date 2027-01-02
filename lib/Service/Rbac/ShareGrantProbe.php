<?php

/**
 * Share grant probe — can this caller hold any object grant at all.
 *
 * {@see ObjectGrantResolver} answers "which objects is this caller granted" by
 * paging core's share manager over four principal types, received and issued:
 * twelve share-manager reads per request before a single object is known. Most
 * readers hold no object grant at all, so most of that work answers "none".
 *
 * This probe asks the share table the one question that decides "none" first:
 * is there ANY principal share, received by or issued by this caller, on a
 * folder whose name is UUID-shaped. Every share the resolver can admit is such a
 * row (the resolver drops every other share before it looks further), so when no
 * such row exists the resolver's walk cannot admit anything and is skipped.
 *
 * IT ONLY EVER SAYS "NONE". The probe is a SUPERSET of what the resolver admits:
 * it does not check the sharer-access marker, the stored-folder match or the
 * exact UUID alphabet, and a caller it lets through still takes the full walk.
 * Every doubt — a missing service, a failed query, an unknown user, a group list
 * too long for one query — answers "may hold grants", never "none". A false
 * "none" would not only hide a granted object, it would also switch off the
 * tenant edge a grant forces on (design D3c), so this direction is the only one
 * it is allowed to err in.
 *
 * Read-through like the resolver (design D2): nothing is cached here.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Says when a caller certainly holds no object grant, so the share walk can be skipped.
 */
final class ShareGrantProbe {

	/**
	 * A LIKE pattern every canonical UUID matches: 8-4-4-4-12 characters with dashes.
	 *
	 * `_` is LIKE's one-character wildcard on every platform core supports, so
	 * this admits every name {@see \OCA\OpenRegister\Formats\UuidFormat::isCanonical()}
	 * admits, and more.
	 *
	 * It is matched against the shared folder's own file-cache name, which is the
	 * node name the walk reads for every folder that is not a storage root. This
	 * ASSUMES OBJECT FOLDERS ARE NEVER STORAGE ROOTS (a mount or group-folder
	 * root has an empty cache name but a mount-point node name); OpenRegister
	 * creates them inside its own tree. Change this probe if that ever changes.
	 *
	 * @var string
	 */
	private const UUID_SHAPED_NAME = '________-____-____-____-____________';

	/**
	 * More principals than this and the probe steps aside rather than chunk.
	 *
	 * @var integer
	 */
	private const MAX_PRINCIPALS = 900;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container App container the database, users and groups are resolved from.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Whether the caller may hold an object grant; false only when they certainly hold none.
	 *
	 * @param string $userId     The caller.
	 * @param int[]  $shareTypes The principal share types the resolver reads.
	 *
	 * @return bool False only when no candidate share row exists for this caller.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public function mayHoldGrants(string $userId, array $shareTypes): bool {
		try {
			$principals = $this->principalsOf(userId: $userId);
			if ($principals === null) {
				return true;
			}

			return $this->candidateRowExists(principals: $principals, shareTypes: $shareTypes);
		} catch (Throwable $e) {
			return true;
		}
	}//end mayHoldGrants()

	/**
	 * The ids a share to this caller can name: the user first, then their groups.
	 *
	 * @param string $userId The caller.
	 *
	 * @return string[]|null The principal ids, or null when they cannot be known completely.
	 */
	private function principalsOf(string $userId): ?array {
		$user   = $this->userOf(userId: $userId);
		$groups = $this->container->get(IGroupManager::class);
		if ($user === null || ($groups instanceof IGroupManager) === false) {
			return null;
		}

		$principals = array_values(array_unique(array_merge([$userId], $groups->getUserGroupIds($user))));
		if (count($principals) > self::MAX_PRINCIPALS) {
			return null;
		}

		return $principals;
	}//end principalsOf()

	/**
	 * The caller's user, or null when the user manager or the user is not there.
	 *
	 * @param string $userId The caller.
	 *
	 * @return IUser|null The user.
	 */
	private function userOf(string $userId): ?IUser {
		$users = $this->container->get(IUserManager::class);
		if (($users instanceof IUserManager) === false) {
			return null;
		}

		return $users->get($userId);
	}//end userOf()

	/**
	 * Whether a share row exists that the resolver could turn into a grant.
	 *
	 * @param string[] $principals The caller first, then their groups ({@see principalsOf()}).
	 * @param int[]    $shareTypes The principal share types.
	 *
	 * @return bool True when at least one such row exists, or the database is unavailable.
	 */
	private function candidateRowExists(array $principals, array $shareTypes): bool {
		$db = $this->container->get(IDBConnection::class);
		if (($db instanceof IDBConnection) === false) {
			return true;
		}

		$qb = $this->uuidFolderShares(db: $db, shareTypes: $shareTypes);
		$qb->andWhere($this->receivedOrIssued(qb: $qb, principals: $principals))
			->setMaxResults(1);

		$result = $qb->executeQuery();
		$row    = $result->fetch();
		$result->closeCursor();

		return $row !== false;
	}//end candidateRowExists()

	/**
	 * Shares of the given types on a folder whose file-cache name is UUID-shaped.
	 *
	 * @param IDBConnection $db         The database.
	 * @param int[]         $shareTypes The principal share types.
	 *
	 * @return IQueryBuilder The query, still without the principal condition.
	 */
	private function uuidFolderShares(IDBConnection $db, array $shareTypes): IQueryBuilder {
		$qb = $db->getQueryBuilder();
		$qb->select('s.id')
			->from('share', 's')
			->innerJoin('s', 'filecache', 'f', $qb->expr()->eq('f.fileid', 's.file_source'))
			->where($qb->expr()->eq('s.item_type', $qb->createNamedParameter('folder')))
			->andWhere($qb->expr()->in('s.share_type', $qb->createNamedParameter($shareTypes, IQueryBuilder::PARAM_INT_ARRAY)))
			->andWhere($qb->expr()->like('f.name', $qb->createNamedParameter(self::UUID_SHAPED_NAME)));

		return $qb;
	}//end uuidFolderShares()

	/**
	 * Received by the caller or one of their groups, or issued (initiated or owned) by the caller.
	 *
	 * The issued side is wider than the resolver's own issued read, which keeps the probe a superset.
	 *
	 * @param IQueryBuilder $qb         The query the condition is for.
	 * @param string[]      $principals The caller first, then their groups.
	 *
	 * @return ICompositeExpression The condition.
	 */
	private function receivedOrIssued(IQueryBuilder $qb, array $principals): ICompositeExpression {
		$userId = $principals[0];

		return $qb->expr()->orX(
			$qb->expr()->in('s.share_with', $qb->createNamedParameter($principals, IQueryBuilder::PARAM_STR_ARRAY)),
			$qb->expr()->eq('s.uid_initiator', $qb->createNamedParameter($userId)),
			$qb->expr()->eq('s.uid_owner', $qb->createNamedParameter($userId))
		);
	}//end receivedOrIssued()
}//end class
