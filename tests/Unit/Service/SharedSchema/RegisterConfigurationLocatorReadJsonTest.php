<?php

/**
 * RegisterConfigurationLocator reads no document from a path that does not exist.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SharedSchema;

use OCA\OpenRegister\Service\SharedSchema\RegisterConfigurationLocator;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\SharedSchema\RegisterConfigurationLocator::class)]
final class RegisterConfigurationLocatorReadJsonTest extends TestCase {

	/**
	 * Read a path through the private reader.
	 *
	 * @param string $path The path
	 *
	 * @return array|null
	 */
	private function read(string $path): ?array {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$locator = new RegisterConfigurationLocator($this->createMock(IAppManager::class), $logger);
		return (new \ReflectionMethod(RegisterConfigurationLocator::class, 'readJson'))->invoke($locator, $path);
	}//end read()

	/**
	 * A path that does not exist is no document.
	 *
	 * @return void
	 */
	public function testAMissingPathIsNoDocument(): void {
		$this->assertNull($this->read(sys_get_temp_dir() . '/or-locator-' . bin2hex(random_bytes(6)) . '.json'));
	}//end testAMissingPathIsNoDocument()
}//end class
