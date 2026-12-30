<?php

declare(strict_types=1);

/**
 * The seed import picks the first recorded register that still exists.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 * @link     https://www.OpenRegister.nl
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Service\Configuration\ImportHandler;
use OCA\OpenRegister\Service\Configuration\SeedImport;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;

/**
 * Seed target register resolution when a recorded register id is stale.
 */
class ImportHandlerSeedTargetRegisterTest extends TestCase {

	/**
	 * Resolve the seed target register for a configuration that records these ids.
	 *
	 * @param array<int,int|string> $recorded The register ids the configuration records.
	 * @param array<int,Register>   $known    The registers that still exist, by id.
	 * @param LoggerInterface       $logger   The logger that should see the warnings.
	 * @param SeedImport            $seed     The seed pass.
	 *
	 * @return boolean What resolveSeedTargetRegister returned.
	 */
	private function resolve(array $recorded, array $known, LoggerInterface $logger, SeedImport $seed): bool {
		$mapper = $this->createMock(originalClassName: RegisterMapper::class);
		$mapper->method('find')->willReturnCallback(
			function ($id) use ($known) {
				return ($known[$id] ?? throw new DoesNotExistException('Register ' . $id . ' is gone'));
			}
		);

		$configuration = new Configuration();
		$configuration->setRegisters($recorded);

		$reflection = new ReflectionClass(ImportHandler::class);
		$handler    = $reflection->newInstanceWithoutConstructor();
		foreach (['registerMapper' => $mapper, 'logger' => $logger] as $name => $value) {
			$reflection->getProperty($name)->setValue($handler, $value);
		}

		return $reflection->getMethod('resolveSeedTargetRegister')->invoke($handler, $seed, $configuration);
	}

	/**
	 * A stale first id is skipped with a warning and the valid register is used.
	 *
	 * @return void
	 */
	public function testStaleFirstRegisterIdFallsThroughToTheValidOne(): void {
		$register = new Register();
		$register->setId(7);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains(string: 'no longer exists'),
			$this->callback(callback: fn(array $context) => $context['register_id'] === 3)
		);

		$result = [];
		$seed   = new SeedImport(configData: [], result: $result);
		$this->assertTrue(condition: $this->resolve(recorded: [3, 7], known: [7 => $register], logger: $logger, seed: $seed));
		$this->assertSame(expected: $register, actual: $seed->targetRegister);
		$this->assertSame(expected: 7, actual: $seed->targetRegisterId);
	}

	/**
	 * When every recorded register is gone, nothing is written and nothing throws.
	 *
	 * @return void
	 */
	public function testNoSurvivingRegisterWritesNoSeedObject(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$messages = [];
		$logger->method('warning')->willReturnCallback(
			function (string $message) use (&$messages): void {
				$messages[] = $message;
			}
		);

		$result = [];
		$seed   = new SeedImport(configData: [], result: $result);
		$this->assertFalse(condition: $this->resolve(recorded: [3, 4], known: [], logger: $logger, seed: $seed));
		$this->assertNull(actual: $seed->targetRegister);
		$this->assertCount(expectedCount: 3, haystack: $messages, message: 'one warning per stale id and one that no register was found');
		$this->assertStringContainsString(needle: 'no seed object is written', haystack: $messages[2]);
	}
}
