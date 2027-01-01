<?php

/**
 * OpenRegister deferred entry log
 *
 * The log lines of an entry that is too large for a background job, and the
 * job argument limit.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deferral
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deferral;

use Psr\Log\LoggerInterface;

/**
 * Logs what became of a deferred entry that did not fit a background job, and
 * reads the server's job argument limit.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */
final class DeferredEntryLog {

	/**
	 * Log that an entry too large for a job could not be stored aside.
	 *
	 * @param LoggerInterface      $logger The logger.
	 * @param array<string, mixed> $about  The job class and the entry's uuid.
	 * @param \Throwable           $error  What the store threw.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public static function asideFailed(LoggerInterface $logger, array $about, \Throwable $error): void {
		$logger->error(
			message: '[ListenerDeferralService] A deferred listener entry too large for a background job could not be stored aside',
			context: ['file' => __FILE__, 'line' => __LINE__, ...$about, 'error' => $error->getMessage()]
		);
	}//end asideFailed()

	/**
	 * Log that an entry too large for a job was stored aside.
	 *
	 * @param LoggerInterface      $logger The logger.
	 * @param array<string, mixed> $about  The job class, the stub's uuid and the entry's length.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public static function storedAside(LoggerInterface $logger, array $about): void {
		$logger->info(
			message: '[ListenerDeferralService] A deferred listener entry was too large for a background job; '
				. 'it was stored aside and the job carries a reference',
			context: ['file' => __FILE__, 'line' => __LINE__, ...$about]
		);
	}//end storedAside()

	/**
	 * Log an entry that does not fit a background job's arguments even without its old data.
	 *
	 * @param LoggerInterface                                 $logger The logger.
	 * @param array{entry: array<string, mixed>, length: int} $fitted The entry as trimmed, with its encoded length.
	 * @param JobArgumentBudget                               $budget The job class and the room left.
	 * @param int                                             $limit  The argument limit of a job.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public static function oversized(LoggerInterface $logger, array $fitted, JobArgumentBudget $budget, int $limit): void {
		$logger->error(
			message: '[ListenerDeferralService] A deferred listener entry is larger than a background job may carry; it was not enqueued',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'jobClass' => $budget->jobClass,
				'uuid' => (string)($fitted['entry']['uuid'] ?? ''),
				'length' => $fitted['length'],
				'limit' => $limit,
			]
		);
	}//end oversized()

	/**
	 * Warn that an entry was enqueued without its previous data, because with it the job would not fit.
	 *
	 * @param LoggerInterface      $logger The logger.
	 * @param array<string, mixed> $entry  The entry as it was deferred, with its previous data.
	 * @param JobArgumentBudget    $budget The job class and the room left in its arguments.
	 * @param int                  $limit  The argument limit of a job.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public static function oldDataDropped(LoggerInterface $logger, array $entry, JobArgumentBudget $budget, int $limit): void {
		$logger->warning(
			message: '[ListenerDeferralService] A deferred listener entry was too large for a background job; '
				. 'it was enqueued without its previous data; conditioned updated rules and '
				. 'calculatedChange rules are skipped for this object',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'jobClass' => $budget->jobClass,
				'uuid' => (string)($entry['uuid'] ?? ''),
				'length' => (strlen((string)json_encode($entry)) + 1),
				'limit' => $limit,
			]
		);
	}//end oldDataDropped()

	/**
	 * The job argument limit the running Nextcloud declares, else the fallback.
	 *
	 * @param string $constantName The name of the server's limit constant.
	 * @param int    $fallback     The limit that is safe everywhere.
	 *
	 * @return int The limit in characters.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public static function serverLimit(string $constantName, int $fallback): int {
		if (defined($constantName) === true) {
			$serverLimit = constant($constantName);
			if (is_int($serverLimit) === true && $serverLimit > 0) {
				return $serverLimit;
			}
		}

		return $fallback;
	}//end serverLimit()
}//end class
