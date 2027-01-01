<?php

/**
 * OpenRegister Example Set Run Job
 *
 * Performs a check, install or removal of an example set that an admin or a
 * setup wizard queued over HTTP. It runs with no signed-in user and inside
 * ExampleSetBackgroundRun, so the installer may act as cast accounts and its
 * store reads as the system, never as the admin who asked or as Anonymous.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface;
use OCA\OpenRegister\BackgroundJob\Support\ExampleSetRunServices;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetBackgroundRun;
use OCP\BackgroundJob\IJobList;
use OCP\BackgroundJob\QueuedJob;
use Psr\Log\LoggerInterface;

/**
 * One queued example-set run.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 * @spec openspec/changes/example-set-abandoned-run/specs/example-sets/spec.md#requirement-a-run-starts-in-a-fresh-cron-process
 */
class ExampleSetRunJob extends QueuedJob {
	/**
	 * Share of memory_limit a cron process may already use before the run waits for a fresh one.
	 *
	 * @var float
	 */
	public const DEFER_ABOVE_SHARE = 0.25;

	/**
	 * Seconds a deferred run waits before a cron process may pick it up again.
	 *
	 * @var integer
	 */
	public const DEFER_SECONDS = 300;

	/**
	 * Deferrals after which the run goes ahead anyway; kept below the trigger's ABANDONED_AFTER.
	 *
	 * @var integer
	 */
	public const MAX_DEFERRALS = 4;

	/**
	 * Records a malformed argument.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Service, taken from the constructor bundle.
	 *
	 * @var ExampleSetAdminServiceInterface
	 */
	private readonly ExampleSetAdminServiceInterface $service;

	/**
	 * Jobs, taken from the constructor bundle.
	 *
	 * @var IJobList
	 */
	private readonly IJobList $jobs;

	/**
	 * Constructor.
	 *
	 * @param JobRuntime            $runtime  The job runtime: scheduler clock and run log.
	 * @param ExampleSetRunServices $services The service that performs an example set run and the job list a deferred run is queued on again.
	 *
	 * @return void
	 */
	public function __construct(
		JobRuntime $runtime,
		ExampleSetRunServices $services,
	) {
		$this->service = $services->service;
		$this->jobs = $services->jobs;
		$this->logger = $runtime->logger;
		parent::__construct(time: $runtime->time);
	}//end __construct()

	/**
	 * Perform the queued run of the set the argument names.
	 *
	 * @param mixed $argument `{set}`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
	 */
	#[\Override]
	protected function run(mixed $argument): void {
		if (is_array($argument) === false || is_string($argument['set'] ?? null) === false) {
			$this->logger->warning('[ExampleSetRunJob] A run without a set was skipped');
			return;
		}

		$deferrals = (int) ($argument['deferrals'] ?? 0);
		$limit     = self::limitBytes(limit: $this->memoryLimit());
		if (self::shouldDefer(memory: ['used' => $this->memoryInUse(), 'limit' => $limit], deferrals: $deferrals) === true) {
			$this->defer(set: $argument['set'], deferral: ($deferrals + 1));
			return;
		}

		(new ExampleSetBackgroundRun())->inBackgroundJob(run: fn () => $this->service->runQueued(set: $argument['set']));
	}//end run()

	/**
	 * Queue the run again for a later, fresher cron process.
	 *
	 * Cron runs every due job in one process and earlier jobs leak; the run
	 * needs a fresh process.
	 *
	 * @param string  $set      The set to run.
	 * @param integer $deferral The how-manieth wait this is.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/example-set-abandoned-run/specs/example-sets/spec.md#requirement-a-run-starts-in-a-fresh-cron-process
	 */
	private function defer(string $set, int $deferral): void {
		$this->logger->info(
			'[ExampleSetRunJob] Deferred the run of '.$set.' to a fresh cron process',
			['used' => $this->memoryInUse(), 'limit' => self::limitBytes(limit: (string) ini_get('memory_limit')), 'deferrals' => $deferral]
		);
		$this->jobs->scheduleAfter(
			self::class,
			($this->time->getTime() + self::DEFER_SECONDS),
			['set' => $set, 'deferrals' => $deferral]
		);
	}//end defer()

	/**
	 * Memory this process holds now, in bytes.
	 *
	 * @return integer
	 *
	 * @spec openspec/changes/example-set-abandoned-run/specs/example-sets/spec.md#requirement-a-run-starts-in-a-fresh-cron-process
	 */
	protected function memoryInUse(): int {
		return memory_get_usage(true);
	}//end memoryInUse()

	/**
	 * This process's php.ini memory_limit, as written ('512M', '-1').
	 *
	 * @return string
	 *
	 * @spec openspec/changes/example-set-abandoned-run/specs/example-sets/spec.md#requirement-a-run-starts-in-a-fresh-cron-process
	 */
	protected function memoryLimit(): string {
		return (string) ini_get('memory_limit');
	}//end memoryLimit()

	/**
	 * Whether the run should wait for a fresher cron process.
	 *
	 * @param array{used: int, limit: int} $memory    Bytes the process holds, and memory_limit in bytes (-1 for none).
	 * @param integer                      $deferrals How often the run already waited.
	 *
	 * @return boolean
	 *
	 * @spec openspec/changes/example-set-abandoned-run/specs/example-sets/spec.md#requirement-a-run-starts-in-a-fresh-cron-process
	 */
	public static function shouldDefer(array $memory, int $deferrals): bool {
		if ($memory['limit'] <= 0 || $deferrals >= self::MAX_DEFERRALS) {
			return false;
		}

		return $memory['used'] > (int) ((float) $memory['limit'] * self::DEFER_ABOVE_SHARE);
	}//end shouldDefer()

	/**
	 * A php.ini memory_limit ('512M', '1G', '-1') in bytes, -1 for none.
	 *
	 * @param string $limit The ini value.
	 *
	 * @return integer
	 *
	 * @spec openspec/changes/example-set-abandoned-run/specs/example-sets/spec.md#requirement-a-run-starts-in-a-fresh-cron-process
	 */
	public static function limitBytes(string $limit): int {
		$value = trim($limit);
		if ($value === '' || $value === '-1') {
			return -1;
		}

		return (int) $value * self::unitFactor(unit: strtolower(substr($value, -1)));
	}//end limitBytes()

	/**
	 * The bytes one unit of a php.ini size suffix stands for.
	 *
	 * @param string $unit The last character of the value, lower case.
	 *
	 * @return integer
	 */
	private static function unitFactor(string $unit): int {
		return match ($unit) {
			'g' => 1024 ** 3,
			'm' => 1024 ** 2,
			'k' => 1024,
			default => 1,
		};
	}//end unitFactor()
}//end class
