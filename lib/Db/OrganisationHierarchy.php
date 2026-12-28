<?php

/**
 * OpenRegister Organisation Hierarchy
 *
 * Parent and children chains of organisations, and the checks that keep a
 * parent assignment free of cycles and within the maximum depth.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Db;

use Exception;
use OCP\IConfig;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Walks the organisation hierarchy for OrganisationMapper.
 *
 * Built by the mapper, which hands itself in: the lookups the checks need (findByUuid and the two chains) go through it.
 */
class OrganisationHierarchy {

	/**
	 * Database connection
	 *
	 * @var IDBConnection
	 */
	private readonly IDBConnection $db;

	/**
	 * System configuration (DB table prefix)
	 *
	 * @var IConfig
	 */
	private readonly IConfig $config;

	/**
	 * The unprefixed organisations table
	 *
	 * @var string
	 */
	private readonly string $table;

	/**
	 * Logger interface
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * The mapper this hierarchy belongs to
	 *
	 * @var OrganisationMapperInterface
	 */
	private readonly OrganisationMapperInterface $mapper;

	/**
	 * Chains shared across requests, or null to read every time
	 *
	 * @var OrganisationReadCache|null
	 */
	private readonly ?OrganisationReadCache $reads;

	/**
	 * The recursive hierarchy queries, per chain: the SQL (`{table}` is the
	 * prefixed organisations table), the debug log key, and the log noun.
	 * Each walks at most ten levels to prevent infinite loops.
	 *
	 * @var array<string, array{sql: string, key: string, noun: string}>
	 */
	private const HIERARCHY_CHAINS = [
		'parent' => [
			'sql' => '
            WITH RECURSIVE org_hierarchy AS (
                -- Base case: the organisation itself
                SELECT uuid, parent, 0 as level
                FROM {table}
                WHERE uuid = :org_uuid

                UNION ALL

                -- Recursive case: get parent organisations
                SELECT o.uuid, o.parent, oh.level + 1
                FROM {table} o
                INNER JOIN org_hierarchy oh ON o.uuid = oh.parent
                WHERE oh.level < 10  -- Prevent infinite loops, max 10 levels
            )
            SELECT uuid
            FROM org_hierarchy
            WHERE level > 0
            ORDER BY level ASC
        ',
			'key' => 'parents',
			'noun' => 'parent chain',
		],
		'children' => [
			'sql' => '
            WITH RECURSIVE org_hierarchy AS (
                -- Base case: direct children
                SELECT uuid, parent, 0 as level
                FROM {table}
                WHERE parent = :org_uuid

                UNION ALL

                -- Recursive case: children of children
                SELECT o.uuid, o.parent, oh.level + 1
                FROM {table} o
                INNER JOIN org_hierarchy oh ON o.parent = oh.uuid
                WHERE oh.level < 10  -- Prevent infinite loops, max 10 levels
            )
            SELECT uuid
            FROM org_hierarchy
            ORDER BY level ASC
        ',
			'key' => 'children',
			'noun' => 'children chain',
		],
	];

	/**
	 * Request-scoped parent chains by organisation uuid.
	 *
	 * Every multitenant read resolves the caller's organisation with its
	 * parents, a recursive query that ran again for each query part of one
	 * request. Dropped when the mapper writes an organisation.
	 *
	 * @var array<string, list<string>>
	 */
	private array $parentChainCache = [];

	/**
	 * Bundle the services.
	 *
	 * @param OrganisationHierarchyStorage $storage The connection, the configuration and the table.
	 * @param OrganisationHierarchyReading $reading The mapper, the cache and the logger.
	 *
	 * @spec openspec/specs/organisation-tenancy-scope/spec.md
	 */
	public function __construct(OrganisationHierarchyStorage $storage, OrganisationHierarchyReading $reading) {
		$this->db     = $storage->database->db;
		$this->config = $storage->database->config;
		$this->table  = $storage->table;
		$this->logger = $reading->logger;
		$this->mapper = $reading->lookups->mapper;
		$this->reads  = $reading->lookups->reads;
	}//end __construct()

	/**
	 * Drop the request-scoped parent chains (the mapper wrote an organisation).
	 *
	 * @return void
	 */
	public function forget(): void {
		$this->parentChainCache = [];
	}//end forget()

	/**
	 * Find all parent organisations recursively, direct parent first.
	 *
	 * @param string $organisationUuid The starting organisation UUID
	 *
	 * @return array Parent organisation UUIDs ordered by level
	 */
	public function parentChain(string $organisationUuid): array {
		if (array_key_exists($organisationUuid, $this->parentChainCache) === true) {
			return $this->parentChainCache[$organisationUuid];
		}

		$parents = $this->sharedParentChain(organisationUuid: $organisationUuid);
		if ($parents === null) {
			// A failed read is not kept: a later call retries.
			return [];
		}

		$this->parentChainCache[$organisationUuid] = $parents;
		return $parents;
	}//end parentChain()

	/**
	 * Find all child organisations recursively (direct and indirect, ten levels at most).
	 *
	 * @param string $organisationUuid The parent organisation UUID
	 *
	 * @return array Child organisation UUIDs
	 */
	public function childrenChain(string $organisationUuid): array {
		return ($this->hierarchyChain(chain: 'children', organisationUuid: $organisationUuid) ?? []);
	}//end childrenChain()

	/**
	 * Refuse a parent assignment that would create a cycle, a self-reference or too deep a hierarchy.
	 *
	 * @param string      $organisationUuid The organisation UUID to update
	 * @param string|null $newParentUuid    The new parent UUID (null removes the parent)
	 *
	 * @return void
	 *
	 * @throws \Exception If validation fails (circular reference, max depth exceeded, etc.)
	 */
	public function validateParentAssignment(string $organisationUuid, ?string $newParentUuid): void {
		// Allow setting parent to null (removing parent).
		if ($newParentUuid === null) {
			return;
		}

		$validated = $this->validatedParentAssignment(organisationUuid: $organisationUuid, newParentUuid: $newParentUuid);

		$this->logger->debug(
			message: '[OrganisationMapper] Parent assignment validated',
			context: ['file' => __FILE__, 'line' => __LINE__, ...$validated]
		);
	}//end validateParentAssignment()

	/**
	 * The parent chain, shared across requests until an organisation is written.
	 *
	 * A failed read is neither held nor kept: null, as hierarchyChain() answers.
	 *
	 * @param string $organisationUuid The starting organisation UUID.
	 *
	 * @return array|null The parent UUIDs, direct parent first, or null when the read failed.
	 */
	private function sharedParentChain(string $organisationUuid): ?array {
		$read = fn (): ?array => $this->hierarchyChain(chain: 'parent', organisationUuid: $organisationUuid);
		if ($this->reads === null) {
			return $read();
		}

		try {
			return $this->reads->remember(
				question: 'parents ' . $organisationUuid,
				read: fn (): array => $read() ?? throw new RuntimeException('parent chain not read')
			);
		} catch (RuntimeException $e) {
			return null;
		}
	}//end sharedParentChain()

	/**
	 * Run one recursive hierarchy query (Common Table Expression: one query
	 * instead of one per level) and log its outcome.
	 *
	 * @param string $chain            'parent' or 'children' (a HIERARCHY_CHAINS key).
	 * @param string $organisationUuid The organisation UUID.
	 *
	 * @return list<string>|null The chain's UUIDs nearest first, or null when the query failed (fail gracefully).
	 */
	private function hierarchyChain(string $chain, string $organisationUuid): ?array {
		$query = self::HIERARCHY_CHAINS[$chain];
		$uuids = $this->tryReadHierarchyUuids(query: $query, organisationUuid: $organisationUuid);
		if ($uuids === null) {
			return null;
		}

		$this->logger->debug(
			message: '[OrganisationMapper] Found ' . $query['noun'] . ' for organisation',
			context: ['file' => __FILE__, 'line' => __LINE__, 'organisation' => $organisationUuid, $query['key'] => $uuids, 'count' => count($uuids)]
		);
		return $uuids;
	}//end hierarchyChain()

	/**
	 * Read one hierarchy query's UUIDs, logging and swallowing a failure.
	 *
	 * @param array{sql: string, noun: string, key: string} $query            The HIERARCHY_CHAINS entry.
	 * @param string                                        $organisationUuid The organisation UUID.
	 *
	 * @return list<string>|null The UUIDs, or null when the query failed.
	 */
	private function tryReadHierarchyUuids(array $query, string $organisationUuid): ?array {
		try {
			return $this->readHierarchyUuids(sqlTemplate: $query['sql'], organisationUuid: $organisationUuid);
		} catch (Exception $e) {
			$this->logger->error(
				message: '[OrganisationMapper] Error finding ' . $query['noun'],
				context: ['file' => __FILE__, 'line' => __LINE__, 'organisation' => $organisationUuid, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end tryReadHierarchyUuids()

	/**
	 * Execute a hierarchy query template against the prefixed table and read its uuid column.
	 *
	 * @param string $sqlTemplate      The SQL, with `{table}` for the organisations table.
	 * @param string $organisationUuid The organisation UUID bound as :org_uuid.
	 *
	 * @return list<string> The UUIDs in result order.
	 */
	private function readHierarchyUuids(string $sqlTemplate, string $organisationUuid): array {
		$stmt = $this->db->prepare(str_replace('{table}', $this->getTablePrefix() . $this->table, $sqlTemplate));
		$stmt->bindValue(':org_uuid', $organisationUuid);
		$result = $stmt->execute();

		$uuids = [];
		$row = $result->fetch();
		while ($row !== false) {
			$uuids[] = $row['uuid'];
			$row = $result->fetch();
		}

		return $uuids;
	}//end readHierarchyUuids()

	/**
	 * Run the parent checks and describe the accepted assignment for the log.
	 *
	 * @param string $organisationUuid The organisation UUID to update
	 * @param string $newParentUuid    The new parent UUID to assign
	 *
	 * @return array{organisation: string, newParent: string, parentChain: array, totalDepth: int}
	 *
	 * @throws \Exception If validation fails (circular reference, max depth exceeded, etc.)
	 */
	private function validatedParentAssignment(string $organisationUuid, string $newParentUuid): array {
		$parentChain = $this->refuseInvalidParent(organisationUuid: $organisationUuid, newParentUuid: $newParentUuid);

		return [
			'organisation' => $organisationUuid,
			'newParent' => $newParentUuid,
			'parentChain' => $parentChain,
			'totalDepth' => $this->refuseExcessiveDepth(organisationUuid: $organisationUuid, parentChain: $parentChain),
		];
	}//end validatedParentAssignment()

	/**
	 * Refuse a parent that is the organisation itself, does not load, or descends from it
	 *
	 * @param string $organisationUuid The organisation UUID to update
	 * @param string $newParentUuid The new parent UUID to assign
	 *
	 * @return array The new parent's own parent chain (direct parent first)
	 *
	 * @throws \Exception If the parent is refused
	 */
	private function refuseInvalidParent(string $organisationUuid, string $newParentUuid): array {
		// Prevent self-reference.
		if ($organisationUuid === $newParentUuid) {
			throw new Exception('Organisation cannot be its own parent.');
		}

		$this->refuseMissingParent(newParentUuid: $newParentUuid);

		// Check for circular reference: if the new parent has this org in its parent chain.
		$parentChain = $this->mapper->findParentChain(organisationUuid: $newParentUuid);
		if (in_array($organisationUuid, $parentChain) === true) {
			throw new Exception(
				'Circular reference detected: The new parent organisation is already a descendant of this organisation.'
			);
		}

		return $parentChain;
	}//end refuseInvalidParent()

	/**
	 * Refuse a parent that does not load (validation only).
	 *
	 * @param string $newParentUuid The new parent UUID to assign
	 *
	 * @return void
	 *
	 * @throws \Exception If the parent organisation is not found
	 */
	private function refuseMissingParent(string $newParentUuid): void {
		try {
			$this->mapper->findByUuid(uuid: $newParentUuid);
		} catch (Exception $e) {
			throw new Exception('Parent organisation not found.');
		}
	}//end refuseMissingParent()

	/**
	 * Refuse an assignment that would make the hierarchy deeper than ten levels
	 *
	 * @param string $organisationUuid The organisation UUID to update
	 * @param array $parentChain The new parent's parent chain
	 *
	 * @return int The total depth after the assignment
	 *
	 * @throws \Exception If the maximum depth would be exceeded
	 */
	private function refuseExcessiveDepth(string $organisationUuid, array $parentChain): int {
		// Check max depth: current parent chain + this org + existing children chain.
		$childrenChain = $this->mapper->findChildrenChain(organisationUuid: $organisationUuid);

		// Calculate maximum depth after assignment.
		$maxDepthAbove = count($parentChain) + 1;
		// Parent chain + new parent.
		$maxDepthBelow = $this->getMaxDepthInChain(childrenUuids: $childrenChain, rootUuid: $organisationUuid);
		$totalDepth = $maxDepthAbove + $maxDepthBelow;

		if ($totalDepth > 10) {
			throw new Exception(
				"Maximum hierarchy depth exceeded. Total depth would be {$totalDepth} levels (max 10 allowed)."
			);
		}

		return $totalDepth;
	}//end refuseExcessiveDepth()

	/**
	 * Get maximum depth in a children chain
	 *
	 * Helper method to calculate the deepest level in a hierarchy chain.
	 * Used for validating maximum depth constraints.
	 *
	 * @param array $childrenUuids Array of child organisation UUIDs
	 * @param string $rootUuid The root organisation UUID
	 *
	 * @return int
	 *
	 * @psalm-return int<0, 20>
	 */
	private function getMaxDepthInChain(array $childrenUuids, string $rootUuid): int {
		if (empty($childrenUuids) === true) {
			return 0;
		}

		// Build parent map for efficient lookup.
		$parentMap = $this->buildParentMap(childrenUuids: $childrenUuids);
		// A walk stops at the root: with the root's own parent left out, it has nowhere further to go.
		unset($parentMap[$rootUuid]);

		// Calculate depth for each child.
		$maxDepth = 0;
		foreach ($childrenUuids as $childUuid) {
			$depth = $this->calculateDepthFromRoot(nodeUuid: $childUuid, parentMap: $parentMap);
			$maxDepth = max($maxDepth, $depth);
		}

		return $maxDepth;
	}//end getMaxDepthInChain()

	/**
	 * Map each loadable child with a parent to that parent's UUID
	 *
	 * @param array $childrenUuids Array of child organisation UUIDs
	 *
	 * @return array Child UUID => parent UUID
	 */
	private function buildParentMap(array $childrenUuids): array {
		$parentMap = [];
		foreach ($childrenUuids as $childUuid) {
			try {
				$child = $this->mapper->findByUuid(uuid: $childUuid);
				if ($child->getParent() !== null) {
					$parentMap[$childUuid] = $child->getParent();
				}
			} catch (Exception $e) {
				// Skip if child not found.
				continue;
			}
		}

		return $parentMap;
	}//end buildParentMap()

	/**
	 * Calculate depth of a node from root
	 *
	 * @param string $nodeUuid  The node UUID
	 * @param array  $parentMap Parent mapping array, without an entry for the root.
	 *
	 * @return int Depth from root
	 *
	 * @psalm-return int<0, 20>
	 */
	private function calculateDepthFromRoot(string $nodeUuid, array $parentMap): int {
		$depth = 0;
		$current = $nodeUuid;

		while (($parentMap[$current] ?? null) !== null && ($depth < 20) === true) {
			$depth++;
			$current = $parentMap[$current];
		}

		return $depth;
	}//end calculateDepthFromRoot()

	/**
	 * Get table prefix for raw SQL queries
	 *
	 * Nextcloud uses 'oc_' prefix by default but can be customized.
	 * This method ensures we use the correct prefix for raw SQL.
	 *
	 * @return string Table prefix (e.g., 'oc_')
	 */
	private function getTablePrefix(): string {
		return $this->config->getSystemValue('dbtableprefix', 'oc_');
	}//end getTablePrefix()
}//end class
