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
 * Each bundle is kept as given, and each collaborator is reached through its own bundle, none swapped.
 *
 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-006
 */
class FolderManagementHandlerServicesTest extends TestCase {
	/**
	 * Every bundle lands on its own property and keeps the collaborators it was given.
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

		$tree     = new FolderTree(rootFolder: $root, mountCache: $mounts);
		$records  = new FolderRecordMappers(objectEntityMapper: $objects, registerMapper: $regs, folderRecorder: $recorder);
		$caller   = new FolderCaller(userSession: $session, groupManager: $groups);
		$signals  = new FolderSignals(logger: $logger, eventDispatcher: $events);
		$services = new FolderManagementHandlerServices(tree: $tree, records: $records, caller: $caller, signals: $signals);

		self::assertSame($tree, $services->tree);
		self::assertSame($records, $services->records);
		self::assertSame($caller, $services->caller);
		self::assertSame($signals, $services->signals);
		self::assertSame($root, $services->tree->rootFolder);
		self::assertSame($mounts, $services->tree->mountCache);
		self::assertSame($objects, $services->records->objectEntityMapper);
		self::assertSame($regs, $services->records->registerMapper);
		self::assertSame($recorder, $services->records->folderRecorder);
		self::assertSame($session, $services->caller->userSession);
		self::assertSame($groups, $services->caller->groupManager);
		self::assertSame($logger, $services->signals->logger);
		self::assertSame($events, $services->signals->eventDispatcher);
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
