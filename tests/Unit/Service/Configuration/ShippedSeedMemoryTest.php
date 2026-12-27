<?php

/**
 * Unit tests for ShippedSeedMemory: what an app last shipped for each listed seed, read and written through two ledgers.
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
use OCA\OpenRegister\Service\Configuration\ListedSeed;
use OCA\OpenRegister\Service\Configuration\SeedVersionLedger;
use OCA\OpenRegister\Service\Configuration\ShippedSeedContent;
use OCA\OpenRegister\Service\Configuration\ShippedSeedMemory;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Locks which ledger ShippedSeedMemory reads and writes, and that a seed without a key is never remembered.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
#[CoversClass(ShippedSeedMemory::class)]
#[UsesClass(ListedSeed::class)]
#[UsesClass(SeedVersionLedger::class)]
#[UsesClass(ShippedSeedContent::class)]
final class ShippedSeedMemoryTest extends TestCase
{

	/** @var IAppConfig&MockObject The app config double. */
	private IAppConfig&MockObject $appConfig;

	/** @var array<string, string> What the app config holds, by key. */
	private array $stored = [];

	/** @var ShippedSeedMemory The class under test. */
	private ShippedSeedMemory $memory;

	protected function setUp(): void {
		parent::setUp();
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key): string => ($this->stored[$key] ?? '')
		);
		$this->appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->stored[$key] = $value;
				return true;
			}
		);
		$this->memory = new ShippedSeedMemory(
			appConfig: $this->appConfig,
			shippedContent: new ShippedSeedContent(),
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end setUp()

	private static function seed(?string $appId): ListedSeed {
		$register = new Register();
		$register->setId(4);
		$schema = new Schema();
		$schema->setId(5);
		return new ListedSeed(register: $register, schema: $schema, context: ['slug' => 'home', 'appId' => $appId, 'user' => null]);
	}//end seed()

	public function testNothingIsRememberedForASeedWithoutAnApp(): void {
		$this->appConfig->expects($this->never())->method('getValueString');
		$seed = self::seed(null);

		$this->memory->rememberVersion(seed: $seed, version: '2.0.0');
		$this->memory->rememberContent(seed: $seed, shipped: ['title' => 'Home']);

		$this->assertNull($this->memory->shippedVersion(seed: $seed));
		$this->assertNull($this->memory->remembered(seed: $seed));
	}//end testNothingIsRememberedForASeedWithoutAnApp()

	public function testVersionAndContentAreKeptInTheirOwnLedgerAndWrittenOnFlush(): void {
		$seed = self::seed('myapp');

		$this->memory->rememberVersion(seed: $seed, version: '2.0.0');
		$this->memory->rememberContent(seed: $seed, shipped: ['title' => 'Home', '@self' => ['slug' => 'home']]);

		$this->assertSame('2.0.0', $this->memory->shippedVersion(seed: $seed));
		$this->assertSame((new ShippedSeedContent())->hash(shipped: ['title' => 'Home']), $this->memory->remembered(seed: $seed));
		$this->assertSame([], $this->stored, 'Nothing is written before the flush.');

		$this->memory->flush();

		$this->assertSame(['imported_seed_versions_myapp', 'imported_seed_hashes_myapp'], array_keys($this->stored));
		$this->assertSame(['4/5/home' => '2.0.0'], json_decode($this->stored['imported_seed_versions_myapp'], true));
	}//end testVersionAndContentAreKeptInTheirOwnLedgerAndWrittenOnFlush()

	public function testASkipRemembersTheContentAndOnlyAMissingVersion(): void {
		$seed = self::seed('myapp');

		$this->memory->skip(seed: $seed, listed: $this->listed(data: ['title' => 'A'], shipped: null, imported: '1.0.0'));
		$this->assertSame('1.0.0', $this->memory->shippedVersion(seed: $seed));
		$this->assertSame((new ShippedSeedContent())->hash(shipped: ['title' => 'A']), $this->memory->remembered(seed: $seed));

		$this->memory->skip(seed: $seed, listed: $this->listed(data: ['title' => 'B'], shipped: '1.0.0', imported: '0.9.0'));
		$this->assertSame('1.0.0', $this->memory->shippedVersion(seed: $seed), 'A known shipped version is not overwritten.');
		$this->assertSame((new ShippedSeedContent())->hash(shipped: ['title' => 'B']), $this->memory->remembered(seed: $seed));
	}//end testASkipRemembersTheContentAndOnlyAMissingVersion()

	/**
	 * A listed object as the import passes it to skip().
	 *
	 * @param array       $data     The shipped data.
	 * @param string|null $shipped  The version last shipped.
	 * @param string      $imported The version in the file.
	 *
	 * @return array The listed object.
	 */
	private function listed(array $data, ?string $shipped, string $imported): array {
		return ['data' => $data, 'shipped' => $shipped, 'importedVersion' => $imported, 'existingVersion' => '1.0.0'];
	}//end listed()
}//end class
