<?php

/**
 * ConfigurationJsonImport carries the six importFromJson() arguments as one value.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Service\Configuration\ConfigurationJsonImport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The defaults are those of importFromJson(), and every value given is kept as given.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
#[CoversClass(ConfigurationJsonImport::class)]
#[UsesClass(Configuration::class)]
final class ConfigurationJsonImportTest extends TestCase {

	/**
	 * Only the data is required; the other fields default as importFromJson()'s parameters do.
	 *
	 * @return void
	 */
	public function testOnlyTheDataIsRequiredAndTheRestDefaultsAsImportFromJsonDoes(): void {
		$import = new ConfigurationJsonImport(data: ['components' => []]);

		self::assertSame(expected: ['components' => []], actual: $import->data);
		self::assertNull(actual: $import->configuration);
		self::assertNull(actual: $import->owner());
		self::assertNull(actual: $import->appId());
		self::assertNull(actual: $import->version());
		self::assertFalse(condition: $import->force());
	}//end testOnlyTheDataIsRequiredAndTheRestDefaultsAsImportFromJsonDoes()

	/**
	 * Each wither sets its own value on a copy and leaves the original as it was.
	 *
	 * @return void
	 */
	public function testEachWitherSetsItsValueOnACopy(): void {
		$configuration = new Configuration();
		$base          = new ConfigurationJsonImport(data: ['x' => 1], configuration: $configuration);
		$import        = $base->ownedBy(owner: 'owner')->forApp(appId: 'app')->atVersion(version: '1.2.3')->forced(force: true);

		self::assertNotSame(expected: $base, actual: $import);
		self::assertSame(expected: ['x' => 1], actual: $import->data);
		self::assertSame(expected: $configuration, actual: $import->configuration);
		self::assertSame(expected: ['owner', 'app', '1.2.3', true], actual: [$import->owner(), $import->appId(), $import->version(), $import->force()]);
		self::assertSame(expected: [null, null, null, false], actual: [$base->owner(), $base->appId(), $base->version(), $base->force()]);
	}//end testEachWitherSetsItsValueOnACopy()
}//end class
