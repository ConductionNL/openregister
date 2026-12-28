<?php

/**
 * OpenRegister EntityReferenceResolver
 *
 * Resolves schema and register references (id, UUID, path, URL or slug) to ids.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service\Objects\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\SaveObject;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Log\LoggerInterface;

/**
 * Resolves a schema or register reference to the id it names: by direct id first, then by slug.
 *
 * Split out of RelationCascadeHandler, which delegates its SchemaReferenceResolverInterface methods here.
 *
 * @spec openspec/specs/linked-entity-types/spec.md
 */
final class EntityReferenceResolver {
	/**
	 * Schema mapper for schema lookups.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemaMapper;

	/**
	 * Register mapper for register lookups.
	 *
	 * @var RegisterMapperInterface
	 */
	private readonly RegisterMapperInterface $registerMapper;

	/**
	 * Constructor.
	 *
	 * @param SchemaCatalogInterface $catalog The register and schema mappers.
	 * @param LoggerInterface        $logger  Logs a failing slug lookup.
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	public function __construct(
		SchemaCatalogInterface $catalog,
		private readonly LoggerInterface $logger,
	) {
		$this->schemaMapper   = $catalog->schemas();
		$this->registerMapper = $catalog->registers();
	}//end __construct()

	/**
	 * The id of the schema a reference names.
	 *
	 * @param string               $reference The schema reference.
	 * @param array<string, mixed> $scope     Named arguments for the schema lookup (see RelationCascadeHandler::SYSTEM_SCOPE).
	 *
	 * @return null|numeric-string The schema id, or null when the reference names none.
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	public function schema(string $reference, array $scope): ?string {
		if (empty($reference) === true) {
			return null;
		}

		$lookup = new EntityLookup(
			kind: 'schema',
			find: fn (string $id) => $this->schemaMapper->find(...(['id' => $id] + $scope)),
			findAll: fn () => $this->schemaMapper->findAll(...$scope)
		);

		return $this->resolveIn(reference: $this->removeQueryParameters(reference: $reference), lookup: $lookup);
	}//end schema()

	/**
	 * The id of the register a reference names.
	 *
	 * @param string $reference The register reference.
	 *
	 * @return null|numeric-string The register id, or null when the reference names none.
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	public function register(string $reference): ?string {
		if (empty($reference) === true) {
			return null;
		}

		$lookup = new EntityLookup(
			kind: 'register',
			find: fn (string $id) => $this->registerMapper->find(id: $id),
			findAll: fn () => $this->registerMapper->findAll()
		);

		return $this->resolveIn(reference: $this->removeQueryParameters(reference: $reference), lookup: $lookup);
	}//end register()

	/**
	 * The id a reference names: by direct id first, then by slug.
	 *
	 * @param string       $reference The reference without query parameters.
	 * @param EntityLookup $lookup    How to find the entity by id and list the candidates.
	 *
	 * @return null|numeric-string
	 */
	private function resolveIn(string $reference, EntityLookup $lookup): ?string {
		return $this->directIdMatch(reference: $reference, find: $lookup->find)
			?? $this->slugLookup(reference: $reference, lookup: $lookup);
	}//end resolveIn()

	/**
	 * The id of the entity a direct-id reference (a numeric id or a UUID) names, or null when it is no direct id
	 * or names nothing.
	 *
	 * @param string   $reference The reference without query parameters.
	 * @param callable $find      Finds the entity by id; throws DoesNotExistException when there is none.
	 *
	 * @return string|null
	 */
	private function directIdMatch(string $reference, callable $find): ?string {
		if (is_numeric($reference) === false
			&& preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $reference) !== 1
		) {
			return null;
		}

		try {
			return (string)$find($reference)->getId();
		} catch (DoesNotExistException $e) {
			return null;
		}
	}//end directIdMatch()

	/**
	 * The id of the entity whose slug is the reference's last path segment (the whole reference without a `/`).
	 *
	 * A failing lookup is logged and yields null.
	 *
	 * @param string       $reference The reference without query parameters.
	 * @param EntityLookup $lookup    Lists the candidate entities, and names what is looked up for the log line.
	 *
	 * @return null|numeric-string
	 */
	private function slugLookup(string $reference, EntityLookup $lookup): ?string {
		try {
			return $this->slugMatch(entities: ($lookup->findAll)(), slug: array_slice(explode('/', $reference), -1)[0]);
		} catch (\Exception $e) {
			$this->logger->error(
				message: '[RelationCascadeHandler] Error finding ' . $lookup->kind . ' by slug: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}

		return null;
	}//end slugLookup()

	/**
	 * Removes query parameters from a reference string.
	 *
	 * @param string $reference The reference string to clean.
	 *
	 * @return string The cleaned reference without query parameters.
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	private function removeQueryParameters(string $reference): string {
		return explode('?', $reference, 2)[0];
	}//end removeQueryParameters()

	/**
	 * The id of the first entity whose slug equals the given slug, ignoring case.
	 *
	 * @param iterable<Schema|Register> $entities The schemas or registers.
	 * @param string                    $slug     The slug to match.
	 *
	 * @return null|numeric-string
	 */
	private function slugMatch(iterable $entities, string $slug): ?string {
		foreach ($entities as $entity) {
			if (strcasecmp($entity->getSlug(), $slug) === 0) {
				return (string)$entity->getId();
			}
		}

		return null;
	}//end slugMatch()
}//end class
