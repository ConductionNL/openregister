<?php

/**
 * Unit tests for ImportedMappings.
 *
 * @category Test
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

use Exception;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\Mapping;
use OCA\OpenRegister\Kernel\Contracts\Integrations\MappingImportStoreInterface;
use OCA\OpenRegister\Service\Configuration\ImportedMappings;
use OCA\OpenRegister\Service\Configuration\ImportRun;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Mappings are created, updated only when newer or forced, and a failing one
 * is skipped without stopping the others.
 */
class ImportedMappingsTest extends TestCase {

	private MappingImportStoreInterface&MockObject $store;

	private LoggerInterface&MockObject $logger;

	private ImportedMappings $mappings;

	/**
	 * Build the importer with a mocked store and logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = $this->createMock(originalClassName: MappingImportStoreInterface::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$this->mappings = new ImportedMappings(mappings: $this->store, logger: $this->logger);
	}//end setUp()

	/**
	 * An import run for configuration uuid conf-1.
	 *
	 * @param bool        $force   Whether the import is forced.
	 * @param string|null $version The configuration's version.
	 *
	 * @return ImportRun
	 */
	private static function importRun(bool $force=false, ?string $version=null): ImportRun {
		$configuration = new Configuration();
		$configuration->setUuid('conf-1');

		$run = new ImportRun(data: [], configuration: $configuration);
		$run->force = $force;
		$run->version = $version;
		$run->result = ['mappings' => []];

		return $run;
	}//end importRun()

	/**
	 * A stored mapping with an id and a version.
	 *
	 * @param int    $id      The mapping id.
	 * @param string $version The stored version.
	 *
	 * @return Mapping
	 */
	private static function stored(int $id, string $version): Mapping {
		$mapping = new Mapping();
		$mapping->setId($id);
		$mapping->setVersion($version);
		return $mapping;
	}//end stored()

	/**
	 * A mapping not imported before is created with the configuration and the run's version.
	 *
	 * @return void
	 */
	public function testANewMappingIsCreatedWithTheRunDefaults(): void {
		$created = self::stored(id: 3, version: '2.0.0');
		$this->store->expects($this->never())->method('find');
		$this->store->expects($this->once())->method('createFromArray')
			->with(['slug' => 'adres', 'configurations' => ['conf-1'], 'version' => '2.0.0'])
			->willReturn($created);

		self::assertSame(expected: $created, actual: $this->mappings->importOne(run: self::importRun(version: '2.0.0'), data: ['slug' => 'adres']));
	}//end testANewMappingIsCreatedWithTheRunDefaults()

	/**
	 * Without a slug or a name the mapping is skipped with a warning.
	 *
	 * @return void
	 */
	public function testAMappingWithoutSlugOrNameIsSkipped(): void {
		$this->store->expects($this->never())->method('createFromArray');
		$this->logger->expects($this->once())->method('warning');

		self::assertNull(actual: $this->mappings->importOne(run: self::importRun(), data: ['version' => '1.0.0']));
	}//end testAMappingWithoutSlugOrNameIsSkipped()

	/**
	 * A stored mapping at the same or a newer version is kept, unless the import is forced.
	 *
	 * @return void
	 */
	public function testACurrentMappingIsKeptUnlessForced(): void {
		$existing = self::stored(id: 5, version: '1.0.0');
		$this->store->method('find')->with(5)->willReturn($existing);
		$updated = self::stored(id: 5, version: '1.0.0');
		$this->store->expects($this->once())->method('updateFromArray')->with(5, $this->anything())->willReturn($updated);

		$run = self::importRun();
		$run->slugsAndIdsMap = ['own' => 5];
		self::assertSame(expected: $existing, actual: $this->mappings->importOne(run: $run, data: ['slug' => 'own', 'version' => '1.0.0']));

		$forced = self::importRun(force: true);
		$forced->slugsAndIdsMap = ['own' => 5];
		self::assertSame(expected: $updated, actual: $this->mappings->importOne(run: $forced, data: ['slug' => 'own', 'version' => '1.0.0']));
	}//end testACurrentMappingIsKeptUnlessForced()

	/**
	 * A newer version updates the stored mapping.
	 *
	 * @return void
	 */
	public function testANewerVersionUpdatesTheStoredMapping(): void {
		$this->store->method('find')->willReturn(self::stored(id: 5, version: '1.0.0'));
		$updated = self::stored(id: 5, version: '1.1.0');
		$this->store->expects($this->once())->method('updateFromArray')
			->with(5, ['slug' => 'own', 'version' => '1.1.0', 'configurations' => ['conf-1']])
			->willReturn($updated);

		$run = self::importRun();
		$run->slugsAndIdsMap = ['own' => 5];
		self::assertSame(expected: $updated, actual: $this->mappings->importOne(run: $run, data: ['slug' => 'own', 'version' => '1.1.0']));
	}//end testANewerVersionUpdatesTheStoredMapping()

	/**
	 * A stored mapping that cannot be found any more is created anew.
	 *
	 * @return void
	 */
	public function testAFailedLookupCreatesTheMappingAnew(): void {
		$this->store->method('find')->willThrowException(new Exception('gone'));
		$created = self::stored(id: 8, version: '0.0.1');
		$this->store->expects($this->once())->method('createFromArray')->willReturn($created);

		$run = self::importRun();
		$run->slugsAndIdsMap = ['own' => 5];
		self::assertSame(expected: $created, actual: $this->mappings->importOne(run: $run, data: ['name' => 'own']));
	}//end testAFailedLookupCreatesTheMappingAnew()

	/**
	 * importAll loads the slug map, names a mapping after its key, and skips a failing one.
	 *
	 * @return void
	 */
	public function testImportAllNamesByKeyAndSkipsAFailingMapping(): void {
		$this->store->expects($this->once())->method('getSlugToIdMap')->willReturn([]);
		$created = self::stored(id: 3, version: '0.0.1');
		$names = [];
		$this->store->method('createFromArray')->willReturnCallback(
			static function (array $data) use (&$names, $created): Mapping {
				$names[] = $data['name'];
				if ($data['name'] === 'broken') {
					throw new Exception('mapping refused');
				}

				return $created;
			}
		);
		$this->logger->expects($this->once())->method('error')->with('[ImportHandler] Failed to import mapping', $this->anything());

		$run = self::importRun();
		$this->mappings->importAll(run: $run, mappings: ['adres' => [], 'broken' => [], 'given' => ['name' => 'Own name']]);

		self::assertSame(expected: ['adres', 'broken', 'Own name'], actual: $names);
		self::assertSame(expected: [$created, $created], actual: $run->result['mappings']);
		self::assertSame(expected: [], actual: $run->slugsAndIdsMap);
	}//end testImportAllNamesByKeyAndSkipsAFailingMapping()
}//end class
