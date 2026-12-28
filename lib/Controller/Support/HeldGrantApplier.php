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
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\AuthorizationAuditService;
use OCA\OpenRegister\Service\AuthorizationChange;
use OCA\OpenRegister\Service\RegisterServiceInterface;
use OCA\OpenRegister\Service\Registers\RegisterCacheHandlerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the authorization a held grant's register or schema holds now, and writes a confirmed grant to it.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */
class HeldGrantApplier {

	/**
	 * Applies a register grant.
	 *
	 * @var RegisterServiceInterface
	 */
	private readonly RegisterServiceInterface $registers;

	/**
	 * Applies a schema grant.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemas;

	/**
	 * Dropped after a register grant.
	 *
	 * @var RegisterCacheHandlerInterface
	 */
	private readonly RegisterCacheHandlerInterface $registerCache;

	/**
	 * Records an applied register or schema grant.
	 *
	 * @var AuthorizationAuditService
	 */
	private readonly AuthorizationAuditService $accessLog;

	/**
	 * Records a log row that could not be written.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Bundle the services.
	 *
	 * @param HeldGrantTargets   $targets   The registers, the schemas and the register cache.
	 * @param HeldGrantRecording $recording The access log and the logger.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	public function __construct(HeldGrantTargets $targets, HeldGrantRecording $recording) {
		$this->registers     = $targets->catalog->registers;
		$this->schemas       = $targets->catalog->schemas;
		$this->registerCache = $targets->registerCache;
		$this->accessLog     = $recording->accessLog;
		$this->logger        = $recording->logger;
	}//end __construct()

	/**
	 * The authorization block the held grant's register or schema holds now.
	 *
	 * @param array<string, mixed> $held The held grant.
	 *
	 * @return array|null The stored block.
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
		$this->log(
			write: fn () => $this->accessLog->recordSchemaChange(
				change: new AuthorizationChange(
					entityId: $updated->getId(),
					entityTitle: (string) $updated->getTitle(),
					before: $before,
					after: $updated->getAuthorization()
				)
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
		$this->log(
			write: fn () => $this->accessLog->recordRegisterChange(
				change: new AuthorizationChange(
					entityId: $updated->getId(),
					entityTitle: (string) $updated->getTitle(),
					before: $before,
					after: $updated->getAuthorization()
				)
			)
		);
	}//end applyToRegister()

	/**
	 * Write an access change log row; a failing log never undoes the applied grant.
	 *
	 * @param callable $write Writes the row.
	 *
	 * @return void
	 */
	private function log(callable $write): void {
		try {
			$write();
		} catch (Throwable $failure) {
			$this->logger->warning(
				message: '[HardeningHeldGrantController] A confirmed grant was applied but not written to the access change log',
				context: ['exception' => $failure->getMessage()]
			);
		}
	}//end log()
}//end class
