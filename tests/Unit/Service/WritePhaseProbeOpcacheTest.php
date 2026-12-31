<?php

/**
 * WritePhaseProbe: the opcache segment when opcache is absent or reports, and the armed shutdown flush.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\WritePhaseProbe;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

/**
 * The opcache segment and the shutdown callback arm() registers.
 */
#[CoversClass(\OCA\OpenRegister\Service\WritePhaseProbe::class)]
final class WritePhaseProbeOpcacheTest extends TestCase {

	/** @var array<string, mixed> The static state before the test */
	private array $saved = [];

	/**
	 * Save the static state the test changes.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		foreach (['armed', 'enabled', 'phases', 'counts', 'stamps', 'last'] as $name) {
			$this->saved[$name] = (new ReflectionProperty(WritePhaseProbe::class, $name))->getValue();
		}
	}//end setUp()

	/**
	 * Restore the static state and drop the shadows.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		foreach ($this->saved as $name => $value) {
			(new ReflectionProperty(WritePhaseProbe::class, $name))->setValue(null, $value);
		}
	}//end tearDown()

	/**
	 * The opcache segment.
	 *
	 * @return string
	 */
	private static function opcacheSegment(): string {
		return (new ReflectionMethod(WritePhaseProbe::class, 'opcacheSegment'))->invoke(null);
	}//end opcacheSegment()

	/**
	 * Without the opcache extension the segment is empty and opcache is never asked.
	 *
	 * @return void
	 */
	public function testWithoutOpcacheTheSegmentIsEmpty(): void {
		FunctionShadow::override(
			'function_exists',
			static fn (array $args, callable $real): bool => $args[0] === 'opcache_get_status' ? false : $real(...$args)
		);
		FunctionShadow::override('opcache_get_status', fn (array $args, callable $real): mixed => $this->fail('opcache asked'));

		$this->assertSame('', self::opcacheSegment());
	}//end testWithoutOpcacheTheSegmentIsEmpty()

	/**
	 * A status opcache reports renders as the formatted segment.
	 *
	 * @return void
	 */
	public function testAReportedStatusRendersTheSegment(): void {
		FunctionShadow::override('function_exists', static fn (array $args, callable $real): bool => true);
		FunctionShadow::override(
			'opcache_get_status',
			static fn (array $args, callable $real): array => [
				'opcache_statistics' => ['num_cached_scripts' => 4, 'max_cached_keys' => 8, 'hits' => 2, 'misses' => 1],
				'memory_usage' => ['current_wasted_percentage' => 0.5],
			]
		);

		$this->assertSame(
			'  [opcache cached=4/8 hits=2 misses=1 oom_restarts=? hash_restarts=? wasted=0.5%]',
			self::opcacheSegment()
		);
	}//end testAReportedStatusRendersTheSegment()

	/**
	 * The callback arm() registers flushes the probe at shutdown: the recorded phases are written and cleared.
	 *
	 * @return void
	 */
	public function testTheArmedShutdownCallbackFlushes(): void {
		$registered = [];
		FunctionShadow::override(
			'register_shutdown_function',
			static function (array $args, callable $real) use (&$registered): void {
				$registered[] = $args[0];
			}
		);
		FunctionShadow::override('file_put_contents', static fn (array $args, callable $real): int => 0);
		(new ReflectionProperty(WritePhaseProbe::class, 'armed'))->setValue(null, false);
		(new ReflectionProperty(WritePhaseProbe::class, 'enabled'))->setValue(null, true);
		(new ReflectionProperty(WritePhaseProbe::class, 'phases'))->setValue(null, ['validate' => 1.5]);

		(new ReflectionMethod(WritePhaseProbe::class, 'arm'))->invoke(null);
		$this->assertCount(1, $registered);
		$this->assertSame(['validate' => 1.5], (new ReflectionProperty(WritePhaseProbe::class, 'phases'))->getValue());

		($registered[0])();

		$this->assertSame([], (new ReflectionProperty(WritePhaseProbe::class, 'phases'))->getValue());
	}//end testTheArmedShutdownCallbackFlushes()
}//end class
