<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\AppHost;

use OC\AppFramework\DependencyInjection\DIContainer;
use OC\ServerContainer;
use OCA\OpenRegister\AppHost\AppContainerLocator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\AbstractLogger;

/**
 * A leaf app's own container is found in the server's registry; an app that was
 * never bootstrapped answers null (logged at debug), or the caller's fallback.
 *
 * @spec openspec/specs/apphost-observability/spec.md#requirement-a-leaf-apps-provider-must-be-resolved-from-that-apps-own-container
 */
#[CoversClass(AppContainerLocator::class)]
final class AppContainerLocatorTest extends TestCase {

	/**
	 * The debug lines logged.
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $debug = [];

	protected function setUp(): void {
		if (class_exists(\OC::class) === false || (\OC::$server instanceof ServerContainer) === false) {
			$this->markTestSkipped('Needs the Nextcloud server container (a Nextcloud tree two levels up).');
		}
	}//end setUp()

	private function locator(): AppContainerLocator {
		$debug  = &$this->debug;
		$logger = new class ($debug) extends AbstractLogger {
			/**
			 * @param list<array{0: string, 1: array<string, mixed>}> $debug The debug lines, by reference.
			 */
			public function __construct(private array &$debug) {
			}

			public function log($level, \Stringable|string $message, array $context = []): void {
				if ($level === 'debug') {
					$this->debug[] = [(string) $message, $context];
				}
			}
		};

		return new AppContainerLocator($logger);
	}//end locator()

	public function testARegisteredAppAnswersItsOwnContainer(): void {
		$container = $this->createMock(DIContainer::class);
		\OC::$server->registerAppContainer('orlocatorprobe', $container);

		$this->assertSame($container, $this->locator()->find('orlocatorprobe'));
		$this->assertSame($container, $this->locator()->findOr('orlocatorprobe', $this->createMock(ContainerInterface::class)));
		$this->assertSame([], $this->debug);
	}//end testARegisteredAppAnswersItsOwnContainer()

	public function testAnAppThatWasNeverBootstrappedIsNullAndLoggedAtDebug(): void {
		$this->assertNull($this->locator()->find('orlocatornever'));

		$this->assertCount(1, $this->debug);
		$this->assertStringStartsWith('[AppHost] no registered app container for "orlocatornever": ', $this->debug[0][0]);
		$this->assertSame('orlocatornever', $this->debug[0][1]['app']);
	}//end testAnAppThatWasNeverBootstrappedIsNullAndLoggedAtDebug()

	public function testFindOrFallsBackToTheGivenContainer(): void {
		$fallback = $this->createMock(ContainerInterface::class);

		$this->assertSame($fallback, $this->locator()->findOr('orlocatornever', $fallback));
	}//end testFindOrFallsBackToTheGivenContainer()
}//end class
