<?php

/**
 * Hourly purge of expired form upload tokens and idempotency answers.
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
 * @spec openspec/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Service\Form\FormIdempotencyStoreInterface;
use OCA\OpenRegister\BackgroundJob\Support\FormUploadStores;
use OCA\OpenRegister\Service\Form\FormUploadStoreInterface;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Deletes what a submit never claimed, and says how many, a zero included.
 *
 * A zero in the log is a counted zero: it tells a purge that found nothing
 * apart from a purge that never ran. A failure is logged and rethrown, so
 * the job list does not record a run that did not happen.
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
 */
class FormUploadPurgeJob extends TimedJob {

	/**
	 * Uploads, taken from the constructor bundle.
	 *
	 * @var FormUploadStoreInterface
	 */
	private readonly FormUploadStoreInterface $uploads;

	/**
	 * Keys, taken from the constructor bundle.
	 *
	 * @var FormIdempotencyStoreInterface
	 */
	private readonly FormIdempotencyStoreInterface $keys;

	/**
	 * Logger, taken from the constructor bundle.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param JobRuntime       $runtime  The job runtime: scheduler clock and run log.
	 * @param FormUploadStores $services The upload tokens and remembered submit answers a form upload purge clears.
	 */
	public function __construct(
		JobRuntime $runtime,
		FormUploadStores $services,
	) {
		$this->uploads = $services->uploads;
		$this->keys = $services->keys;
		$this->logger = $runtime->logger;
		parent::__construct(time: $runtime->time);
		$this->setInterval(seconds: 3600);
	}//end __construct()

	/**
	 * Purge both stores and log the counts.
	 *
	 * @param mixed $argument Unused.
	 *
	 * @return void
	 *
	 * @throws Throwable When a purge fails, after logging it.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) TimedJob's signature.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
	 */
	#[\Override]
	protected function run(mixed $argument): void {
		[$tokens, $keys] = $this->purgeExpired();

		$this->logger->info(
			message: '[FormUploadPurgeJob] purged expired form uploads and submit keys',
			context: ['uploadTokens' => $tokens, 'idempotencyKeys' => $keys]
		);
	}//end run()

	/**
	 * Purge the expired upload tokens and submit keys, logging and re-raising a failure.
	 *
	 * @return array{0: mixed, 1: mixed} The upload tokens and idempotency keys purged.
	 *
	 * @throws Throwable When either purge fails.
	 */
	private function purgeExpired(): array {
		try {
			$tokens = $this->uploads->purge();
			$keys   = $this->keys->purge();
		} catch (Throwable $exception) {
			$this->logger->error(
				message: '[FormUploadPurgeJob] Purge failed',
				context: ['exception' => $exception->getMessage()]
			);
			throw $exception;
		}

		return [$tokens, $keys];
	}//end purgeExpired()
}//end class
