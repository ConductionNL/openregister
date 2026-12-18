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
 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-006
 */
final readonly class FolderManagementHandlerServices {
	/**
	 * Bundle the collaborators.
	 *
	 * @param IRootFolder                    $rootFolder         Root folder for file operations.
	 * @param MagicMapperInterface           $objectEntityMapper Mapper for object entities.
	 * @param RegisterMapperInterface        $registerMapper     Mapper for registers.
	 * @param IUserSession                   $userSession        User session for user context.
	 * @param IGroupManager                  $groupManager       Group manager for group operations.
	 * @param LoggerInterface                $logger             Logger for logging operations.
	 * @param IEventDispatcher               $eventDispatcher    Announces a refused folder bind (FolderAccessDeniedEvent).
	 * @param IUserMountCache                $mountCache         Mount cache, to recognise a folder OpenRegister manages.
	 * @param RegisterFolderRecordsInterface $folderRecorder     Records a register's folder id as bookkeeping.
	 *
	 * @SuppressWarnings(PHPMD.ExcessiveParameterList) A parameter bundle: one argument per collaborator.
	 */
	public function __construct(
		public IRootFolder $rootFolder,
		public MagicMapperInterface $objectEntityMapper,
		public RegisterMapperInterface $registerMapper,
		public IUserSession $userSession,
		public IGroupManager $groupManager,
		public LoggerInterface $logger,
		public IEventDispatcher $eventDispatcher,
		public IUserMountCache $mountCache,
		public RegisterFolderRecordsInterface $folderRecorder,
	) {
	}//end __construct()
}//end class
