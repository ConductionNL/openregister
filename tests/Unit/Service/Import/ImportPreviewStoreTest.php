<?php

/**
 * ImportPreviewStore bundles the preview's collaborators and builds its own file reader.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

use OCA\OpenRegister\Db\ImportPreviewMapperInterface;
use OCA\OpenRegister\Db\ImportPreviewRowMapperInterface;
use OCA\OpenRegister\Service\Import\ImportJobTracker;
use OCA\OpenRegister\Service\Import\ImportPreviewStore;
use OCA\OpenRegister\Service\Import\SourceRowReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The store keeps what it is given and reads source files with a reader of its own.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
#[CoversClass(ImportPreviewStore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Import\SourceRowReader::class)]
class ImportPreviewStoreTest extends TestCase {

	/**
	 * The store keeps the mappers, the logger and the tracker it is given.
	 *
	 * @return void
	 */
	public function testTheStoreKeepsItsCollaborators(): void {
		$previewMapper = $this->createMock(originalClassName: ImportPreviewMapperInterface::class);
		$rowMapper     = $this->createMock(originalClassName: ImportPreviewRowMapperInterface::class);
		$logger        = new NullLogger();
		$tracker       = $this->createMock(originalClassName: ImportJobTracker::class);

		$store = new ImportPreviewStore(previewMapper: $previewMapper, rowMapper: $rowMapper, logger: $logger, tracker: $tracker);

		$this->assertSame(expected: $previewMapper, actual: $store->previewMapper);
		$this->assertSame(expected: $rowMapper, actual: $store->rowMapper);
		$this->assertSame(expected: $logger, actual: $store->logger);
		$this->assertSame(expected: $tracker, actual: $store->tracker);
	}//end testTheStoreKeepsItsCollaborators()

	/**
	 * Without a tracker the store reports no progress.
	 *
	 * @return void
	 */
	public function testTheTrackerIsOptional(): void {
		$this->assertNull(actual: $this->store()->tracker);
	}//end testTheTrackerIsOptional()

	/**
	 * The store's own reader reads a CSV source file into rows keyed by header.
	 *
	 * @return void
	 */
	public function testTheStoreReadsASourceFileWithItsOwnReader(): void {
		$path = tempnam(directory: sys_get_temp_dir(), prefix: 'ips');
		file_put_contents($path, "bsn,name\n123,Ada\n");

		try {
			$store = $this->store();
			$this->assertInstanceOf(expected: SourceRowReader::class, actual: $store->reader);
			$this->assertSame(expected: 'csv', actual: $store->reader->formatFromName(fileName: 'people.csv'));
			$rows = $store->reader->read(filePath: $path, format: 'csv');
			$this->assertSame(expected: [['row' => 2, 'data' => ['bsn' => 123, 'name' => 'Ada']]], actual: $rows);
		} finally {
			unlink($path);
		}
	}//end testTheStoreReadsASourceFileWithItsOwnReader()

	/**
	 * A store on mocked mappers and a null logger.
	 *
	 * @return ImportPreviewStore The store.
	 */
	private function store(): ImportPreviewStore {
		return new ImportPreviewStore(
			previewMapper: $this->createMock(originalClassName: ImportPreviewMapperInterface::class),
			rowMapper: $this->createMock(originalClassName: ImportPreviewRowMapperInterface::class),
			logger: new NullLogger()
		);
	}//end store()
}//end class
