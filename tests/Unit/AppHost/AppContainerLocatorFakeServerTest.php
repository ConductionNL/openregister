<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\AppHost;

use OCA\OpenRegister\AppHost\AppContainerLocator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\AbstractLogger;
use ReflectionProperty;

/**
 * The locator against the stub server of the pure-unit bootstrap: a registry
 * answer that is not a container is treated as no container (null, nothing
 * logged), and a container answer is handed back. AppContainerLocatorTest
 * covers the same class against a real Nextcloud server and is skipped here.
 *
 * @spec openspec/specs/apphost-observability/spec.md#requirement-a-leaf-apps-provider-must-be-resolved-from-that-apps-own-container
 */
#[CoversClass(AppContainerLocator::class)]
final class AppContainerLocatorFakeServerTest extends TestCase {

	/**
	 * The server installed before the test, put back in tearDown.
	 *
	 * @var object|null
	 */
	private ?object $originalServer = null;

	/**
	 * The debug lines logged.
	 *
	 * @var list<string>
	 */
	private array $debug = [];

	protected function setUp(): void {
		if (class_exists(\OC_FakeServer::class) === false
			|| (new ReflectionProperty(\OC::class, 'server'))->getType()?->getName() !== \OC_FakeServer::class
		) {
			$this->markTestSkipped('Needs the pure-unit bootstrap (\OC::$server typed OC_FakeServer).');
		}

		$this->originalServer = \OC::$server;
	}//end setUp()

	protected function tearDown(): void {
		if ($this->originalServer !== null) {
			\OC::$server = $this->originalServer;
		}

		parent::tearDown();
	}//end tearDown()

	private function locator(): AppContainerLocator {
		$debug  = &$this->debug;
		$logger = new class ($debug) extends AbstractLogger {
			/**
			 * @param list<string> $debug The collected debug lines.
			 */
			public function __construct(private array &$debug) {
			}

			public function log($level, \Stringable|string $message, array $context = []): void {
				$this->debug[] = (string) $message;
			}
		};

		return new AppContainerLocator($logger);
	}//end locator()

	public function testAnAnswerThatIsNotAContainerIsNoContainer(): void {
		\OC::$server = new class extends \OC_FakeServer {
			public function getRegisteredAppContainer(string $appName): mixed {
				return new \stdClass();
			}
		};
		$fallback = $this->createMock(ContainerInterface::class);

		$this->assertNull($this->locator()->find('orlocatorodd'));
		$this->assertSame($fallback, $this->locator()->findOr('orlocatorodd', $fallback));
		$this->assertSame([], $this->debug);
	}//end testAnAnswerThatIsNotAContainerIsNoContainer()

	public function testAContainerAnswerIsHandedBack(): void {
		$container   = $this->createMock(ContainerInterface::class);
		\OC::$server = new class ($container) extends \OC_FakeServer {
			public function __construct(private ContainerInterface $container) {
			}

			public function getRegisteredAppContainer(string $appName): mixed {
				return $this->container;
			}
		};

		$this->assertSame($container, $this->locator()->find('orlocatorprobe'));
		$this->assertSame([], $this->debug);
	}//end testAContainerAnswerIsHandedBack()

	public function testARegistryThatThrowsIsNullAndLoggedOnce(): void {
		\OC::$server = new class extends \OC_FakeServer {
			public function getRegisteredAppContainer(string $appName): mixed {
				throw new \RuntimeException('no container for ' . $appName);
			}
		};

		$this->assertNull($this->locator()->find('orlocatornever'));
		$this->assertSame(['[AppHost] no registered app container for "orlocatornever": no container for orlocatornever'], $this->debug);
	}//end testARegistryThatThrowsIsNullAndLoggedOnce()
}//end class
