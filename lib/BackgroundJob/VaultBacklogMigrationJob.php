<?php

/**
 * Every 15 minutes, move legacy vault credential secrets into Doriath (#4010).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-lazy-migration-of-vault-secrets-to-doriath
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Service\Credential\VaultBacklogMigrator;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/**
 * Runs the vault backlog sweep, so a background call never waits for its owner to sign in.
 *
 * Does nothing while Doriath is not the active credential store, and costs one
 * indexed query once the backlog is empty.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-lazy-migration-of-vault-secrets-to-doriath
 */
class VaultBacklogMigrationJob extends TimedJob {

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory         $time     The clock.
	 * @param VaultBacklogMigrator $migrator Moves the secrets.
	 * @param LoggerInterface      $logger   Records the counts.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly VaultBacklogMigrator $migrator,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: 900);
	}//end __construct()

	/**
	 * Run one sweep.
	 *
	 * @param mixed $argument Unused.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) TimedJob's signature.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-lazy-migration-of-vault-secrets-to-doriath
	 */
	#[\Override]
	protected function run(mixed $argument): void {
		$tally = $this->migrator->migrate();
		if (($tally['migrated'] + $tally['cleared']) > 0) {
			$this->logger->info(message: '[VaultBacklogMigrationJob] vault credential sweep', context: $tally);
		}
	}//end run()
}//end class
