<?php

/**
 * Tests for FileLifecycleHandlers as the file actions' handler source.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Files\FilesRegistrar;
use OCA\OpenRegister\Files\Service\File\FileAuditHandlerInterface;
use OCA\OpenRegister\Service\File\FileBatchHandler;
use OCA\OpenRegister\Service\File\FileHistoryHandlers;
use OCA\OpenRegister\Service\File\FileLifecycleHandlers;
use OCA\OpenRegister\Service\File\FileLockHandler;
use OCA\OpenRegister\Service\File\FilePreviewHandler;
use OCA\OpenRegister\Service\File\FileVersioningHandler;
use OCA\OpenRegister\Service\FileActionHandlersInterface;
use OCA\OpenRegister\Service\FileService;
use PHPUnit\Framework\TestCase;

/**
 * The bundle hands out the batch, preview and versioning handlers it was built with.
 */
final class FileLifecycleHandlersTest extends TestCase {

	/**
	 * Each getter returns the handler wired into the bundle, not a copy or another handler.
	 *
	 * @return void
	 */
	public function testGettersReturnTheWiredHandlers(): void {
		$versioning = $this->createMock(FileVersioningHandler::class);
		$batch = $this->createMock(FileBatchHandler::class);
		$preview = $this->createMock(FilePreviewHandler::class);
		$handlers = new FileLifecycleHandlers(
			history: new FileHistoryHandlers(
				fileVerHandler: $versioning,
				fileLockHandler: $this->createMock(FileLockHandler::class),
				fileAuditHandler: $this->createMock(FileAuditHandlerInterface::class),
			),
			fileBatchHandler: $batch,
			filePreviewHandler: $preview,
		);

		$this->assertInstanceOf(FileActionHandlersInterface::class, $handlers);
		$this->assertSame($versioning, $handlers->getVersioningHandler());
		$this->assertSame($batch, $handlers->getBatchHandler());
		$this->assertSame($preview, $handlers->getPreviewHandler());
	}//end testGettersReturnTheWiredHandlers()

	/**
	 * The container resolves the interface to the bundle, so FilesController gets the same handlers FileService holds.
	 *
	 * @return void
	 */
	public function testInterfaceIsBoundToTheBundle(): void {
		$this->assertSame(FileLifecycleHandlers::class, FilesRegistrar::bindings()[FileActionHandlersInterface::class]);
	}//end testInterfaceIsBoundToTheBundle()

	/**
	 * FileService no longer hands these handlers out.
	 *
	 * @return void
	 */
	public function testFileServiceNoLongerExposesTheActionHandlers(): void {
		foreach (['getBatchHandler', 'getPreviewHandler', 'getVersioningHandler'] as $method) {
			$this->assertFalse(method_exists(FileService::class, $method), $method);
		}
	}//end testFileServiceNoLongerExposesTheActionHandlers()
}//end class
