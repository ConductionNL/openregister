<?php

/**
 * Applies a confirmed held grant to its register or schema.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\AuthorizationChange;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterCacheHandlerInterface;

/**
 * Reads the authorization a held grant's register or schema holds now, and writes a confirmed grant to it.
 *
 * @spec openspec/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */
class HeldGrantApplier {
	/**
	 * Constructor.
	 *
	 * @param RegisterServiceInterface      $registers     Applies a register grant.
	 * @param SchemaMapperInterface         $schemas       Applies a schema grant.
	 * @param RegisterCacheHandlerInterface $registerCache Dropped after a register grant.
	 * @param HeldGrantChangeLog            $changeLog     Records an applied register or schema grant.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly RegisterServiceInterface $registers,
		private readonly SchemaMapperInterface $schemas,
		private readonly RegisterCacheHandlerInterface $registerCache,
		private readonly HeldGrantChangeLog $changeLog,
	) {
	}//end __construct()

	/**
	 * The authorization block the held grant's register or schema holds now.
	 *
	 * @param array<string, mixed> $held The held grant.
	 *
	 * @return array|null The stored block.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException when the register or schema the held grant targets no longer exists
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException When its id matches more than one row.
	 */
	public function storedAuthorization(array $held): ?array {
		if ($held['kind'] === 'register') {
			return $this->registers->find(id: $held['targetId'], _multitenancy: false)->getAuthorization();
		}

		return $this->schemas->find(id: $held['targetId'], _multitenancy: false)->getAuthorization();
	}//end storedAuthorization()

	/**
	 * Write a confirmed grant to its register or schema and log the change.
	 *
	 * @param array<string, mixed> $held The confirmed grant.
	 *
	 * @return void
	 */
	public function apply(array $held): void {
		if ($held['kind'] === 'register') {
			$this->applyToRegister(held: $held);
			return;
		}

		$this->applyToSchema(held: $held);
	}//end apply()

	/**
	 * Apply a confirmed schema grant and log the authorization change.
	 *
	 * @param array<string, mixed> $held The confirmed schema grant.
	 *
	 * @return void
	 */
	private function applyToSchema(array $held): void {
		$before  = $this->storedAuthorization(held: $held);
		$updated = $this->schemas->updateFromArray(id: $held['targetId'], object: ['authorization' => $held['authorization']]);
		$this->changeLog->schemaChanged(
			change: new AuthorizationChange(
				entityId: $updated->getId(),
				entityTitle: (string) $updated->getTitle(),
				before: $before,
				after: $updated->getAuthorization()
			)
		);
	}//end applyToSchema()

	/**
	 * Write a confirmed grant to its register, drop the register's cache and log the change.
	 *
	 * @param array<string, mixed> $held The confirmed register grant.
	 *
	 * @return void
	 */
	private function applyToRegister(array $held): void {
		$before  = $this->storedAuthorization(held: $held);
		$updated = $this->registers->updateFromArray(id: $held['targetId'], data: ['authorization' => $held['authorization']]);
		$this->registerCache->invalidate(registerId: $updated->getId());
		$this->changeLog->registerChanged(
			change: new AuthorizationChange(
				entityId: $updated->getId(),
				entityTitle: (string) $updated->getTitle(),
				before: $before,
				after: $updated->getAuthorization()
			)
		);
	}//end applyToRegister()
}//end class
