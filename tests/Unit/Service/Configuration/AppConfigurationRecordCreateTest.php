<?php

/**
 * The configuration record an app import creates and keeps up to date: its
 * title, description and type taken from info, then x-openregister, then the
 * document; a local, never-synced record; and its source and GitHub location
 * read from either the nested or the flat x-openregister spelling.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Configuration\AppConfigurationRecord;
use OCA\OpenRegister\Kernel\Contracts\Value\AppImport;
use OCA\OpenRegister\Service\Configuration\ImportedConfigurationUpdate;
use OCP\AppFramework\Db\Entity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * AppConfigurationRecord::create() and the declared text and source of track().
 */
#[CoversClass(\OCA\OpenRegister\Service\Configuration\AppConfigurationRecord::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\AppImport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ImportedConfigurationUpdate::class)]
#[UsesClass(\OCA\OpenRegister\Db\Configuration::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class AppConfigurationRecordCreateTest extends TestCase {

	private ConfigurationMapperInterface&MockObject $mapper;

	private LoggerInterface&MockObject $logger;

	private AppConfigurationRecord $record;

	protected function setUp(): void {
		$this->mapper = $this->createMock(ConfigurationMapperInterface::class);
		$this->mapper->method('insert')->willReturnCallback(
			static function (Entity $entity): Entity {
				$entity->setId(31);
				return $entity;
			}
		);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->record = new AppConfigurationRecord($this->mapper, $this->logger);
	}//end setUp()

	/**
	 * @spec openspec/specs/data-import-export/spec.md#metadata-falls-back-through-oas-x-openregister-default
	 *
	 * @return void
	 */
	public function testAnUndeclaredAppGetsALocalRecordNamedAfterIt(): void {
		$this->logger->expects($this->once())->method('debug')->with(
			'[ImportHandler] Created new configuration for app dossiq',
			$this->callback(static fn (array $context): bool => $context['configurationId'] === 31 && $context['version'] === '1.4.0')
		);

		$configuration = $this->record->create(new AppImport(appId: 'dossiq', data: [], version: '1.4.0', force: false));

		$this->assertSame(31, $configuration->getId());
		$this->assertSame('Configuration for dossiq', $configuration->getTitle());
		$this->assertSame('Configuration imported by application dossiq', $configuration->getDescription());
		$this->assertSame('app', $configuration->getType());
		$this->assertSame('dossiq', $configuration->getApp());
		$this->assertSame('1.4.0', $configuration->getVersion());
		$this->assertTrue($configuration->getIsLocal());
		$this->assertFalse($configuration->getSyncEnabled());
		$this->assertSame('never', $configuration->getSyncStatus());
		$this->assertSame([[], [], []], [$configuration->getRegisters(), $configuration->getSchemas(), $configuration->getObjects()]);
		$this->assertNull($configuration->getGithubRepo());
	}//end testAnUndeclaredAppGetsALocalRecordNamedAfterIt()

	/**
	 * @spec openspec/specs/data-import-export/spec.md#metadata-falls-back-through-oas-x-openregister-default
	 *
	 * @return void
	 */
	public function testInfoTextWinsOverTheExtensionAndTheDocument(): void {
		$configuration = $this->record->create(
			new AppImport(
				appId: 'dossiq',
				data: [
					'title' => 'Doc title',
					'description' => 'Doc description',
					'type' => 'doc-type',
					'info' => ['title' => 'Info title'],
					'x-openregister' => ['title' => 'Extension title', 'description' => 'Extension description', 'type' => 'extension-type', 'openregister' => '^1.0'],
				],
				version: '1.0.0',
				force: false
			)
		);

		$this->assertSame('Info title', $configuration->getTitle());
		$this->assertSame('Extension description', $configuration->getDescription());
		$this->assertSame('extension-type', $configuration->getType());
		$this->assertSame('^1.0', $configuration->getOpenregister());
	}//end testInfoTextWinsOverTheExtensionAndTheDocument()

	public function testTheDocumentTextIsTheLastFallback(): void {
		$configuration = $this->record->create(
			new AppImport(appId: 'x', data: ['title' => 'Doc title', 'description' => 'Doc description', 'type' => 'doc-type'], version: '1', force: false)
		);

		$this->assertSame(['Doc title', 'Doc description', 'doc-type'], [$configuration->getTitle(), $configuration->getDescription(), $configuration->getType()]);
	}//end testTheDocumentTextIsTheLastFallback()

	/**
	 * @spec openspec/specs/data-import-export/spec.md#github-coordinates-accepted-in-nested-or-legacy-flat-shape
	 *
	 * @return void
	 */
	public function testANestedGithubSourceIsRecorded(): void {
		$configuration = $this->record->create(
			new AppImport(
				appId: 'x',
				data: ['x-openregister' => [
					'sourceType' => 'github',
					'sourceUrl' => 'https://github.com/acme/regs',
					'github' => ['repo' => 'acme/regs', 'branch' => 'main', 'path' => 'lib/Settings/x.json'],
					'githubRepo' => 'ignored/flat',
				]],
				version: '1',
				force: false
			)
		);

		$this->assertSame('github', $configuration->getSourceType());
		$this->assertSame('https://github.com/acme/regs', $configuration->getSourceUrl());
		$this->assertSame(['acme/regs', 'main', 'lib/Settings/x.json'], [$configuration->getGithubRepo(), $configuration->getGithubBranch(), $configuration->getGithubPath()]);
	}//end testANestedGithubSourceIsRecorded()

	/**
	 * @spec openspec/specs/data-import-export/spec.md#github-coordinates-accepted-in-nested-or-legacy-flat-shape
	 *
	 * @return void
	 */
	public function testAFlatGithubSourceIsRecorded(): void {
		$configuration = $this->record->create(
			new AppImport(appId: 'x', data: ['x-openregister' => ['githubRepo' => 'acme/flat', 'githubPath' => 'cfg.json']], version: '1', force: false)
		);

		$this->assertSame('acme/flat', $configuration->getGithubRepo());
		$this->assertNull($configuration->getGithubBranch());
		$this->assertSame('cfg.json', $configuration->getGithubPath());
	}//end testAFlatGithubSourceIsRecorded()

	public function testTrackingRefreshesTheDeclaredTextAndVersionAndSavesTheRecord(): void {
		$configuration = new Configuration();
		$configuration->setTitle('Old title');
		$configuration->setDescription('Old description');
		$configuration->setRegisters([]);
		$configuration->setSchemas([]);
		$configuration->setObjects([]);
		$this->mapper->expects($this->once())->method('update')->with($configuration)->willReturn($configuration);
		$this->logger->expects($this->once())->method('debug')->with('[ImportHandler] Updated configuration entity for app dossiq', $this->anything());

		$this->record->track(
			new AppImport(appId: 'dossiq', data: ['x-openregister' => ['title' => 'New title', 'githubBranch' => 'release']], version: '2.0.0', force: false),
			new ImportedConfigurationUpdate(configuration: $configuration, result: ['registers' => [], 'schemas' => [], 'objects' => []])
		);

		$this->assertSame('New title', $configuration->getTitle());
		$this->assertSame('Old description', $configuration->getDescription());
		$this->assertSame('2.0.0', $configuration->getVersion());
		$this->assertSame('release', $configuration->getGithubBranch());
	}//end testTrackingRefreshesTheDeclaredTextAndVersionAndSavesTheRecord()
	/**
	 * An entity of the given class with an id.
	 *
	 * @param class-string<Entity> $class The entity class.
	 * @param int                  $id    The id.
	 *
	 * @return Entity
	 */
	private static function entity(string $class, int $id): Entity {
		$entity = new $class();
		$entity->setId($id);

		return $entity;
	}//end entity()

	/**
	 * A re-import updates the app's existing record with the union of the ids, and refreshes its text and version.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#scenario-re-import-merges-entity-ids-into-the-existing-configuration
	 *
	 * @return void
	 */
	public function testAReimportMergesTheIdsIntoTheExistingRecord(): void {
		$configuration = new Configuration();
		$configuration->setApp('myapp');
		$configuration->setTitle('Old');
		$configuration->setRegisters([1]);
		$configuration->setSchemas([10]);
		$configuration->setObjects([100]);
		$this->mapper->expects($this->never())->method('insert');
		$this->mapper->expects($this->once())->method('update')->with($configuration)->willReturn($configuration);

		$this->record->track(
			new AppImport(appId: 'myapp', data: ['info' => ['title' => 'Mijn app', 'description' => 'Nieuw']], version: '2.1.0', force: false),
			new ImportedConfigurationUpdate(
				configuration: $configuration,
				result: [
					'registers' => [self::entity(Register::class, 1), self::entity(Register::class, 2)],
					'schemas'   => [self::entity(Schema::class, 11)],
					'objects'   => [self::entity(ObjectEntity::class, 100), self::entity(ObjectEntity::class, 101)],
				]
			)
		);

		$this->assertSame([1, 2], $configuration->getRegisters());
		$this->assertSame([10, 11], $configuration->getSchemas());
		$this->assertSame([100, 101], $configuration->getObjects());
		$this->assertSame('Mijn app', $configuration->getTitle());
		$this->assertSame('Nieuw', $configuration->getDescription());
		$this->assertSame('2.1.0', $configuration->getVersion());
	}//end testAReimportMergesTheIdsIntoTheExistingRecord()

	/**
	 * A first import inserts a local, sync-disabled record whose id lists are the imported ids.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#scenario-first-import-creates-a-local-sync-disabled-tracking-record
	 *
	 * @return void
	 */
	public function testAFirstImportCreatesALocalRecordHoldingTheImportedIds(): void {
		$this->mapper->expects($this->once())->method('insert');
		$this->mapper->method('update')->willReturnArgument(0);
		$import = new AppImport(appId: 'freshapp', data: [], version: '1.0.0', force: false);

		$configuration = $this->record->create($import);
		$this->record->track(
			$import,
			new ImportedConfigurationUpdate(
				configuration: $configuration,
				result: ['registers' => [self::entity(Register::class, 3)], 'schemas' => [self::entity(Schema::class, 30)], 'objects' => [self::entity(ObjectEntity::class, 300)]]
			)
		);

		$this->assertSame('freshapp', $configuration->getApp());
		$this->assertTrue($configuration->getIsLocal());
		$this->assertFalse($configuration->getSyncEnabled());
		$this->assertSame('never', $configuration->getSyncStatus());
		$this->assertSame([[3], [30], [300]], [$configuration->getRegisters(), $configuration->getSchemas(), $configuration->getObjects()]);
	}//end testAFirstImportCreatesALocalRecordHoldingTheImportedIds()
}//end class
