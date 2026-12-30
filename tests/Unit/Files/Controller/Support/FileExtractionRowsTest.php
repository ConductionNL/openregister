<?php

/**
 * FileExtractionRowsTest: the listing rows carry each file's entity count, risk level and carrying object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit mock and assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Controller\Support;

use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Controller\Support\FileExtractionRows;
use OCA\OpenRegister\Files\Controller\Support\FileObjectOwner;
use OCA\OpenRegister\Files\Db\EntityRelationLookupInterface;
use OCA\OpenRegister\Files\Service\RiskLevelService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * One overview row per chunked-file summary.
 */
#[CoversClass(FileExtractionRows::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileObjectOwner::class)]
final class FileExtractionRowsTest extends TestCase {

	private const SUMMARIES = [
		[
			'sourceId' => 42, 'fileName' => 'besluit.pdf', 'mimeType' => 'application/pdf',
			'fileSize' => 10, 'chunkCount' => 3, 'lastExtracted' => '2026-01-02T00:00:00Z',
		],
		[
			'sourceId' => 43, 'fileName' => 'los.txt', 'mimeType' => 'text/plain',
			'fileSize' => 5, 'chunkCount' => 1, 'lastExtracted' => '2026-01-01T00:00:00Z',
		],
	];

	/**
	 * Per file id: entity count, risk level, parent folder name and id.
	 */
	private const FILES = [
		42 => ['entities' => 2, 'risk' => 'high', 'folder' => 'obj-1', 'folderId' => 7],
		43 => ['entities' => 0, 'risk' => 'none', 'folder' => 'stray-uuid', 'folderId' => 8],
	];

	private function rows(?MagicObjectFinderInterface $finder): FileExtractionRows {
		$relations = $this->createMock(EntityRelationLookupInterface::class);
		$relations->method('findByFileId')->willReturnCallback(static fn (int $id): array => array_fill(0, self::FILES[$id]['entities'], 'relation'));
		$risks = $this->createMock(RiskLevelService::class);
		$risks->method('getRiskLevel')->willReturnCallback(static fn (int $id): string => self::FILES[$id]['risk']);

		$root = $this->createMock(IRootFolder::class);
		$root->method('getFirstNodeById')->willReturnCallback(
			fn (int $id): File => $this->fileIn(folderName: self::FILES[$id]['folder'], folderId: self::FILES[$id]['folderId'])
		);

		return new FileExtractionRows(
			entityRelations: $relations,
			riskLevels: $risks,
			objectOwner: new FileObjectOwner(rootFolder: $root, finder: $finder)
		);
	}

	private function fileIn(string $folderName, int $folderId): File {
		$folder = $this->createMock(Folder::class);
		$folder->method('getName')->willReturn($folderName);
		$folder->method('getId')->willReturn($folderId);
		$file = $this->createMock(File::class);
		$file->method('getParent')->willReturn($folder);
		return $file;
	}

	private function finder(): MagicObjectFinderInterface {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$object->setFolder('7');
		$finder = $this->createMock(MagicObjectFinderInterface::class);
		$finder->method('findAcross')->willReturnCallback(
			static function (MagicIdentifierFind $find) use ($object): array {
				if ($find->identifier === 'obj-1') {
					return ['object' => $object];
				}

				throw new DoesNotExistException('none');
			}
		);
		return $finder;
	}

	public function testEachSummaryBecomesACompletedRowWithItsCountsAndRisk(): void {
		$rows = $this->rows(finder: null)->rowsOf(summaries: self::SUMMARIES);

		$this->assertSame(
			[
				'id'               => 42,
				'fileName'         => 'besluit.pdf',
				'mimeType'         => 'application/pdf',
				'fileSize'         => 10,
				'extractionStatus' => 'completed',
				'chunkCount'       => 3,
				'extractedAt'      => '2026-01-02T00:00:00Z',
				'extractionError'  => null,
				'entityCount'      => 2,
				'riskLevel'        => 'high',
			],
			$rows[0]
		);
		$this->assertSame([43, 0, 'none'], [$rows[1]['id'], $rows[1]['entityCount'], $rows[1]['riskLevel']]);
	}

	public function testOnlyAFileAnObjectCarriesNamesThatObject(): void {
		$rows = $this->rows(finder: $this->finder())->rowsOf(summaries: self::SUMMARIES);

		$this->assertSame('obj-1', $rows[0]['objectUuid']);
		$this->assertArrayNotHasKey('objectUuid', $rows[1]);
	}

	public function testWithoutAFinderNoRowNamesAnObject(): void {
		$rows = $this->rows(finder: null)->rowsOf(summaries: self::SUMMARIES);

		$this->assertArrayNotHasKey('objectUuid', $rows[0]);
		$this->assertArrayNotHasKey('objectUuid', $rows[1]);
	}

	public function testNoSummariesGiveNoRows(): void {
		$this->assertSame([], $this->rows(finder: null)->rowsOf(summaries: []));
	}
}//end class
