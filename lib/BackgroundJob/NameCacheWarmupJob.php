<?php

/**
 * OpenRegister Name Cache Nightly Warmup Background Job
 *
 * Recurring background job that runs every night to warm up the UUID-to-name cache.
 * This ensures optimal facet label resolution performance by pre-populating the
 * distributed name cache with all object names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Kernel\Contracts\ObjectNameCacheInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Recurring nightly background job for name cache warmup
 *
 * This job runs automatically every night to ensure the UUID-to-name cache
 * is warm and ready for facet label resolution. Pre-populating the cache
 * eliminates cold-start delays for first requests of the day.
 *
 * Features:
 * - Runs daily (24 hour interval)
 * - Warms up distributed name cache for all objects
 * - Loads names from organisations, objects table, and magic tables
 * - Detailed logging and monitoring
 * - Automatic error handling
 */
class NameCacheWarmupJob extends TimedJob {
	/**
	 * Default interval: 24 hours (daily)
	 */
	private const DEFAULT_INTERVAL = 24 * 60 * 60;

	/**
	 * Constructor
	 *
	 * Initializes the timed job with the time factory and sets the interval.
	 *
	 * @param ITimeFactory $time Time factory for parent class
	 * @param ContainerInterface $container App container the job resolves its collaborators from at run time
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly ContainerInterface $container,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: self::DEFAULT_INTERVAL);
		// Warmup is not time-critical: let NC defer it to a low-load window (OPS-13).
		$this->setTimeSensitivity(sensitivity: IJob::TIME_INSENSITIVE);
	}//end __construct()

	/**
	 * Execute the nightly name cache warmup job
	 *
	 * @param mixed $argument Job arguments (unused for recurring jobs)
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md
	 */
	#[\Override]
	protected function run($argument): void {
		$startTime = microtime(true);

		// @var LoggerInterface $logger.
		$logger = $this->container->get(LoggerInterface::class);

		$logger->info(message: '[NameCacheWarmupJob] 🌙 Name Cache Nightly Warmup Job Started', context: $this->startedContext());

		$this->warmUp(logger: $logger, startTime: $startTime);
	}//end run()

	/**
	 * Warm the name cache, logging the outcome either way.
	 *
	 * @param LoggerInterface $logger    The run's logger.
	 * @param float           $startTime When the run started (microtime).
	 *
	 * @return void
	 */
	private function warmUp(LoggerInterface $logger, float $startTime): void {
		try {
			// @var ObjectNameCacheInterface $cacheHandler.
			$cacheHandler = $this->container->get(ObjectNameCacheInterface::class);

			// Perform cache warmup.
			$namesLoaded = $cacheHandler->warmupNameCache();

			$logger->info(
				message: '[NameCacheWarmupJob] ✅ Name Cache Nightly Warmup Job Completed',
				context: $this->completedContext(namesLoaded: $namesLoaded, startTime: $startTime)
			);
		} catch (\Exception $e) {
			$logger->error(
				message: '[NameCacheWarmupJob] ❌ Name Cache Nightly Warmup Job Failed',
				context: $this->failedContext(error: $e, startTime: $startTime)
			);
		}//end try
	}//end warmUp()

	/**
	 * The context the start of a warmup is logged with.
	 *
	 * @return array<string, mixed>
	 */
	private function startedContext(): array {
		return [
			'file' => __FILE__,
			'line' => __LINE__,
			'job_id' => $this->getId(),
			'scheduled_time' => date('Y-m-d H:i:s'),
			'timezone' => date_default_timezone_get(),
		];
	}//end startedContext()

	/**
	 * The context a completed warmup is logged with.
	 *
	 * @param int   $namesLoaded How many names the warmup loaded.
	 * @param float $startTime   When the run started (microtime).
	 *
	 * @return array<string, mixed>
	 */
	private function completedContext(int $namesLoaded, float $startTime): array {
		$executionTime = self::elapsedMilliseconds(startTime: $startTime);

		return [
			'file' => __FILE__,
			'line' => __LINE__,
			'job_id' => $this->getId(),
			'names_loaded' => $namesLoaded,
			'execution_time' => (string) $executionTime . 'ms',
		];
	}//end completedContext()

	/**
	 * The context a failed warmup is logged with.
	 *
	 * @param \Exception $error     The failure.
	 * @param float      $startTime When the run started (microtime).
	 *
	 * @return array<string, mixed>
	 */
	private function failedContext(\Exception $error, float $startTime): array {
		$executionTime = self::elapsedMilliseconds(startTime: $startTime);

		return [
			'file' => __FILE__,
			'line' => __LINE__,
			'job_id' => $this->getId(),
			'error' => $error->getMessage(),
			'execution_time' => (string) $executionTime . 'ms',
		];
	}//end failedContext()

	/**
	 * Milliseconds since the run started, to two decimals.
	 *
	 * @param float $startTime When the run started (microtime).
	 *
	 * @return float
	 */
	private static function elapsedMilliseconds(float $startTime): float {
		return round((microtime(true) - $startTime) * 1000.0, 2);
	}//end elapsedMilliseconds()
}//end class
