<?php

declare(strict_types=1);

/**
 * BreakerThresholdReader Unit Tests.
 *
 * The load-shedding thresholds come from appconfig; an unreadable or out-of-range value falls
 * back to its default with a warning, so a bad setting never takes the breaker out.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Resilience
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/load-shedding/spec.md
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Resilience;

use OCA\OpenRegister\Service\Resilience\BreakerThresholdReader;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for BreakerThresholdReader.
 */
class BreakerThresholdReaderTest extends TestCase {

	/**
	 * The app config the thresholds are read from.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $appConfig;

	/**
	 * The logger that hears about bad values.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Mock the app config and the logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * Answer each config key from the given values; a missing key returns the default passed in.
	 *
	 * @param array<string, int|\Throwable> $values Values by key without the load_shedding_ prefix.
	 *
	 * @return void
	 */
	private function config(array $values): void {
		$this->appConfig->method('getValueInt')->willReturnCallback(
			function (string $app, string $key, int $default) use ($values): int {
				$this->assertSame('openregister', $app);
				$this->assertStringStartsWith('load_shedding_', $key);
				$value = ($values[substr($key, strlen('load_shedding_'))] ?? $default);
				if ($value instanceof \Throwable) {
					throw $value;
				}

				return $value;
			}
		);
	}//end config()

	/**
	 * Without settings the design defaults apply, and nothing is logged.
	 *
	 * @return void
	 */
	public function testWithoutSettingsTheDefaultsApply(): void {
		$this->config([]);
		$this->logger->expects($this->never())->method('warning');

		$thresholds = (new BreakerThresholdReader($this->appConfig, $this->logger))->thresholds();

		$this->assertSame(
			[10, 5, 50, 30, 300],
			[$thresholds->minCalls, $thresholds->minFailures, $thresholds->failurePercent, $thresholds->coolDown, $thresholds->maxCoolDown]
		);
	}//end testWithoutSettingsTheDefaultsApply()

	/**
	 * Valid settings are used, including the bounds of the failure percentage.
	 *
	 * @return void
	 */
	public function testValidSettingsAreUsed(): void {
		$this->config(
			[
				'breaker_min_calls'       => 20,
				'breaker_min_failures'    => 1,
				'breaker_failure_percent' => 100,
				'breaker_cool_down'       => 5,
				'breaker_max_cool_down'   => 60,
			]
		);
		$this->logger->expects($this->never())->method('warning');

		$thresholds = (new BreakerThresholdReader($this->appConfig, $this->logger))->thresholds();

		$this->assertSame(
			[20, 1, 100, 5, 60],
			[$thresholds->minCalls, $thresholds->minFailures, $thresholds->failurePercent, $thresholds->coolDown, $thresholds->maxCoolDown]
		);
	}//end testValidSettingsAreUsed()

	/**
	 * A zero or negative count and a percentage outside 1 to 100 fall back to their defaults, each with a warning.
	 *
	 * @return void
	 */
	public function testOutOfRangeFallsBack(): void {
		$this->config(
			[
				'breaker_min_calls'       => 0,
				'breaker_min_failures'    => -3,
				'breaker_failure_percent' => 101,
				'breaker_cool_down'       => 0,
			]
		);
		$this->logger->expects($this->exactly(4))
			->method('warning')
			->with($this->stringContains('out of range, using default'));

		$thresholds = (new BreakerThresholdReader($this->appConfig, $this->logger))->thresholds();

		$this->assertSame(
			[10, 5, 50, 30, 300],
			[$thresholds->minCalls, $thresholds->minFailures, $thresholds->failurePercent, $thresholds->coolDown, $thresholds->maxCoolDown]
		);
	}//end testOutOfRangeFallsBack()

	/**
	 * A failure percentage of zero is out of range too.
	 *
	 * @return void
	 */
	public function testZeroPercentFallsBack(): void {
		$this->config(['breaker_failure_percent' => 0]);

		$thresholds = (new BreakerThresholdReader($this->appConfig, $this->logger))->thresholds();

		$this->assertSame(50, $thresholds->failurePercent);
	}//end testZeroPercentFallsBack()

	/**
	 * An unreadable value falls back to its default with a warning naming the key, and the rest is still read.
	 *
	 * @return void
	 */
	public function testUnreadableValueFallsBack(): void {
		$this->config(['breaker_max_cool_down' => new RuntimeException('type mismatch'), 'breaker_cool_down' => 7]);
		$this->logger->expects($this->once())
			->method('warning')
			->with($this->stringContains('breaker_max_cool_down unreadable, using default 300: type mismatch'));

		$thresholds = (new BreakerThresholdReader($this->appConfig, $this->logger))->thresholds();

		$this->assertSame(300, $thresholds->maxCoolDown);
		$this->assertSame(7, $thresholds->coolDown);
	}//end testUnreadableValueFallsBack()
}//end class
