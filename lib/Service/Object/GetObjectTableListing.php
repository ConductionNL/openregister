<?php

/**
 * GetObjectTableListing — lists objects from the magic table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\MagicMapper\MagicListRequest;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * Builds the table listing request of an object list and runs it.
 *
 * Split out of {@see GetObject}.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
class GetObjectTableListing
{
    /**
     * Constructor.
     *
     * @param MagicObjectFinderInterface $finder The object finder.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    public function __construct(
        private readonly MagicObjectFinderInterface $finder
    ) {
    }//end __construct()

    /**
     * List the objects a request selects, with the RBAC and multitenancy posture threaded into the filters.
     *
     * @param ObjectListRequest $request       The scope, query and selection.
     * @param bool              $rbac          Whether RBAC applies.
     * @param bool              $multitenancy  Whether multitenancy applies.
     *
     * @return array The objects.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    public function list(ObjectListRequest $request, bool $rbac, bool $multitenancy): array
    {
        // Thread the RBAC / multitenancy posture into the filters so the search
        // handler honours them. These are read from the query array downstream;
        // passing them only as method arguments left them silently dropped, so
        // a caller's `_rbac:false` (e.g. installer/system context) had no effect.
        $listRequest = new MagicListRequest(
            table: self::tableOf(scope: $request->scope),
            query: self::postured(query: $request->query, rbac: $rbac, multitenancy: $multitenancy),
            ids: $request->selection->ids,
            uses: $request->selection->uses
        );

        return $this->finder->findAllListed(request: $listRequest);
    }//end list()

    /**
     * The listing query with the caller's RBAC and multitenancy posture added to its filters.
     *
     * @param ListQuery $query        The caller's page, filters, sort and search.
     * @param bool      $rbac         Whether to apply RBAC checks.
     * @param bool      $multitenancy Whether to apply multitenancy filtering.
     *
     * @return ListQuery The query the search handler reads.
     *
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The two postures are flags by nature.
     */
    private static function postured(ListQuery $query, bool $rbac, bool $multitenancy): ListQuery
    {
        return new ListQuery(
            limit: $query->limit,
            offset: $query->offset,
            filters: array_merge($query->filters, ['_rbac' => $rbac, '_multitenancy' => $multitenancy]),
            sort: $query->sort,
            search: $query->search
        );
    }//end postured()

    /**
     * The table a listing reads: its register and schema, or null when either is open.
     *
     * @param ReadScope $scope The register and schema being read.
     *
     * @return RegisterSchema|null The table.
     */
    private static function tableOf(ReadScope $scope): ?RegisterSchema
    {
        if ($scope->register === null || $scope->schema === null) {
            return null;
        }

        return new RegisterSchema(register: $scope->register, schema: $scope->schema);
    }//end tableOf()
}//end class
