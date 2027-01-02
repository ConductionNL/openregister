<?php

/**
 * Puts a created or revoked share on the object's audit trail.
 *
 * Split out of ShareLinkService. The share itself is made by the app's
 * account, so this entry is the only record of who asked for it.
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
use OCP\Share\IShare;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Records share grants and revokes through the grant-change auditor.
 *
 * @spec openspec/specs/integration-shares/spec.md
 */
final class ShareChangeAudit {

	/**
	 * Constructor.
	 *
	 * @param ObjectShareLookup $shares Container-backed lookups (resolves the auditor).
	 * @param LoggerInterface   $logger Logger for entries the trail did not take.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectShareLookup $shares,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Put a created share on the object's audit trail under the session user.
	 *
	 * A failed entry is logged: the share has already changed.
	 *
	 * @param object|null $entity The object.
	 * @param IShare      $share  The created share.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-shares/spec.md#requirement-read-revoke-only
	 */
	public function recordGrant(?object $entity, IShare $share): void {
		try {
			$this->auditorFor(entity: $entity)?->recordGrant(object: $entity, grant: $this->grantOf(share: $share), admittedAs: 'update');
		} catch (Throwable $e) {
			$this->logUnaudited(error: $e);
		}
	}//end recordGrant()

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
	 * @spec openspec/specs/integration-shares/spec.md#requirement-read-revoke-only
	 */
	public function recordRevoke(?object $entity, IShare $share): void {
		try {
			$this->auditorFor(entity: $entity)?->recordRevoke(object: $entity, grant: $this->grantOf(share: $share), admittedAs: 'update');
		} catch (Throwable $e) {
			$this->logUnaudited(error: $e);
		}
	}//end recordRevoke()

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
