<?php

/**
 * Tests for FolderManagementHandlerServices and its four bundles.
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
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterFolderRecordsInterface;
use OCA\OpenRegister\Service\File\FolderCaller;
use OCA\OpenRegister\Service\File\FolderManagementHandlerServices;
use OCA\OpenRegister\Service\File\FolderRecordMappers;
use OCA\OpenRegister\Service\File\FolderSignals;
use OCA\OpenRegister\Service\File\FolderTree;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\Config\IUserMountCache;
use OCP\Files\IRootFolder;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Each collaborator taken from a bundle is exposed under its own name, and none is swapped.
 *
 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-006
 */
class FolderManagementHandlerServicesTest extends TestCase {
	/**
	 * Every collaborator lands on the property of its own name.
	 *
	 * @return void
	 */
	public function testEachCollaboratorComesFromItsBundle(): void {
		$root     = $this->createMock(IRootFolder::class);
		$mounts   = $this->createMock(IUserMountCache::class);
		$objects  = $this->createMock(MagicMapperInterface::class);
		$regs     = $this->createMock(RegisterMapperInterface::class);
		$recorder = $this->createMock(RegisterFolderRecordsInterface::class);
		$session  = $this->createMock(IUserSession::class);
		$groups   = $this->createMock(IGroupManager::class);
		$logger   = $this->createMock(LoggerInterface::class);
		$events   = $this->createMock(IEventDispatcher::class);

		$services = new FolderManagementHandlerServices(
			tree: new FolderTree($root, $mounts),
			records: new FolderRecordMappers($objects, $regs, $recorder),
			caller: new FolderCaller($session, $groups),
			signals: new FolderSignals($logger, $events)
		);

		self::assertSame($root, $services->rootFolder);
		self::assertSame($mounts, $services->mountCache);
		self::assertSame($objects, $services->objectEntityMapper);
		self::assertSame($regs, $services->registerMapper);
		self::assertSame($recorder, $services->folderRecorder);
		self::assertSame($session, $services->userSession);
		self::assertSame($groups, $services->groupManager);
		self::assertSame($logger, $services->logger);
		self::assertSame($events, $services->eventDispatcher);
	}//end testEachCollaboratorComesFromItsBundle()

	/**
	 * The bundles keep what they were given.
	 *
	 * @return void
	 */
	public function testBundlesKeepTheirCollaborators(): void {
		$root   = $this->createMock(IRootFolder::class);
		$mounts = $this->createMock(IUserMountCache::class);
		$tree   = new FolderTree($root, $mounts);
		self::assertSame($root, $tree->rootFolder);
		self::assertSame($mounts, $tree->mountCache);

		$session = $this->createMock(IUserSession::class);
		$groups  = $this->createMock(IGroupManager::class);
		$caller  = new FolderCaller($session, $groups);
		self::assertSame($session, $caller->userSession);
		self::assertSame($groups, $caller->groupManager);

		$logger  = $this->createMock(LoggerInterface::class);
		$events  = $this->createMock(IEventDispatcher::class);
		$signals = new FolderSignals($logger, $events);
		self::assertSame($logger, $signals->logger);
		self::assertSame($events, $signals->eventDispatcher);
	}//end testBundlesKeepTheirCollaborators()
}//end class
