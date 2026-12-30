<?php

/**
 * The object an object-bound entity relation names.
 *
 * Moved out of RelationSubjectWriteAccess, which checks update rights on that object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityRelationInterface;
use Psr\Log\LoggerInterface;

/**
 * Finds the object a relation names, in the register and schema it names, or denies with a warning.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
class RelationObjectResolver {
	/**
	 * ObjectEntity loader.
	 *
	 * @var MagicObjectFinderInterface
	 */
	private readonly MagicObjectFinderInterface $magicMapper;

	/**
	 * Register and schema loader.
	 *
	 * @var RegisterSchemaCatalogInterface
	 */
	private readonly RegisterSchemaCatalogInterface $catalog;

	/**
	 * Structured log sink.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param EntityRelationsControllerServices $services The entity relations controller services.
	 */
	public function __construct(EntityRelationsControllerServices $services) {
		$this->catalog     = $services->mappers->catalog;
		$this->magicMapper = $this->catalog->tables();
		$this->logger      = $services->platform->session->logger;
	}//end __construct()

	/**
	 * Resolve the relation's object, disambiguated by register and schema when given.
	 *
	 * @param EntityRelationInterface $relation Relation row with a positive object id.
	 *
	 * @return ObjectEntity|null The object, or null (logged) when any lookup fails.
	 */
	public function resolve(EntityRelationInterface $relation): ObjectEntity|null {
		try {
			return $this->magicMapper->find(
				identifier: $relation->getObjectId(),
				register: $this->findRegister(registerId: $relation->getRegisterId()),
				schema: $this->findSchema(schemaId: $relation->getSchemaId())
			);
		} catch (\Throwable $e) {
			$this->warnUnresolved(relation: $relation, error: $e);
			return null;
		}
	}//end resolve()

	/**
	 * Log that a relation's object could not be resolved, so the check denies.
	 *
	 * @param EntityRelationInterface $relation The relation.
	 * @param \Throwable     $error    Why the lookup failed.
	 *
	 * @return void
	 */
	private function warnUnresolved(EntityRelationInterface $relation, \Throwable $error): void {
		$this->warnDenial(
			message: '[EntityRelationsController] Object-bound auth check could not resolve object, denying',
			context: [
				'object_id'   => $relation->getObjectId(),
				'register_id' => $relation->getRegisterId(),
				'schema_id'   => $relation->getSchemaId(),
				'error'       => $error->getMessage(),
			]
		);
	}//end warnUnresolved()

	/**
	 * The register of an id, or null when there is no id.
	 *
	 * @param int|string|null $registerId The register id, or null.
	 *
	 * @return Register|null The register.
	 */
	private function findRegister(int|string|null $registerId): ?Register {
		if ($registerId === null) {
			return null;
		}

		return $this->catalog->registers()->find($registerId);
	}//end findRegister()

	/**
	 * The schema of an id, or null when there is no id.
	 *
	 * @param int|string|null $schemaId The schema id, or null.
	 *
	 * @return Schema|null The schema.
	 */
	private function findSchema(int|string|null $schemaId): ?Schema {
		if ($schemaId === null) {
			return null;
		}

		return $this->catalog->schemas()->find($schemaId);
	}//end findSchema()

	/**
	 * Log a denial caused by a failed lookup (warning), with this file and line first.
	 *
	 * @param string               $message The log message.
	 * @param array<string, mixed> $context The denial's context.
	 *
	 * @return void
	 */
	private function warnDenial(string $message, array $context): void {
		$this->logger->warning(message: $message, context: array_merge(['file' => __FILE__, 'line' => __LINE__], $context));
	}//end warnDenial()
}//end class
