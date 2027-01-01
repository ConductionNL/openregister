<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service\Configuration
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Configuration\ListedSeed;
use OCA\OpenRegister\Service\Configuration\SeedShipmentRecord;
use OCA\OpenRegister\Service\Configuration\ShippedSeedContent;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * What an import remembers about shipped seeds: kept per seed key, written once on flush.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Configuration\SeedShipmentRecord::class)]
#[UsesClass(ListedSeed::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
#[UsesClass(ShippedSeedContent::class)]
class SeedShipmentRecordTest extends TestCase {

	/**
	 * A record over an in-memory app config; writes are counted.
	 *
	 * @param array<string, string> $store  The stored values by key.
	 * @param int                   $writes The number of writes (by reference).
	 *
	 * @return SeedShipmentRecord
	 */
	private function record(array &$store, int &$writes): SeedShipmentRecord {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use (&$store): string {
				return ($store[$key] ?? $default);
			}
		);
		$config->method('setValueString')->willReturnCallback(
			static function (string $app, string $key, string $value) use (&$store, &$writes): bool {
				$store[$key] = $value;
				$writes++;

				return true;
			}
		);

		return new SeedShipmentRecord(appConfig: $config, shippedContent: new ShippedSeedContent());
	}//end record()

	/**
	 * A listed seed of an app (or of no app).
	 *
	 * @param string|null $appId The importing app.
	 *
	 * @return ListedSeed
	 */
	private function seed(?string $appId): ListedSeed {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(7);

		return new ListedSeed(
			register: $register,
			schema: $schema,
			context: ['slug' => 'alpha', 'appId' => $appId, 'user' => null]
		);
	}//end seed()

	/**
	 * A remembered version and hash read back at once, and are written once on flush.
	 *
	 * @return void
	 */
	public function testRemembersVersionAndHashAndWritesOnFlush(): void {
		$store  = [];
		$writes = 0;
		$record = $this->record($store, $writes);
		$seed   = $this->seed('myapp');

		$record->rememberVersion(seed: $seed, version: '1.2.0');
		$record->rememberContent(seed: $seed, shipped: ['name' => 'Alpha', '@self' => ['version' => '1.2.0']]);

		$this->assertSame('1.2.0', $record->shippedVersion(seed: $seed));
		$expected = (new ShippedSeedContent())->hash(shipped: ['name' => 'Alpha']);
		$this->assertSame($expected, $record->shippedHash(seed: $seed));
		$this->assertSame(0, $writes);

		$record->flush();
		$this->assertSame(2, $writes);
	}//end testRemembersVersionAndHashAndWritesOnFlush()

	/**
	 * A seed of an import without an app has no key: nothing is remembered or read.
	 *
	 * @return void
	 */
	public function testSeedWithoutAppIsNotRemembered(): void {
		$store  = [];
		$writes = 0;
		$record = $this->record($store, $writes);
		$seed   = $this->seed(null);

		$record->rememberVersion(seed: $seed, version: '1.0.0');
		$record->rememberContent(seed: $seed, shipped: ['name' => 'Alpha']);
		$record->flush();

		$this->assertNull($record->shippedVersion(seed: $seed));
		$this->assertNull($record->shippedHash(seed: $seed));
		$this->assertSame(0, $writes);
	}//end testSeedWithoutAppIsNotRemembered()
}//end class
