<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware;

use OCA\OpenRegister\Exception\BreakingSchemaChangeException;
use OCA\OpenRegister\Middleware\RequestMetricsMiddleware;
use OCA\OpenRegister\Settings\OpenRegisterAdmin;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;

/**
 * Public methods no test called in small surfaces: RequestMetricsMiddleware::traceOf (the logged
 * stack trace), BreakingSchemaChangeException::getChanges and OpenRegisterAdmin::getAuthorizedAppConfig.
 *
 * @spec openspec/changes/production-observability/specs/production-observability/spec.md#requirement-structured-logging
 */
final class TraceAndSmallSurfacesDirectTest extends TestCase {

	private static function withTrace(array $trace): RuntimeException {
		$exception = new RuntimeException('boom');
		$property = (new ReflectionClass(\Exception::class))->getProperty('trace');
		$property->setValue($exception, $trace);
		return $exception;
	}//end withTrace()

	public function testATraceIsOneLinePerFrameWithoutArguments(): void {
		$exception = self::withTrace([
			['file' => '/app/lib/A.php', 'line' => 12, 'class' => 'OCA\\A', 'type' => '->', 'function' => 'save', 'args' => ['secret']],
			['file' => '/app/lib/B.php', 'class' => 'OCA\\B', 'type' => '::', 'function' => 'make'],
			['function' => 'array_map'],
		]);

		$this->assertSame(
			"#0 /app/lib/A.php(12): OCA\\A->save()\n#1 /app/lib/B.php(0): OCA\\B::make()\n#2 [internal]: array_map()",
			RequestMetricsMiddleware::traceOf($exception)
		);
	}//end testATraceIsOneLinePerFrameWithoutArguments()

	public function testAnEmptyTraceIsAnEmptyString(): void {
		$this->assertSame('', RequestMetricsMiddleware::traceOf(self::withTrace([])));
	}//end testAnEmptyTraceIsAnEmptyString()

	public function testARealTraceNamesThisTest(): void {
		$trace = RequestMetricsMiddleware::traceOf(new RuntimeException('here'));
		$this->assertStringStartsWith('#0 ', $trace);
		$this->assertStringContainsString(self::class.'->testARealTraceNamesThisTest()', $trace);
		$this->assertStringNotContainsString('here', $trace);
	}//end testARealTraceNamesThisTest()

	public function testABreakingChangeCarriesItsChanges(): void {
		$changes = [['property' => 'status', 'change' => 'removed']];
		$exception = new BreakingSchemaChangeException($changes, 4);
		$this->assertSame($changes, $exception->getChanges());
		$this->assertSame($changes, $exception->toResponse()['changes']);
		$this->assertSame(4, $exception->toResponse()['invalidCount']);
		$this->assertArrayNotHasKey('invalidCount', (new BreakingSchemaChangeException([]))->toResponse());
	}//end testABreakingChangeCarriesItsChanges()

	public function testTheAdminSettingsAuthoriseNoAppConfigKeys(): void {
		$admin = (new ReflectionClass(OpenRegisterAdmin::class))->newInstanceWithoutConstructor();
		$this->assertSame([], $admin->getAuthorizedAppConfig());
	}//end testTheAdminSettingsAuthoriseNoAppConfigKeys()
}//end class
