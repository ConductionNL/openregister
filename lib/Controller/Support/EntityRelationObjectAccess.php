<?php

/**
 * Object, register and schema loading for the entity-relation write check.
 *
 * Loads the object a relation (or its file or email) points at and asks the
 * same object-update verdict the rest of OpenRegister uses for object writes.
 * A lookup that fails is logged at `warning` and denies.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 *       "A PATCH /api/entity-relations/{id} endpoint MUST exist with a decision-only field whitelist"
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityRelationInterface;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use Psr\Log\LoggerInterface;

/**
 * Whether a user may update the object an entity relation points at.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class EntityRelationObjectAccess {

	/**
	 * Object loader.
	 *
	 * @var MagicObjectFinderInterface
	 */
	private readonly MagicObjectFinderInterface $magicMapper;

	/**
	 * Constructor.
	 *
	 * @param ObjectAccessInterface          $permissionHandler RBAC verdict for object writes.
	 * @param RegisterSchemaCatalogInterface $catalog           Register, schema and object loaders.
	 * @param LoggerInterface                $logger            Structured log sink.
	 */
	public function __construct(
		private readonly ObjectAccessInterface $permissionHandler,
		private readonly RegisterSchemaCatalogInterface $catalog,
		private readonly LoggerInterface $logger,
	) {
		$this->magicMapper = $catalog->tables();
	}//end __construct()

	/**
	 * Object-bound authz: caller MUST hold `update` permission on the
	 * specific ObjectEntity. Reuses `ObjectAccessInterface::hasPermission`
	 * — the same verdict the rest of OR runs for object writes, so this
	 * PATCH cannot grant access the saveObject path would have denied.
	 *
	 * Lookup uses register + schema disambiguation when both are
	 * available (the multi-table magic schema means object_id is not
	 * globally unique). When either is missing on the relation, falls
	 * back to the magic-mapper's cross-table find, which yields
	 * `DoesNotExistException` if no match — denied.
	 *
	 * @param EntityRelationInterface $relation Relation row with a positive object id.
	 * @param string         $userId   Acting user UID.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function canUpdateRelationObject(EntityRelationInterface $relation, string $userId): bool {
		$object = $this->resolveRelationObject(relation: $relation);
		if ($object === null) {
			return false;
		}

		return $this->mayUpdate(object: $object, schemaId: $relation->getSchemaId(), userId: $userId, subjectId: $relation->getObjectId());
	}//end canUpdateRelationObject()

	/**
	 * Whether the user holds `update` on the object, under its schema's rules.
	 *
	 * @param ObjectEntity $object   The object.
	 * @param string|null  $schemaId The schema the relation names, or null for the object's own.
	 * @param string       $userId    Acting user UID.
	 * @param int|null     $subjectId The relation's object or file id, for the denial log.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function mayUpdate(ObjectEntity $object, ?string $schemaId, string $userId, ?int $subjectId): bool {
		$resolvedSchemaId = ($schemaId ?? (string)$object->getSchema());
		$resolvedSchema   = $this->loadSchemaOrDeny(
			schemaId: $resolvedSchemaId,
			warning: self::schemaDenial(schemaId: $resolvedSchemaId, subjectId: $subjectId)
		);
		if ($resolvedSchema === null) {
			return false;
		}

		return $this->permissionHandler->hasPermission(
			ask: $this->updateAsk(schema: $resolvedSchema, object: $object)->askedBy(userId: $userId, objectOwner: $object->getOwner())
		);
	}//end mayUpdate()

	/**
	 * The denial logged when an object-bound check cannot load the schema.
	 *
	 * @param string   $schemaId  The schema that could not be loaded.
	 * @param int|null $subjectId The relation's object or file id.
	 *
	 * @return AuthDenialWarning
	 */
	private static function schemaDenial(string $schemaId, ?int $subjectId): AuthDenialWarning {
		return new AuthDenialWarning(
			message: '[EntityRelationsController] Object-bound auth check could not load schema, denying',
			context: ['object_id' => $subjectId, 'schema_id' => $schemaId]
		);
	}//end schemaDenial()

	/**
	 * The `update` ask about one object; the caller adds who asks.
	 *
	 * @param Schema       $schema The object's schema.
	 * @param ObjectEntity $object The object.
	 *
	 * @return PermissionAsk The ask.
	 */
	private function updateAsk(Schema $schema, ObjectEntity $object): PermissionAsk {
		return (new PermissionAsk(schema: $schema, action: 'update'))->about(object: $object, register: null);
	}//end updateAsk()

	/**
	 * Resolve the relation's object, disambiguated by register and schema when given.
	 *
	 * @param EntityRelationInterface $relation Relation row with a positive object id.
	 *
	 * @return ObjectEntity|null The object, or null (logged) when any lookup fails.
	 */
	private function resolveRelationObject(EntityRelationInterface $relation): ObjectEntity|null {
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
	}//end resolveRelationObject()

	/**
	 * Log that a relation's object could not be resolved, so the check denies.
	 *
	 * @param EntityRelationInterface $relation The relation.
	 * @param \Throwable     $error    Why the lookup failed.
	 *
	 * @return void
	 */
	private function warnUnresolved(EntityRelationInterface $relation, \Throwable $error): void {
		$this->logger->warning(
			message: '[EntityRelationsController] Object-bound auth check could not resolve object, denying',
			context: [
				'file'        => __FILE__,
				'line'        => __LINE__,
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
	 * Load the schema the permission verdict is taken against.
	 *
	 * @param string            $schemaId The schema identifier.
	 * @param AuthDenialWarning $warning  The warning logged, with its subject keys, when it does not load.
	 *
	 * @return Schema|null The schema, or null (logged) when it does not load.
	 */
	private function loadSchemaOrDeny(string $schemaId, AuthDenialWarning $warning): ?Schema {
		try {
			return $this->catalog->schemas()->find($schemaId);
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: $warning->message,
				context: array_merge(
					['file' => __FILE__, 'line' => __LINE__],
					$warning->context,
					['error' => $e->getMessage()]
				)
			);
			return null;
		}
	}//end loadSchemaOrDeny()

	/**
	 * Find an object by identifier, in its register when one is named.
	 *
	 * A register id that is null, 0 or empty names no register, and the object
	 * is then looked up without one.
	 *
	 * @param string          $identifier The object's uuid.
	 * @param int|string|null $registerId The register id, if any.
	 *
	 * @return ObjectEntity The object.
	 *
	 * @throws \Throwable When the register or the object does not load.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function findInRegister(string $identifier, int|string|null $registerId): ObjectEntity {
		// Defensively coerce via empty(): the register id may be null
		// or 0 when the link names no register.
		$register = null;
		if (empty($registerId) === false) {
			$register = $this->catalog->registers()->find((string)$registerId);
		}

		return $this->magicMapper->find(identifier: $identifier, register: $register);
	}//end findInRegister()

	/**
	 * Whether the user may update an object, under the schema the object names.
	 *
	 * @param ObjectEntity      $object  The object.
	 * @param string            $userId  Acting user UID.
	 * @param AuthDenialWarning $warning What to log when the schema does not load.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function mayUpdateUnder(ObjectEntity $object, string $userId, AuthDenialWarning $warning): bool {
		$schema = $this->loadSchemaOrDeny(schemaId: (string)$object->getSchema(), warning: $warning);
		return $schema !== null && $this->permissionHandler->hasPermission(
			ask: $this->updateAsk(schema: $schema, object: $object)->askedBy(userId: $userId, objectOwner: $object->getOwner())
		);
	}//end mayUpdateUnder()
}//end class
