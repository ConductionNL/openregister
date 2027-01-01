<?php
/**
 * ObjectNoteAsRights: whether a user may file a note on one object under another account.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectNoteAsRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\WriteCause;

/**
 * Loads the object as a lookup and asks the permission check for `noteAs`, when its block declares it.
 *
 * Like `assign`, `noteAs` is never answered by the open default: a schema
 * with no block, which the rules treat as open, would otherwise let every
 * caller put words in a colleague's mouth. A declared verb is decided by the
 * one evaluator, so denies, private scopes and object grants apply.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
 *
 * @spec openspec/changes/note-as-another-author-right/specs/flow-object-notes-and-follows/spec.md
 */
class ObjectNoteAsRights implements ObjectNoteAsRightsInterface {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface  $objects     Loads the object under the current identity's RBAC.
	 * @param SchemaMapperInterface      $schemas     Resolves the object's schema.
	 * @param PermissionHandlerInterface $permissions Resolves the object's block and answers the `noteAs` check.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly SchemaMapperInterface $schemas,
		private readonly PermissionHandlerInterface $permissions,
	) {
	}//end __construct()

	/**
	 * Whether the user may file a note on the object with this uuid under another account.
	 *
	 * @param string $uuid   The object uuid.
	 * @param string $userId The user the check is for.
	 *
	 * @return bool True when the object loads, its block declares `noteAs` and the user holds it.
	 *
	 * @spec openspec/changes/note-as-another-author-right/specs/flow-object-notes-and-follows/spec.md
	 */
	#[\Override]
	public function mayNoteAsOnObject(string $uuid, string $userId): bool {
		// A lookup for the check, not a person opening the object: no recent read is recorded.
		$object = (new WriteCause())->asLookup(fn () => $this->objects->find(id: $uuid));
		if (($object instanceof ObjectEntity) === false) {
			return false;
		}

		$schema = $this->schemas->find((string)$object->getSchema());
		if ($this->declaresNoteAs(schema: $schema, object: $object) === false) {
			return false;
		}

		return $this->permissions->hasPermission(
			ask: (new PermissionAsk(schema: $schema, action: self::VERB))
				->askedBy(userId: $userId, objectOwner: $object->getOwner())
				->about(object: $object, register: null)
		);
	}//end mayNoteAsOnObject()

	/**
	 * Whether the object's block declares `noteAs` with at least one rule.
	 *
	 * @param Schema       $schema The object's schema.
	 * @param ObjectEntity $object The object.
	 *
	 * @return bool True when the verb is declared and not empty.
	 */
	private function declaresNoteAs(Schema $schema, ObjectEntity $object): bool {
		$declared = ($this->permissions->resolveAuthorization(schema: $schema, object: $object)[self::VERB] ?? null);

		return is_array($declared) === true && $declared !== [];
	}//end declaresNoteAs()
}//end class
