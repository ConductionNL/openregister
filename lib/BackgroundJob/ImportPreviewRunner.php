<?php

/**
 * ImportPreviewRunner — walks a previewed import off the request.
 *
 * A municipal migration file is not small, so neither the deciding nor the
 * writing belongs in an HTTP request that a browser will time out of (D-6).
 * This queued job advances one {@see \OCA\OpenRegister\Db\ImportPreview}
 * through whichever phase it was enqueued for, while the preview record's own
 * counters report progress to anyone polling it. Each phase also runs as a
 * `bulk-action-jobs` record ({@see ImportJobTracker}), so it shows in the
 * operations console with its progress and outcome and can be cancelled there.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Db\ImportPreview;
use OCA\OpenRegister\Service\Import\ImportCommit;
use OCA\OpenRegister\Service\Import\BaseImportRun;
use OCA\OpenRegister\Service\Import\ImportJobTracker;
use OCA\OpenRegister\Db\ImportPreviewFinderInterface;
use OCA\OpenRegister\Service\Import\ImportPreviewServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use OCP\IUserManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Background executor for a previewed import.
 *
 * @psalm-suppress UnusedClass Enqueued by ImportPreviewController.
 */
class ImportPreviewRunner extends QueuedJob {

	/**
	 * Decide the rows and write nothing.
	 *
	 * @var string
	 */
	public const PHASE_PREVIEW = 'preview';

	/**
	 * Apply the decisions the preview made.
	 *
	 * @var string
	 */
	public const PHASE_COMMIT = 'commit';

	/**
	 * Write a confirmed whole base: its register, schemas and every table.
	 *
	 * @var string
	 */
	public const PHASE_BASE = 'base';

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory                  $time          Time factory.
	 * @param ImportPreviewFinderInterface  $previewMapper Preview persistence.
	 * @param ImportPreviewServiceInterface $service       The preview lifecycle.
	 * @param LoggerInterface               $logger        Logger.
	 * @param ImportJobTracker|null         $tracker       The bulk job each phase runs as.
	 * @param BaseImportRun|null            $baseRun       Writes a confirmed whole base.
	 * @param IUserManager|null             $userManager   Finds the administrator who confirmed a base.
	 * @param IUserSession|null             $userSession   The session a base import acts in.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly ImportPreviewFinderInterface $previewMapper,
		private readonly ImportPreviewServiceInterface $service,
		private readonly LoggerInterface $logger,
		private readonly ?ImportJobTracker $tracker=null,
		private readonly ?BaseImportRun $baseRun=null,
		private readonly ?IUserManager $userManager=null,
		private readonly ?IUserSession $userSession=null,
	) {
		parent::__construct(time: $time);

	}//end __construct()

	/**
	 * Run one phase of a previewed import.
	 *
	 * @param array<string, mixed> $argument Job arguments: preview_id (required),
	 *                                       phase (preview or commit),
	 *                                       source_hash (commit only).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	protected function run($argument): void {
		if ($this->phase(argument: $argument) === self::PHASE_BASE) {
			$this->runBase(argument: $argument);
			return;
		}

		$preview = $this->loadPreview(argument: $argument);
		if ($preview === null) {
			return;
		}

		$this->tracker?->open(preview: $preview, commit: $this->phase(argument: $argument) === self::PHASE_COMMIT);

		try {
			$this->runPhase(preview: $preview, argument: $argument);
			$this->tracker?->close(preview: $preview);
		} catch (Throwable $exception) {
			$this->tracker?->close(preview: $preview, failure: $exception);
			$this->logFailure(argument: $argument, exception: $exception);
		}
	}//end run()

	/**
	 * Write a confirmed whole base as the administrator who confirmed it.
	 *
	 * @param mixed $argument The job argument: job_id.
	 *
	 * @return void
	 */
	private function runBase(mixed $argument): void {
		if ($this->baseRun === null) {
			return;
		}

		$job = $this->baseRun->runnable(id: (int) ($argument['job_id'] ?? 0));
		if ($job === null) {
			$this->logger->warning(message: '[ImportPreviewRunner] Base import job '.(string) ($argument['job_id'] ?? '?').' is gone or not running');
			return;
		}

		$user = $this->userManager?->get((string) $job['startedBy']);
		$this->userSession?->setUser($user);
		try {
			$this->baseRun->run(job: $job, user: $user);
		} finally {
			$this->userSession?->setUser(null);
		}
	}//end runBase()

	/**
	 * The preview named by the job argument, or null when it is missing or gone.
	 *
	 * @param mixed $argument The job argument.
	 *
	 * @return ImportPreview|null
	 */
	private function loadPreview(mixed $argument): ?ImportPreview {
		$previewId = ($argument['preview_id'] ?? null);
		if ($previewId === null) {
			$this->logger->error(message: '[ImportPreviewRunner] Missing preview_id argument');
			return null;
		}

		try {
			return $this->previewMapper->find((int)$previewId);
		} catch (DoesNotExistException $exception) {
			$this->logger->warning(message: '[ImportPreviewRunner] Preview '.(string)$previewId.' no longer exists');
			return null;
		}
	}//end loadPreview()

	/**
	 * The phase named by the job argument; preview by default.
	 *
	 * @param mixed $argument The job argument.
	 *
	 * @return string
	 */
	private function phase(mixed $argument): string {
		return (string)($argument['phase'] ?? self::PHASE_PREVIEW);
	}//end phase()

	/**
	 * Commit the preview when the phase is commit; otherwise run the preview.
	 *
	 * @param ImportPreview $preview  The preview.
	 * @param mixed         $argument The job argument.
	 *
	 * @return void
	 */
	private function runPhase(ImportPreview $preview, mixed $argument): void {
		if ($this->phase(argument: $argument) === self::PHASE_COMMIT) {
			$this->service->commit(preview: $preview, commit: new ImportCommit(sourceHash: ($argument['source_hash'] ?? null)));
			return;
		}

		$this->service->runPreview(preview: $preview);
	}//end runPhase()

	/**
	 * Log a failed phase for the administrator watching cron.
	 *
	 * The service already moved the preview to failed and recorded the reason
	 * on the record, which is where the operator reads it.
	 *
	 * @param mixed     $argument  The job argument.
	 * @param Throwable $exception The failure.
	 *
	 * @return void
	 */
	private function logFailure(mixed $argument, Throwable $exception): void {
		$this->logger->error(
			message: '[ImportPreviewRunner] Preview '.(string)$argument['preview_id'].' failed: '.$exception->getMessage(),
			context: ['phase' => $this->phase(argument: $argument)]
		);
	}//end logFailure()
}//end class
