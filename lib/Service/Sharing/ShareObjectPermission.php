<?php

/**
 * Answers whether the session user may change the shares of an object.
 *
 * Split out of ShareLinkService: editing an object's shares takes the
 * object's `update` right, and revoking a share takes either ownership of
 * the share or that right on a share the app's account made.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sharing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-shares/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sharing;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCP\Share\IShare;
use Throwable;

/**
 * Permission questions for creating and revoking an object's shares.
 *
 * @spec openspec/specs/integration-shares/spec.md
 */
final class ShareObjectPermission {

	/**
	 * Constructor.
	 *
	 * @param ObjectShareLookup $shares Container-backed lookups (permission handler, schema mapper, user).
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectShareLookup $shares,
	) {
	}//end __construct()

	/**
	 * Whether the caller holds the `update` right editing the object requires.
	 *
	 * @param object|null $entity The object.
	 *
	 * @return bool True when they do; false too when it cannot be asked.
	 *
	 * @spec openspec/specs/integration-shares/spec.md#requirement-permission-inheritance
	 */
	public function mayUpdateObject(?object $entity): bool {
		$permissions = $this->shares->lookup(serviceName: 'OCA\\OpenRegister\\Service\\Object\\PermissionHandlerInterface');
		if (($entity instanceof ObjectEntity) === false || $permissions === null) {
			return false;
		}

		return $this->askUpdateRight(permissions: $permissions, entity: $entity);
	}//end mayUpdateObject()

	/**
	 * Whether the caller may revoke the share: their own, or the app account's with the update right.
	 *
	 * Both questions are always asked, in this order. The caller is the session user.
	 *
	 * @param IShare      $share        The share.
	 * @param object|null $entity       The object.
	 * @param string|null $systemUserId The uid of the app's account, or null when it cannot be reached.
	 *
	 * @return bool True when the caller may revoke it.
	 *
	 * @spec openspec/specs/integration-shares/spec.md#requirement-permission-inheritance
	 */
	public function mayRevoke(IShare $share, ?object $entity, ?string $systemUserId): bool {
		$userId    = $this->shares->currentUserId();
		$isCallers = ($share->getSharedBy() === $userId || $share->getShareOwner() === $userId);
		$isManaged = ($share->getSharedBy() === $systemUserId && $this->mayUpdateObject(entity: $entity) === true);

		return $isCallers === true || $isManaged === true;
	}//end mayRevoke()

	/**
	 * Ask the permission handler for the update right on the object; false when it cannot answer.
	 *
	 * False too when the schema mapper cannot be reached.
	 *
	 * @param object       $permissions The permission handler.
	 * @param ObjectEntity $entity      The object.
	 *
	 * @return bool True when the caller holds the right.
	 */
	private function askUpdateRight(object $permissions, ObjectEntity $entity): bool {
		$schemas = $this->shares->lookup(serviceName: 'OCA\\OpenRegister\\Db\\SchemaMapper');
		if ($schemas === null) {
			return false;
		}

		try {
			return $permissions->hasPermission(
				ask: (new PermissionAsk(schema: $schemas->find((int)$entity->getSchema()), action: 'update'))
					->askedBy(userId: null, objectOwner: $entity->getOwner())
					->about(object: $entity, register: null)
			);
		} catch (Throwable $e) {
			return false;
		}
	}//end askUpdateRight()

}//end class
