<?php

/**
 * Writes an applied held grant to the access change log.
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

use OCA\OpenRegister\Kernel\Contracts\Core\RegisterAccessChangeLogInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaAccessChangeLogInterface;
use OCA\OpenRegister\Service\AuthorizationChange;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Records an applied register or schema grant; a failing log row never undoes the grant.
 *
 * @spec openspec/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */
class HeldGrantChangeLog {
	/**
	 * Constructor.
	 *
	 * @param RegisterAccessChangeLogInterface $registerLog Records an applied register grant.
	 * @param SchemaAccessChangeLogInterface   $schemaLog   Records an applied schema grant.
	 * @param LoggerInterface                  $logger      Records a log row that could not be written.
	 */
	public function __construct(
		private readonly RegisterAccessChangeLogInterface $registerLog,
		private readonly SchemaAccessChangeLogInterface $schemaLog,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record a grant applied to a schema.
	 *
	 * @param AuthorizationChange $change The schema's authorization before and after.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	public function schemaChanged(AuthorizationChange $change): void {
		$this->write(write: fn () => $this->schemaLog->recordSchemaChange(change: $change));
	}//end schemaChanged()

	/**
	 * Record a grant applied to a register.
	 *
	 * @param AuthorizationChange $change The register's authorization before and after.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	public function registerChanged(AuthorizationChange $change): void {
		$this->write(write: fn () => $this->registerLog->recordRegisterChange(change: $change));
	}//end registerChanged()

	/**
	 * Write an access change log row; a failing log never undoes the applied grant.
	 *
	 * @param callable $write Writes the row.
	 *
	 * @return void
	 */
	private function write(callable $write): void {
		try {
			$write();
		} catch (Throwable $failure) {
			$this->logger->warning(
				message: '[HardeningHeldGrantController] A confirmed grant was applied but not written to the access change log',
				context: ['exception' => $failure->getMessage()]
			);
		}
	}//end write()
}//end class
