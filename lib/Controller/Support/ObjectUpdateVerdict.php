<?php

/**
 * Whether the acting user may update an object, in the schema it is checked in.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use Psr\Log\LoggerInterface;

/**
 * The object-update verdict behind the file, object and email paths of the relation write check.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
class ObjectUpdateVerdict {
	/**
	 * RBAC verdict.
	 *
	 * @var ObjectAccessInterface
	 */
	private readonly ObjectAccessInterface $permissionHandler;

	/**
	 * Schema loader.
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
		$this->permissionHandler = $services->domain->permissionHandler;
		$this->catalog           = $services->mappers->catalog;
		$this->logger            = $services->platform->session->logger;
	}//end __construct()

	/**
	 * Whether the user holds `update` on the object, under its schema's rules.
	 *
	 * @param ObjectEntity      $object The object.
	 * @param UpdateRightsCheck $check  Who asks, the schema id when the relation names one, and the subject for the log.
	 *
	 * @return bool
	 */
	public function allows(ObjectEntity $object, UpdateRightsCheck $check): bool {
		$resolvedSchemaId = ($check->schemaId() ?? (string)$object->getSchema());
		$resolvedSchema   = $this->loadSchemaOrDeny(
			schemaId: $resolvedSchemaId,
			warning: ($check->denial() ?? self::schemaDenial(schemaId: $resolvedSchemaId, subjectId: $check->subjectId))
		);
		if ($resolvedSchema === null) {
			return false;
		}

		return $this->permissionHandler->hasPermission(
			ask: $this->updateAsk(schema: $resolvedSchema, object: $object)->askedBy(userId: $check->userId, objectOwner: $object->getOwner())
		);
	}//end allows()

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
}//end class
