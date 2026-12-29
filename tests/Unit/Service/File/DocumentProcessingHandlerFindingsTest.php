<?php

/**
 * DocumentProcessingHandler: the burned findings of a file and the dossier
 * folder an explicit folder id names.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Files\Service\File\DocumentProcessingHandler;
use OCA\OpenRegister\Files\Service\File\DossierFiles;
use OCA\OpenRegister\Files\Service\File\DocumentProcessingPlatform;
use OCA\OpenRegister\Files\Service\File\DocumentRedactionServices;
use OCA\OpenRegister\Files\Service\File\OfficeDocumentSanitizer;
use OCA\OpenRegister\Service\File\ImageRegion;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use OCA\OpenRegister\Files\Db\EntityRelationRedactionReadsInterface;

class DocumentProcessingHandlerFindingsTest extends TestCase {

	private IRootFolder&MockObject $rootFolder;

	private EntityRelationMapper&MockObject $relations;

	private DocumentProcessingHandler $handler;

	protected function setUp(): void {
		parent::setUp();
		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->relations = $this->createMock(EntityRelationMapper::class);
		$this->handler = new DocumentProcessingHandler(
			platform: new DocumentProcessingPlatform(
				rootFolder: $this->rootFolder,
				userSession: $this->createMock(IUserSession::class),
				l10n: null
			),
			redaction: new DocumentRedactionServices(
				entityRelationMapper: $this->relations, reads: $this->createMock(EntityRelationRedactionReadsInterface::class),
				sanitizer: $this->createMock(OfficeDocumentSanitizer::class)
			),
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end setUp()

	/**
	 * The handler's dossier lookup, over the same root folder.
	 */
	private function dossierFiles(): DossierFiles {
		return new DossierFiles(rootFolder: $this->rootFolder);
	}//end dossierFiles()

	/**
	 * Call one private method of the handler.
	 */
	private function call(string $name, array $args): mixed {
		return (new ReflectionMethod(DocumentProcessingHandler::class, $name))->invokeArgs($this->handler, $args);
	}//end call()

	/**
	 * The burned findings of a file's regions, read through the relation mapper mock.
	 */
	private function burnedRows(int $fileId, array $regions): array {
		return (new \OCA\OpenRegister\Files\Service\File\BurnedFindings(entityRelationMapper: $this->relations))->rows($fileId, $regions);
	}//end burnedRows()

	/**
	 * A burned region of one relation.
	 */
	private static function region(?int $relationId): ImageRegion {
		return new ImageRegion(page: null, box: [0, 0, 1, 1], entityType: 'PERSON', confidence: 1.0, source: 'test', relationId: $relationId);
	}//end region()

	public function testOnlyTheTextFindingsOfBurnedRelationsAreReturned(): void {
		$this->relations->expects($this->once())->method('findEntitiesForFile')->with(7)->willReturn([
			['relation_id' => 1, 'entity_id' => '11', 'entity_type' => 'PERSON', 'entity_value' => 'Jan'],
			['relation_id' => 2, 'entity_id' => 12, 'entity_type' => 'EMAIL', 'entity_value' => 'a@b.nl'],
			['relation_id' => 3, 'entity_id' => 13, 'entity_type' => 'FACE', 'entity_value' => ''],
			['entity_id' => 14, 'entity_value' => 'no relation'],
			['relation_id' => '1', 'entity_value' => 'Piet'],
		]);

		$this->assertSame(
			[
				['entity_id' => 11, 'entity_type' => 'PERSON', 'entity_value' => 'Jan'],
				['entity_id' => 0, 'entity_type' => '', 'entity_value' => 'Piet'],
			],
			$this->burnedRows(7, [self::region(1), self::region(3)])
		);
	}//end testOnlyTheTextFindingsOfBurnedRelationsAreReturned()

	public function testARegionWithoutARelationCountsAsRelationZero(): void {
		$this->relations->method('findEntitiesForFile')->willReturn([['entity_id' => 5, 'entity_type' => 'X', 'entity_value' => 'v']]);

		$this->assertSame(
			[['entity_id' => 5, 'entity_type' => 'X', 'entity_value' => 'v']],
			$this->burnedRows(7, [self::region(null)])
		);
	}//end testARegionWithoutARelationCountsAsRelationZero()

	public function testTheBurnedValuesMapOntoTheEmptyString(): void {
		$values = (new \OCA\OpenRegister\Files\Service\File\BurnedFindings(entityRelationMapper: $this->relations))->values(
			[['entity_id' => 1, 'entity_type' => 'PERSON', 'entity_value' => 'Jan'], ['entity_id' => 2, 'entity_type' => 'EMAIL', 'entity_value' => 'a@b.nl']]
		);

		$this->assertSame(['Jan' => '', 'a@b.nl' => ''], $values);
	}//end testTheBurnedValuesMapOntoTheEmptyString()

	public function testNoFileOrNoRegionsReadsNoFindings(): void {
		$this->relations->expects($this->never())->method('findEntitiesForFile');

		$this->assertSame([], $this->burnedRows(0, [self::region(1)]));
		$this->assertSame([], $this->burnedRows(7, []));
	}//end testNoFileOrNoRegionsReadsNoFindings()

	public function testAFolderIdResolvesToTheFirstFolderCarryingIt(): void {
		$folder = $this->createMock(Folder::class);
		$node = $this->createMock(File::class);
		$node->expects($this->never())->method('getParent');
		$this->rootFolder->expects($this->once())->method('getById')->with(12)->willReturn([$this->createMock(File::class), $folder]);

		$this->assertSame($folder, $this->dossierFiles()->folderFor($node, ' 12 '));
	}//end testAFolderIdResolvesToTheFirstFolderCarryingIt()

	public function testAFolderIdWithoutAFolderFallsBackToTheParent(): void {
		$parent = $this->createMock(Folder::class);
		$node = $this->createMock(File::class);
		$node->method('getParent')->willReturn($parent);
		$this->rootFolder->method('getById')->willReturn([$this->createMock(File::class)]);

		$this->assertSame($parent, $this->dossierFiles()->folderFor($node, '12'));
	}//end testAFolderIdWithoutAFolderFallsBackToTheParent()

	public function testAKeyThatIsNoFolderIdIsNotLookedUp(): void {
		$parent = $this->createMock(Folder::class);
		$node = $this->createMock(File::class);
		$node->method('getParent')->willReturn($parent);
		$this->rootFolder->expects($this->never())->method('getById');

		$this->assertSame($parent, $this->dossierFiles()->folderFor($node, 'abc'));
		$this->assertSame($parent, $this->dossierFiles()->folderFor($node, '  '));
		$this->assertSame($parent, $this->dossierFiles()->folderFor($node, null));
	}//end testAKeyThatIsNoFolderIdIsNotLookedUp()

	public function testAParentThatIsNoFolderResolvesToNothing(): void {
		$node = $this->createMock(File::class);
		$node->method('getParent')->willReturn($this->createMock(File::class));

		$this->assertNull($this->dossierFiles()->folderFor($node, null));
	}//end testAParentThatIsNoFolderResolvesToNothing()
}//end class
