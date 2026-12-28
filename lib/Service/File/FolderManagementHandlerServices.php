<?php

/**
 * The collaborators FolderManagementHandler needs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterFolderRecordsInterface;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\Config\IUserMountCache;
use OCP\Files\IRootFolder;
use OCP\IGroupManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * The required collaborators of FolderManagementHandler, as one readonly bundle.
 *
 * It takes them as four smaller bundles (the file tree, the record mappers, the caller and the
 * signals) and exposes each collaborator under its own name, so the handler and its helpers
 * read them as before.
 *
 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-006
 */
final readonly class FolderManagementHandlerServices {
	/**
	 * Root folder for file operations.
	 *
	 * @var IRootFolder
	 */
	public IRootFolder $rootFolder;

	/**
	 * Mapper for object entities.
	 *
	 * @var MagicMapperInterface
	 */
	public MagicMapperInterface $objectEntityMapper;

	/**
	 * Mapper for registers.
	 *
	 * @var RegisterMapperInterface
	 */
	public RegisterMapperInterface $registerMapper;

	/**
	 * User session for user context.
	 *
	 * @var IUserSession
	 */
	public IUserSession $userSession;

	/**
	 * Group manager for group operations.
	 *
	 * @var IGroupManager
	 */
	public IGroupManager $groupManager;

	/**
	 * Logger for logging operations.
	 *
	 * @var LoggerInterface
	 */
	public LoggerInterface $logger;

	/**
	 * Announces a refused folder bind (FolderAccessDeniedEvent).
	 *
	 * @var IEventDispatcher
	 */
	public IEventDispatcher $eventDispatcher;

	/**
	 * Mount cache, to recognise a folder OpenRegister manages.
	 *
	 * @var IUserMountCache
	 */
	public IUserMountCache $mountCache;

	/**
	 * Records a register's folder id as bookkeeping.
	 *
	 * @var RegisterFolderRecordsInterface
	 */
	public RegisterFolderRecordsInterface $folderRecorder;

	/**
	 * Bundle the collaborators.
	 *
	 * @param FolderTree          $tree    The root folder and the mount cache.
	 * @param FolderRecordMappers $records The object and register mappers and the folder recorder.
	 * @param FolderCaller        $caller  The user session and the group manager.
	 * @param FolderSignals       $signals The logger and the event dispatcher.
	 */
	public function __construct(
		FolderTree $tree,
		FolderRecordMappers $records,
		FolderCaller $caller,
		FolderSignals $signals,
	) {
		$this->rootFolder         = $tree->rootFolder;
		$this->mountCache         = $tree->mountCache;
		$this->objectEntityMapper = $records->objectEntityMapper;
		$this->registerMapper     = $records->registerMapper;
		$this->folderRecorder     = $records->folderRecorder;
		$this->userSession        = $caller->userSession;
		$this->groupManager       = $caller->groupManager;
		$this->logger             = $signals->logger;
		$this->eventDispatcher    = $signals->eventDispatcher;
	}//end __construct()
}//end class
