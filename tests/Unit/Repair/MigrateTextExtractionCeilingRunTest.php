<?php

/**
 * MigrateTextExtractionCeilingRunTest
 *
 * MigrateTextExtractionCeiling::run called directly: pcov over every test
 * naming lib/Repair showed no test ran the step itself.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/text-extraction/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Repair\MigrateTextExtractionCeiling;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;

/**
 * The legacy megabyte ceiling becomes textExtraction.maxBytes, once, and nothing else changes.
 */
class MigrateTextExtractionCeilingRunTest extends TestCase {

	/**
	 * What was written back, if anything.
	 *
	 * @var array<int, string>
	 */
	private array $written = [];

	/**
	 * Output lines.
	 *
	 * @var array<int, string>
	 */
	private array $output = [];

	/**
	 * Log lines.
	 *
	 * @var array<int, string>
	 */
	private array $logLines = [];

	/**
	 * Run the step over a stored fileManagement value.
	 *
	 * @param string|null $stored The stored JSON; null makes the read fail.
	 *
	 * @return void
	 */
	private function runOver(?string $stored): void {
		$appConfig = $this->createMock(IAppConfig::class);
		if ($stored === null) {
			$appConfig->method('getValueString')->willThrowException(new RuntimeException('config gone'));
		} else {
			$appConfig->method('getValueString')->with('openregister', 'fileManagement', '')->willReturn($stored);
		}

		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->written[] = $app . ' ' . $key . ' ' . $value;
				return true;
			}
		);
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			function (string $message): void {
				$this->output[] = $message;
			}
		);
		$logger = new class($this->logLines) extends AbstractLogger {
			/**
			 * Collects lines.
			 *
			 * @param array $lines The shared list.
			 */
			public function __construct(private array &$lines) {
			}//end __construct()

			/**
			 * Record one line.
			 *
			 * @param mixed             $level   The level.
			 * @param string|Stringable $message The message.
			 * @param array             $context The context.
			 *
			 * @return void
			 */
			public function log($level, string|Stringable $message, array $context = []): void {
				$this->lines[] = (string) $level . ' ' . (string) $message;
			}//end log()
		};

		(new MigrateTextExtractionCeiling($appConfig, $logger))->run($output);
	}//end runOver()

	/**
	 * A stored megabyte ceiling becomes bytes under textExtraction; the legacy keys go and the rest stays.
	 *
	 * @return void
	 */
	public function testALegacyCeilingIsStatedInBytes(): void {
		$this->runOver('{"maxFileSizeMB":5,"maxFileSize":7,"allowedTypes":["pdf"]}');

		$this->assertSame(['openregister fileManagement {"allowedTypes":["pdf"],"textExtraction":{"maxBytes":5242880}}'], $this->written);
		$this->assertSame(['Text extraction ceiling is now 5242880 bytes.'], $this->output);
		$this->assertSame([], $this->logLines);
	}//end testALegacyCeilingIsStatedInBytes()

	/**
	 * Only the older key present still migrates, to the default ceiling.
	 *
	 * @return void
	 */
	public function testTheOlderKeyAloneMigratesToTheDefault(): void {
		$this->runOver('{"maxFileSize":7}');

		$this->assertSame(['openregister fileManagement {"textExtraction":{"maxBytes":104857600}}'], $this->written);
	}//end testTheOlderKeyAloneMigratesToTheDefault()

	/**
	 * Settings without a legacy key, or nothing stored, are left alone and nothing is said.
	 *
	 * @return void
	 */
	public function testSettingsWithoutALegacyKeyAreLeftAlone(): void {
		$this->runOver('{"textExtraction":{"maxBytes":1000}}');
		$this->runOver('');
		$this->runOver('"not an object"');

		$this->assertSame([], $this->written);
		$this->assertSame([], $this->output);
	}//end testSettingsWithoutALegacyKeyAreLeftAlone()

	/**
	 * A failure is logged and the step says nothing.
	 *
	 * @return void
	 */
	public function testAFailureIsLoggedAndSilent(): void {
		$this->runOver(null);

		$this->assertSame([], $this->written);
		$this->assertSame([], $this->output);
		$this->assertSame(['error [MigrateTextExtractionCeiling] Could not migrate the text extraction ceiling'], $this->logLines);
	}//end testAFailureIsLoggedAndSilent()
}//end class
