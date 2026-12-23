<?php

/**
 * Reads the breaker trip and back-off thresholds from app config.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Resilience
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/load-shedding/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Resilience;

use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the load-shedding thresholds; an unreadable or out-of-range value falls back to its default.
 *
 * @spec openspec/specs/load-shedding/spec.md
 */
class BreakerThresholdReader {

	/**
	 * The app whose config holds the thresholds.
	 *
	 * @var string
	 */
	private const APP_ID = 'openregister';

	/**
	 * The config key prefix of the load-shedding settings.
	 *
	 * @var string
	 */
	private const CONFIG_GROUP = 'load_shedding';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig      $appConfig The thresholds source.
	 * @param LoggerInterface $logger    The logger.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The thresholds, from appconfig with the design defaults as fallback.
	 *
	 * A value that cannot be read or is out of range falls back to its default
	 * and is logged, so a bad setting never takes the breaker out (hydra ADR-102).
	 *
	 * @return BreakerThresholds The thresholds.
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	public function thresholds(): BreakerThresholds {
		return new BreakerThresholds(trip: $this->trip(), backoff: $this->backoff(), counts: new BreakerWindow());
	}//end thresholds()

	/**
	 * The counts at which a breaker opens, from appconfig with the design defaults as fallback.
	 *
	 * @return BreakerTrip The trip counts.
	 */
	private function trip(): BreakerTrip {
		$defaults = new BreakerTrip();

		return new BreakerTrip(
			minCalls: $this->positiveInt(key: 'breaker_min_calls', default: $defaults->minCalls),
			minFailures: $this->positiveInt(key: 'breaker_min_failures', default: $defaults->minFailures),
			failurePercent: $this->boundedInt(key: 'breaker_failure_percent', limits: ['default' => $defaults->failurePercent, 'min' => 1, 'max' => 100]),
		);
	}//end trip()

	/**
	 * How long an open breaker waits, from appconfig with the design defaults as fallback.
	 *
	 * @return BreakerBackoff The cool-downs.
	 */
	private function backoff(): BreakerBackoff {
		$defaults = new BreakerBackoff();

		return new BreakerBackoff(
			coolDown: $this->positiveInt(key: 'breaker_cool_down', default: $defaults->coolDown),
			maxCoolDown: $this->positiveInt(key: 'breaker_max_cool_down', default: $defaults->maxCoolDown),
		);
	}//end backoff()

	/**
	 * A positive integer threshold, or its default.
	 *
	 * @param string $key     The appconfig key.
	 * @param int    $default The default.
	 *
	 * @return int The value.
	 */
	private function positiveInt(string $key, int $default): int {
		return $this->boundedInt(key: $key, limits: ['default' => $default, 'min' => 1, 'max' => PHP_INT_MAX]);
	}//end positiveInt()

	/**
	 * An integer threshold within bounds, or its default with a warning.
	 *
	 * @param string $key     The appconfig key.
	 * @param array{default: int, min: int, max: int} $limits The default, and the smallest and largest accepted value.
	 *
	 * @return int The value.
	 */
	private function boundedInt(string $key, array $limits): int {
		['default' => $default, 'min' => $min, 'max' => $max] = $limits;
		try {
			$value = $this->appConfig->getValueInt(self::APP_ID, self::CONFIG_GROUP . '_' . $key, $default);
		} catch (Throwable $e) {
			$this->logger->warning(sprintf('[BreakerRegistry] %s unreadable, using default %d: %s', $key, $default, $e->getMessage()));
			return $default;
		}

		if ($value < $min || $value > $max) {
			$this->logger->warning(sprintf('[BreakerRegistry] %s=%d out of range, using default %d', $key, $value, $default));
			return $default;
		}

		return $value;
	}//end boundedInt()
}//end class
