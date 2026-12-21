<?php

/**
 * ObjectListingInterface: Lists and counts objects, plainly or by search query, and reads an object's logs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Objects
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

namespace OCA\OpenRegister\Kernel\Contracts\Objects;

use OCA\OpenRegister\Contract\ObjectSelection;
use OCA\OpenRegister\Kernel\Contracts\Value\AccessScope;

/**
 * Lists and counts objects, plainly or by search query, and reads an object's logs.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface}, which extends it.
 */
interface ObjectListingInterface
{

    /**
     * Find all objects matching the configuration.
     *
     * @param array $config        Configuration array containing:
     *                             - limit: Maximum number of
     *                             objects to return - offset:
     *                             Number of objects to skip -
     *                             filters: Filter criteria -
     *                             sort: Sort criteria - search:
     *                             Search term - extend:
     *                             Properties to extend - files:
     *                             Whether to include file
     *                             information - uses: Filter by
     *                             object usage - register:
     *                             Optional register to filter by
     *                             - schema: Optional schema to
     *                             filter by - unset: Fields to
     *                             unset from results - fields:
     *                             Fields to include in results -
     *                             ids: Array of IDs or UUIDs to
     *                             filter by
     * @param bool  $_rbac         Whether to apply RBAC checks (default: true). Deprecated: pass $scope.
     * @param bool  $_multitenancy Whether to apply multitenancy filtering (default: true). Deprecated: pass $scope.
     * @param AccessScope|null $scope         Which access checks apply; wins over $_rbac and $_multitenancy when given.
     *
     * @return array Array of objects matching the configuration
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)  Complex configuration handling requires multiple branches
     * @SuppressWarnings(PHPMD.NPathComplexity)       Many configuration options create many execution paths
     *
     * @spec exclude Facade preparing config then delegating to the GetObject handler; list/search behavior owned by zoeken-filteren.
     */
    public function findAll(array $config=[], bool $_rbac=true, bool $_multitenancy=true, ?AccessScope $scope=null): array;

    /**
     * Counts the number of objects matching the given criteria.
     *
     * @param array $config Configuration array containing:
     *                      - limit: Maximum number of objects to return
     *                      - offset: Number of objects to skip
     *                      - filters: Filter criteria
     *                      - sort: Sort criteria
     *                      - search: Search term
     *                      - extend: Properties to extend
     *                      - files: Whether to include file information
     *                      - uses: Filter by object usage
     *                      - register: Optional register to filter by
     *                      - schema: Optional schema to filter by
     *                      - unset: Fields to unset from results
     *                      - fields: Fields to include in results
     *                      - ids: Array of IDs or UUIDs to filter by
     *
     * @return int The number of matching objects.
     *
     * @throws \Exception If register or schema is not set
     *
     * @spec exclude Facade injecting register/schema context then delegating to ObjectMapper::countAll(); count behavior owned by zoeken-filteren.
     */
    public function count(array $config=[]): int;

    /**
     * Count objects using clean query structure
     *
     * This method provides an optimized count interface that mirrors the searchObjects
     * functionality but returns only the count of matching objects. It uses the new
     * countSearchObjects method which is optimized for counting operations.
     *
     * @param array<string, mixed> $query         The search query array containing filters and options
     *                                            - @self: Metadata filters (register, schema, uuid,
     *                                            etc.) - Direct keys: Object field filters for JSON
     *                                            data - _includeDeleted: Include soft-deleted objects
     *                                            - _search: Full-text search term
     * @param bool                 $_rbac         Whether to apply RBAC checks (default: true) Deprecated: pass $scope.
     * @param bool                 $_multitenancy Whether to apply multitenancy filtering (default: true) Deprecated: pass $scope.
     * @param ObjectSelection      $selection     The object ids and the uses filter the count is restricted to
     * @param AccessScope|null     $scope         Which access checks apply; wins over $_rbac and $_multitenancy when given.
     *
     * @psalm-param   array<string, mixed> $query
     * @phpstan-param array<string, mixed> $query
     *
     * @return int The number of objects matching the criteria
     *
     * @psalm-return   int
     * @phpstan-return int
     *
     * @throws \OCP\DB\Exception If a database error occurs
     *
     * @spec exclude Resolves org context then delegates to ObjectMapper::countSearchObjects(); count behavior owned by zoeken-filteren.
     */
    public function countSearchObjects(
    	array $query=[], bool $_rbac=true, bool $_multitenancy=true, ObjectSelection $selection=new ObjectSelection(), ?AccessScope $scope=null
    ): int;

    /**
     * List objects with filtering and pagination
     *
     * @param array $query         Search query parameters
     * @param bool  $_rbac         Apply RBAC filters Deprecated: pass $scope.
     * @param bool  $_multitenancy Apply multitenancy filters Deprecated: pass $scope.
     * @param AccessScope|null $scope         Which access checks apply; wins over $_rbac and $_multitenancy when given.
     *
     * @return \OCA\OpenRegister\Db\ObjectEntity[]|int
     *
     * @throws \Exception If listing fails
     *
     * @psalm-return int<0, max>|list<\OCA\OpenRegister\Db\ObjectEntity>
     *
     * @spec exclude Facade alias delegating to searchObjects(); listing behavior owned by zoeken-filteren.
     */
    public function listObjects(array $query=[], bool $_rbac=true, bool $_multitenancy=true, ?AccessScope $scope=null): array|int;

    /**
     * Get logs for an object.
     *
     * @param string $uuid          The UUID of the object
     * @param array  $filters       Optional filters to apply
     * @param bool   $_rbac         Whether to apply RBAC checks (default: true). Deprecated: pass $scope.
     * @param bool   $_multitenancy Whether to apply multitenancy filtering (default: true). Deprecated: pass $scope.
     * @param AccessScope|null $scope         Which access checks apply; wins over $_rbac and $_multitenancy when given.
     *
     * @return \OCA\OpenRegister\Db\AuditTrail[] Array of log entries
     *
     * @psalm-return array<\OCA\OpenRegister\Db\AuditTrail>
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     *
     * @spec exclude Find-then-delegate to GetObject::findLogs(); audit-log read owned by audit-trail-immutable.
     */
    public function getLogs(string $uuid, array $filters=[], bool $_rbac=true, bool $_multitenancy=true, ?AccessScope $scope=null): array;

}//end interface
