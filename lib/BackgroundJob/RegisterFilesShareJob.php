<?php

/**
 * Daily reconcile of every register's opt-in share into Files (#4473).
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-registers-files-can-be-shared-into-files-without-widening-access
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Service\File\RegisterFilesShare;
use OCA\OpenRegister\Service\File\RegisterFilesSharePolicy;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Re-runs the widening check for every register that asks for a Files share.
 *
 * A schema rule edited after the share was made may no longer cover the group;
 * this job removes the share then, so a stale grant lives at most a day.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-registers-files-can-be-shared-into-files-without-widening-access
 */
class RegisterFilesShareJob extends TimedJob {

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory            $time      The clock.
	 * @param RegisterMapperInterface $registers The register mapper.
	 * @param RegisterFilesShare      $share     Reconciles one register's share.
	 * @param LoggerInterface         $logger    Logs a register that could not be reconciled.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly RegisterMapperInterface $registers,
		private readonly RegisterFilesShare $share,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: 86400);
		$this->setTimeSensitivity(sensitivity: IJob::TIME_INSENSITIVE);
	}//end __construct()

	/**
	 * Reconcile every register that declares `filesShare`.
	 *
	 * @param mixed $argument Unused.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) TimedJob's signature.
	 */
	protected function run($argument): void {
		foreach ($this->registers->findAll(_rbac: false, _multitenancy: false) as $register) {
			if (isset($register->getConfiguration()[RegisterFilesSharePolicy::CONFIG_KEY]) === false) {
				continue;
			}

			try {
				$this->share->reconcile(register: $register);
			} catch (Throwable $e) {
				$this->logger->error(
					'[RegisterFilesShareJob] reconcile failed',
					['register' => $register->getId(), 'error' => $e->getMessage()]
				);
			}
		}
	}//end run()
}//end class
