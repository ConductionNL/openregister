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
use PHPUnit\Framework\TestCase;

/**
 * The defaults are those of importFromJson(), and every value given is kept as given.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
#[CoversClass(ConfigurationJsonImport::class)]
final class ConfigurationJsonImportTest extends TestCase {

	/**
	 * Only the data is required; the other fields default as importFromJson()'s parameters do.
	 *
	 * @return void
	 */
	public function testOnlyTheDataIsRequiredAndTheRestDefaultsAsImportFromJsonDoes(): void {
		$import = new ConfigurationJsonImport(data: ['components' => []]);

		self::assertSame(['components' => []], $import->data);
		self::assertNull($import->configuration);
		self::assertNull($import->owner);
		self::assertNull($import->appId);
		self::assertNull($import->version);
		self::assertFalse($import->force);
	}//end testOnlyTheDataIsRequiredAndTheRestDefaultsAsImportFromJsonDoes()

	/**
	 * Every value given is kept as given.
	 *
	 * @return void
	 */
	public function testEveryValueGivenIsKept(): void {
		$configuration = new Configuration();
		$import        = new ConfigurationJsonImport(
			data: ['x' => 1], configuration: $configuration, owner: 'owner', appId: 'app', version: '1.2.3', force: true
		);

		self::assertSame(['x' => 1], $import->data);
		self::assertSame($configuration, $import->configuration);
		self::assertSame('owner', $import->owner);
		self::assertSame('app', $import->appId);
		self::assertSame('1.2.3', $import->version);
		self::assertTrue($import->force);
	}//end testEveryValueGivenIsKept()
}//end class
