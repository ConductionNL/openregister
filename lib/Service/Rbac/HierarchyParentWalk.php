<?php

/**
 * HierarchyParentWalk: follows an object's parent column up a hierarchy.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the parent of one row and walks the chain up, split out of HierarchyDescender.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class HierarchyParentWalk {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db     The database.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Follow the parent column up from one object, bounded by depth and stopped by a cycle.
	 *
	 * @param array<string, mixed> $hierarchy  The object's hierarchy entry.
	 * @param string               $objectUuid The object to start from.
	 *
	 * @return array<int, string> Ancestor uuids, nearest first.
	 */
	public function walkUp(array $hierarchy, string $objectUuid): array {
		$ancestors = [];
		$seen = [$objectUuid => true];
		$current = $objectUuid;

		for ($depth = 0; $depth < $hierarchy['maxDepth']; $depth++) {
			$parent = $this->parentOf(hierarchy: $hierarchy, uuid: $current);

			if ($parent === null || $parent === '' || isset($seen[$parent]) === true) {
				break;
			}

			$ancestors[] = $parent;
			$seen[$parent] = true;
			$current = $parent;
		}

		return $ancestors;
	}//end walkUp()

	/**
	 * The uuid one row names as its parent, or null.
	 *
	 * @param array<string, mixed> $hierarchy The row's hierarchy entry: its table and parent column.
	 * @param string               $uuid      The row.
	 *
	 * @return string|null The parent UUID, or null.
	 */
	private function parentOf(array $hierarchy, string $uuid): ?string {
		try {
			return $this->readParent(hierarchy: $hierarchy, uuid: $uuid);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[HierarchyDescender] Could not read an object\'s parent; the walk up stops here',
				context: self::failureContext(where: ['table' => $hierarchy['table'], 'object' => $uuid], error: $e)
			);
			return null;
		}
	}//end parentOf()

	/**
	 * Read the uuid one row names as its parent.
	 *
	 * @param array<string, mixed> $hierarchy The row's hierarchy entry: its table and parent column.
	 * @param string               $uuid      The row.
	 *
	 * @return string|null The parent UUID, '' when the row names none, null when there is no such row.
	 *
	 * @throws Throwable When the table cannot be read.
	 */
	private function readParent(array $hierarchy, string $uuid): ?string {
		$parentColumn = $hierarchy['parentColumn'];
		$qb = $this->db->getQueryBuilder();
		$qb->select($parentColumn)
			->from($hierarchy['table'])
			->where($qb->expr()->eq('_uuid', $qb->createNamedParameter($uuid)))
			->setMaxResults(1);

		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();

		if (is_array($row) === false) {
			return null;
		}

		return (string)($row[$parentColumn] ?? '');
	}//end readParent()

	/**
	 * The context of a warning about a failed read: where it was called, what it read, and why it failed.
	 *
	 * @param array<string, string> $where What was being read.
	 * @param Throwable             $error Why it failed.
	 *
	 * @return array<string, mixed> The context.
	 */
	private static function failureContext(array $where, Throwable $error): array {
		return array_merge(['file' => __FILE__, 'line' => __LINE__], $where, ['exception' => $error->getMessage()]);
	}//end failureContext()
}//end class
