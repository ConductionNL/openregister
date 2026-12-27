<?php

/**
 * Unit tests for SeedImportLog: the log lines of the seed data import.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Configuration\SeedImport;
use OCA\OpenRegister\Service\Configuration\SeedImportLog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;

/**
 * Locks the level, message and context of each seed import log line.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
#[CoversClass(SeedImportLog::class)]
#[UsesClass(SeedImport::class)]
final class SeedImportLogTest extends TestCase
{

	/** @var array<int, array{0: mixed, 1: string, 2: array}> Every log call: level, message, context. */
	private array $lines = [];

	/** @var SeedImportLog The class under test. */
	private SeedImportLog $log;

	/** @var array The import result the seed pass counts into. */
	private array $result = ['objects' => [1, 2, 3], 'relatedFiles' => 2];

	protected function setUp(): void {
		parent::setUp();
		$lines = &$this->lines;
		$logger = new class($lines) extends AbstractLogger {

			/**
			 * Constructor.
			 *
			 * @param array $lines Where the log calls go.
			 */
			public function __construct(private array &$lines) {
			}//end __construct()

			/**
			 * Record one log call.
			 *
			 * @param mixed             $level   The level.
			 * @param string|Stringable $message The message.
			 * @param array             $context The context.
			 *
			 * @return void
			 */
			public function log($level, string|Stringable $message, array $context = []): void {
				$this->lines[] = [$level, (string)$message, $context];
			}//end log()
		};
		$this->log = new SeedImportLog(logger: $logger);
	}//end setUp()

	private function seed(?Register $register = null): SeedImport {
		$seed = new SeedImport(configData: ['info' => ['title' => 'Demo']], result: $this->result);
		$seed->appId = 'myapp';
		$seed->schemaSlug = 'page';
		$seed->targetRegister = $register;
		$schema = new Schema();
		$schema->setId(5);
		$seed->schema = $schema;
		return $seed;
	}//end seed()

	public function testStartAndSummaryCarryTheConfigurationAndTheCounts(): void {
		$seed = $this->seed();
		$seed->targetRegisterId = 4;

		$this->log->logSeedDataImportStart(seed: $seed, seedData: ['objects' => ['page' => [], 'news' => []]]);
		$this->log->logSeedImportComplete(seed: $seed);

		$this->assertSame('debug', $this->lines[0][0]);
		$this->assertSame(['page', 'news'], $this->lines[0][2]['object_types']);
		$this->assertSame('no description', $this->lines[0][2]['description']);
		$this->assertSame(4, $this->lines[0][2]['target_register']);
		$this->assertSame('info', $this->lines[1][0]);
		$this->assertSame('[ImportHandler] Seed data import complete', $this->lines[1][1]);
		$this->assertSame(['Demo', 3, 2, 0, 0], [
			$this->lines[1][2]['config_title'],
			$this->lines[1][2]['imported'],
			$this->lines[1][2]['related_files'],
			$this->lines[1][2]['related_notes'],
			$this->lines[1][2]['related_tasks'],
		]);
	}//end testStartAndSummaryCarryTheConfigurationAndTheCounts()

	public function testTheTargetRegisterSetsItsIdOrWarnsThatThereIsNone(): void {
		$none = $this->seed();
		$none->targetRegisterId = 7;
		$this->log->logSeedTargetRegister(seed: $none);
		$this->assertSame(0, $none->targetRegisterId);
		$this->assertSame('warning', $this->lines[0][0]);

		$register = new Register();
		$register->setId(9);
		$register->setSlug('pub');
		$register->setTitle('Publications');
		$seed = $this->seed($register);
		$this->log->logSeedTargetRegister(seed: $seed);
		$this->assertSame(9, $seed->targetRegisterId);
		$this->assertSame(['debug', 9, 'pub', 'Publications'], [
			$this->lines[1][0],
			$this->lines[1][2]['register_id'],
			$this->lines[1][2]['register_slug'],
			$this->lines[1][2]['register_title'],
		]);
	}//end testTheTargetRegisterSetsItsIdOrWarnsThatThereIsNone()

	public function testAnUnresolvableSchemaAndATableFailureAreWarnings(): void {
		$seed = $this->seed();
		$seed->targetRegisterId = 4;

		$this->log->warnUnresolvableSeedSchema(seed: $seed, error: new RuntimeException('gone'), availableSchemas: ['news']);
		$this->log->logSeedTablePrecreate(seed: $seed);
		$this->log->logSeedTableFailure(seed: $seed, error: new RuntimeException('no table'));

		$this->assertSame('warning', $this->lines[0][0]);
		$this->assertStringContainsString("schema 'page' - schema not resolvable: gone", $this->lines[0][1]);
		$this->assertSame(['news'], $this->lines[0][2]['availableSchemasInMap']);
		$this->assertSame(['debug', 5, 4], [$this->lines[1][0], $this->lines[1][2]['schema_id'], $this->lines[1][2]['register_id']]);
		$this->assertSame(['warning', 'no table'], [$this->lines[2][0], $this->lines[2][2]['error']]);
	}//end testAnUnresolvableSchemaAndATableFailureAreWarnings()
}//end class
