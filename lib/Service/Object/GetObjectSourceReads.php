<?php

/**
 * GetObjectSourceReads — reads served from an external object source.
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

use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ObjectSource\SourcedTable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Reads objects live from the provider a schema's `x-openregister-object-source` names.
 *
 * Split out of {@see GetObject}: a schema served from an external source never touches
 * the magic table, and a missing or disabled provider degrades to "not found" or an
 * empty list.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
class GetObjectSourceReads
{
    /**
     * Constructor.
     *
     * @param GetObjectSources $sources Object-source registry, the read-refusal rule and the logger.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    public function __construct(
        private readonly GetObjectSources $sources
    ) {
    }//end __construct()

    /**
     * The object source a read is served from, or null when the schema is
     * served from the magic table (no `x-openregister-object-source`).
     *
     * When a schema declares an object source whose provider is missing or
     * disabled, this logs a warning and returns a binding WITHOUT a provider,
     * so the caller degrades to an empty result instead of reading the database.
     *
     * @param ReadScope $scope The register and schema being read (no schema = magic table).
     *
     * @return ObjectSourceBinding|null The binding, or null for the magic table.
     *
     * @spec openspec/specs/object-source-providers/spec.md#requirement-read-path-delegates-to-the-provider-when-an-object-source-is-present
     */
    public function binding(ReadScope $scope): ?ObjectSourceBinding
    {
        $schema = $scope->schema;
        $source = $schema?->getObjectSource();
        if ($schema === null || $source === null) {
            return null;
        }

        return new ObjectSourceBinding(
            provider: $this->enabledProvider(schema: $schema, source: $source),
            register: $scope->register,
            schema: $schema
        );
    }//end binding()

    /**
     * The enabled provider an object-source declaration names, or null (logged) when missing or disabled.
     *
     * @param Schema $schema The schema declaring the object source.
     * @param array  $source The object-source declaration.
     *
     * @return object|null The provider
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function enabledProvider(Schema $schema, array $source): ?object
    {
        $provider = $this->sources->objectSourceRegistry->get($source['provider']);
        if ($provider === null || $provider->isEnabled() === false) {
            $this->sources->logger->warning(
                sprintf(
                    '[ObjectSource] schema "%s" declares object-source provider "%s" but it is missing or disabled — returning empty result',
                    (string) $schema->getSlug(),
                    (string) $source['provider']
                )
            );
            return null;
        }

        return $provider;
    }//end enabledProvider()

    /**
     * Fetch one object live from its object source.
     *
     * A provider reads the external store without the caller's rights, so the
     * read check runs here, on the object it answered: a caller who may not read
     * it gets the same "not found" as for an id that does not exist, which is
     * what a native schema answers (its RBAC-filtered query finds nothing). A
     * refusal that differed from a miss would tell anyone probing ids which
     * external rows exist. A read with RBAC off is not checked.
     *
     * @param ObjectSourceBinding $source  The schema's object source.
     * @param ObjectFindRequest   $request The id and whether the caller's read right is checked.
     *
     * @return ObjectEntity The object.
     *
     * @throws DoesNotExistException When the source has no such object, or the caller may not read it.
     *
     * @spec openspec/specs/dbal-virtual-registers/spec.md#requirement-read-access-parity-and-no-enumeration-oracle
     */
    public function find(ObjectSourceBinding $source, ObjectFindRequest $request): ObjectEntity
    {
        $id      = (string) $request->id;
        $virtual = $this->sourced(source: $source, id: $id);
        if ($virtual === null
            || ($request->rbac === true && $this->sources->refusesRead(schema: $source->schema, object: $virtual) === true)
        ) {
            throw new DoesNotExistException(sprintf('Object %s not found', $id));
        }

        return $virtual;
    }//end find()

    /**
     * The provider's object for an id, or null when there is none.
     *
     * A sourced table lives in a register: without one the read answers as any missing object.
     *
     * @param ObjectSourceBinding $source The schema's object source.
     * @param string              $id     The object id.
     *
     * @return ObjectEntity|null The object.
     */
    private function sourced(ObjectSourceBinding $source, string $id): ?ObjectEntity
    {
        if ($source->register === null) {
            return null;
        }

        return $source->provider?->find(
            source: new SourcedTable(table: new RegisterSchema(register: $source->register, schema: $source->schema), config: $source->config()),
            id: $id
        );
    }//end sourced()

    /**
     * List objects live from their object-source provider; a missing provider lists nothing.
     *
     * @param ObjectSourceBinding $source  The provider (null when missing or disabled), register and schema.
     * @param ObjectListRequest   $request The page, filters and ids of the listing.
     *
     * @return array The objects
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    public function findAll(ObjectSourceBinding $source, ObjectListRequest $request): array
    {
        if ($source->register === null) {
            // A sourced table lives in a register: without one there is nothing to list.
            return [];
        }

        return $source->provider?->findAll(
            source: new SourcedTable(table: new RegisterSchema(register: $source->register, schema: $source->schema), config: $source->config()),
            query: self::sourceQuery(request: $request)
        ) ?? [];
    }//end findAll()

    /**
     * The listing as an object-source provider reads it.
     *
     * @param ObjectListRequest $request The page, filters and ids of the listing.
     *
     * @return array<string, mixed> The provider query.
     */
    private static function sourceQuery(ObjectListRequest $request): array
    {
        $query = $request->query;
        return [
            'limit'   => $query->limitOrNull(),
            'offset'  => $query->offset,
            'filters' => $query->filters,
            'sort'    => $query->sort,
            'search'  => $query->search,
            'ids'     => $request->selection->ids,
        ];
    }//end sourceQuery()
}//end class
