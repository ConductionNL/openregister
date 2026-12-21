<?php

/**
 * OpenRegister ShareChangeAudit
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sharing
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/integration-shares/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sharing;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCP\Share\IShare;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The object side of a share change: whether the caller may change the object's shares (the `update` right),
 * and the grant/revoke entries on the object's audit trail under the session user. The share itself is made by
 * the app's account, so the trail entry is the only record of who asked.
 *
 * @spec openspec/specs/integration-shares/spec.md
 */
final class ShareChangeAudit {

	/**
	 * Constructor.
	 *
	 * @param ObjectShareLookup $shares Late-bound container lookups.
	 * @param LoggerInterface   $logger Logs an entry the trail did not take.
	 */
	public function __construct(
		private readonly ObjectShareLookup $shares,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether the caller holds the `update` right editing the object requires.
	 *
	 * @param object|null $entity The object.
	 *
	 * @return bool True when they do; false too when it cannot be asked.
	 *
	 * @spec openspec/specs/integration-shares/spec.md
	 */
	public function mayUpdateObject(?object $entity): bool {
		$permissions = $this->shares->lookup(serviceName: 'OCA\\OpenRegister\\Service\\Object\\PermissionHandlerInterface');
		if (($entity instanceof ObjectEntity) === false || $permissions === null) {
			return false;
		}

		return $this->askUpdateRight(permissions: $permissions, entity: $entity);
	}//end mayUpdateObject()

	/**
	 * Put a share on the object's audit trail under the session user.
	 *
	 * A failed entry is logged: the share has already changed.
	 *
	 * @param object|null $entity The object.
	 * @param IShare      $share  The created share.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-shares/spec.md
	 */
	public function auditGrant(?object $entity, IShare $share): void {
		try {
			$this->auditorFor(entity: $entity)?->recordGrant(object: $entity, grant: $this->grantOf(share: $share), admittedAs: 'update');
		} catch (Throwable $e) {
			$this->logUnaudited(error: $e);
		}
	}//end auditGrant()

	/**
	 * Put a revoked share on the object's audit trail under the session user.
	 *
	 * A failed entry is logged: the share has already been deleted.
	 *
	 * @param object|null $entity The object.
	 * @param IShare      $share  The revoked share.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-shares/spec.md
	 */
	public function auditRevoke(?object $entity, IShare $share): void {
		try {
			$this->auditorFor(entity: $entity)?->recordRevoke(object: $entity, grant: $this->grantOf(share: $share), admittedAs: 'update');
		} catch (Throwable $e) {
			$this->logUnaudited(error: $e);
		}
	}//end auditRevoke()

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

	/**
	 * The grant-change auditor, or null when there is nothing to audit against or no auditor.
	 *
	 * @param object|null $entity The object.
	 *
	 * @return object|null The auditor, only for an ObjectEntity.
	 */
	private function auditorFor(?object $entity): ?object {
		$auditor = $this->shares->lookup(serviceName: 'OCA\\OpenRegister\\Service\\Rbac\\GrantChangeAuditor');
		if (($entity instanceof ObjectEntity) === false) {
			return null;
		}

		return $auditor;
	}//end auditorFor()

	/**
	 * The grant the audit trail records for a share.
	 *
	 * @param IShare $share The share.
	 *
	 * @return array{id: string, type: string, sharedWith: string|null, permissions: int}
	 */
	private function grantOf(IShare $share): array {
		return [
			'id' => $share->getId(),
			'type' => (string)$share->getShareType(),
			'sharedWith' => $share->getSharedWith(),
			'permissions' => $share->getPermissions(),
		];
	}//end grantOf()

	/**
	 * Log a share change the audit trail did not take.
	 *
	 * @param Throwable $error Why the entry failed.
	 *
	 * @return void
	 */
	private function logUnaudited(Throwable $error): void {
		$this->logger->error(
			'ShareLinkService: a share change was not audited: ' . $error->getMessage(),
			['app' => 'openregister']
		);
	}//end logUnaudited()
}//end class
