<?php

/**
 * What a holder of the special right to manage grants may let somebody else do with a record.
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
 *
 * @spec openspec/specs/object-ownership/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCP\Constants;
use OCP\Files\Folder;
use Throwable;

/**
 * The ceiling of a grant made by a holder of `grant_manage`: the schema's rules for the holder.
 *
 * A holder is not admitted to the record (REQ-OWN-007), so its own read of a
 * private record is always refused and cannot be the ceiling: that read is
 * exactly what the grant opens for somebody else. The ceiling is what the
 * schema's rules give the holder, asked without the record, so a grant never
 * carries a verb the rules do not give the holder either.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
final class GrantHolderCeiling {
	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface      $schemas     Loads the record's schema.
	 * @param PermissionHandlerInterface $permissions Answers what the schema's rules give a user.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
		private readonly PermissionHandlerInterface $permissions,
	) {
	}//end __construct()

	/**
	 * The account a holder's grant is made in: the folder's own, within the holder's ceiling.
	 *
	 * The holder is not admitted to the record, so it gets no view of the
	 * folder; the share is made in the name of the account that owns it.
	 *
	 * @param ObjectEntity $object      The record.
	 * @param Folder       $folder      The record's folder.
	 * @param string       $uid         The holder.
	 * @param int          $permissions The core permissions the share will carry.
	 *
	 * @throws NotAuthorizedException When the share asks for more than the schema's rules give the holder.
	 *
	 * @return string The uid the share is made by.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function sharerFor(ObjectEntity $object, Folder $folder, string $uid, int $permissions): string {
		$held  = $this->held(object: $object, uid: $uid);
		$owner = $folder->getOwner()?->getUID();
		if ($owner === null || ($held & Constants::PERMISSION_READ) === 0 || ($permissions & ~$held) !== 0) {
			throw new NotAuthorizedException(
				message: 'A share cannot carry more than you may do with this object'
			);
		}

		return $owner;
	}//end sharerFor()

	/**
	 * The core permissions the schema's rules give the holder on records of this kind.
	 *
	 * Read opens read; update opens update and create; delete opens delete.
	 * Without read nothing is held. Fails closed: a schema that cannot be
	 * loaded or a rule that cannot be asked holds nothing.
	 *
	 * @param ObjectEntity $object The record.
	 * @param string       $uid    The holder.
	 *
	 * @return int The core permission mask.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function held(ObjectEntity $object, string $uid): int {
		$schema = $this->schemaOf(object: $object);
		if ($schema === null) {
			return 0;
		}

		if ($this->gives(schema: $schema, uid: $uid, action: 'read') === false) {
			return 0;
		}

		$held = Constants::PERMISSION_READ;
		if ($this->gives(schema: $schema, uid: $uid, action: 'update') === true) {
			$held |= (Constants::PERMISSION_UPDATE | Constants::PERMISSION_CREATE);
		}

		if ($this->gives(schema: $schema, uid: $uid, action: 'delete') === true) {
			$held |= Constants::PERMISSION_DELETE;
		}

		return $held;
	}//end held()

	/**
	 * The record's schema, or null when the record names none or it cannot be loaded.
	 *
	 * @param ObjectEntity $object The record.
	 *
	 * @return Schema|null The schema, or null so the caller holds nothing.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	private function schemaOf(ObjectEntity $object): Schema|null {
		$schemaId = $object->getSchema();
		if ($schemaId === null || $schemaId === '') {
			return null;
		}

		try {
			return $this->schemas->find(id: $schemaId, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			return null;
		}
	}//end schemaOf()

	/**
	 * Whether the schema's rules give the user one action, asked without a record.
	 *
	 * @param Schema $schema The schema entity.
	 * @param string $uid    The user.
	 * @param string $action The action.
	 *
	 * @return bool
	 */
	private function gives(Schema $schema, string $uid, string $action): bool {
		try {
			return $this->permissions->hasPermission(
				ask: (new PermissionAsk(schema: $schema, action: $action))
					->askedBy(userId: $uid, objectOwner: null)
					->about(object: null, register: null)
			);
		} catch (Throwable $e) {
			return false;
		}
	}//end gives()
}//end class
