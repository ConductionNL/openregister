<?php

/**
 * FileServiceState: the handlers and caches a FileService keeps.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/content-versioning/spec.md
 * @spec openspec/changes/retrofit-2026-05-24-annotate-openregister/tasks.md#task-29
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCA\OpenRegister\Service\Anonymisation\RedactionReviewGate;
use OCA\OpenRegister\Kernel\Contracts\DocumentProcessingHandlerInterface;
use OCA\OpenRegister\Files\Service\File\FileAuditHandlerInterface;
use OCA\OpenRegister\Files\Service\File\FileOwnershipHandlerInterface;
use OCA\OpenRegister\Files\Service\File\FileSharingHandlerInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ManagedFoldersInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\ShareLinkUrlInterface;
use OCA\OpenRegister\Kernel\Contracts\TaggingHandlerInterface;
use OCP\Files\IRootFolder;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * The handlers, the platform objects and the per-request cache that FileService keeps.
 *
 * They sit in a trait so the service class stays about its methods.
 *
 * @spec exclude Holds state only; no behaviour of its own.
 */
trait FileServiceState {

	/**
	 * Logger
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface $logger;

	/**
	 * REMOVED: Register mapper (unused, caused circular dependency)
	 *
	 * @var RegisterMapperInterface|null
	 */
	// Private ?RegisterMapper $registerMapper;.

	/**
	 * Root folder
	 *
	 * @var IRootFolder
	 */
	private IRootFolder $rootFolder;




	/**
	 * Builds share links for the host the visitor used
	 *
	 * @var ShareLinkUrlInterface
	 */
	private ShareLinkUrlInterface $shareUrls;


	/**
	 * User session
	 *
	 * @var IUserSession
	 */
	private IUserSession $userSession;

	/**
	 * File validation handler
	 *
	 * @var FileValidationHandler
	 */
	private FileValidationHandler $fileValidationHandler;

	/**
	 * Folder management handler
	 *
	 * @var ManagedFoldersInterface
	 */
	private ManagedFoldersInterface $folderManagementHandler;

	/**
	 * File ownership handler
	 *
	 * @var FileOwnershipHandlerInterface
	 */
	private FileOwnershipHandlerInterface $fileOwnershipHandler;

	/**
	 * File sharing handler
	 *
	 * @var FileSharingHandlerInterface
	 */
	private FileSharingHandlerInterface $fileSharingHandler;

	/**
	 * Create file handler (Single Responsibility: File creation)
	 *
	 * @var CreateFileHandler
	 */
	private CreateFileHandler $createFileHandler;

	/**
	 * Read file handler (Single Responsibility: File retrieval)
	 *
	 * @var ReadFileHandler
	 */
	private ReadFileHandler $readFileHandler;

	/**
	 * Update file handler (Single Responsibility: File modification)
	 *
	 * @var UpdateFileHandler
	 */
	private UpdateFileHandler $updateFileHandler;

	/**
	 * Delete file handler (Single Responsibility: File deletion)
	 *
	 * @var DeleteFileHandler
	 */
	private DeleteFileHandler $deleteFileHandler;

	/**
	 * Tagging handler (Single Responsibility: Tag management)
	 *
	 * @var TaggingHandlerInterface
	 */
	private TaggingHandlerInterface $taggingHandler;

	/**
	 * File formatting handler (Single Responsibility: File formatting and filtering)
	 *
	 * @var FileFormattingHandler
	 */
	private FileFormattingHandler $fileFormattingHandler;

	/**
	 * Document processing handler (Single Responsibility: Document manipulation and anonymization)
	 *
	 * @var DocumentProcessingHandlerInterface
	 */
	private DocumentProcessingHandlerInterface $documentProcessingHandler;

	/**
	 * Refuses anonymised output a person has not checked (REQ-RRS-002).
	 *
	 * @var RedactionReviewGate|null
	 */
	private ?RedactionReviewGate $reviewGate = null;

	/**
	 * File publishing handler (Single Responsibility: File publishing and ZIP archiving)
	 *
	 * @var FilePublishingHandler
	 */
	private FilePublishingHandler $filePublishingHandler;

	/**
	 * File lock handler (Single Responsibility: File locking and unlocking)
	 *
	 * @var FileLockHandler
	 */
	private FileLockHandler $fileLockHandler;

	/**
	 * File batch handler (Single Responsibility: Batch file operations)
	 *
	 * @var FileBatchHandler
	 */
	private FileBatchHandler $fileBatchHandler;

	/**
	 * File audit handler (Single Responsibility: Download audit logging)
	 *
	 * @var FileAuditHandlerInterface
	 */
	private FileAuditHandlerInterface $fileAuditHandler;

	/**
	 * Per-request memoization for the defense-in-depth folder-access
	 * re-validation done by `assertObjectFolderAccessible`.
	 *
	 * Keyed `"{uid}:{folderId}"` (or `"__no_user__:{folderId}"` when no
	 * acting user resolves). Only successful re-validations are cached;
	 * denials re-throw and re-check on retry. The cache lives for the
	 * lifetime of the FileService instance — i.e. one HTTP request — so
	 * bulk imports / cascade saves stop re-running
	 * `getUserFolder() + getById()` filesystem I/O on every iteration.
	 * PR #1431 concern.
	 *
	 * Access changes are not propagated mid-request anyway, so a cache
	 * hit here returns the same verdict the live check would.
	 *
	 * @var array<string, true>
	 */
	private array $folderAccessRevalidationCache = [];

	/**
	 * The handlers, by property name, that get this service through setFileService() as
	 * it is constructed, in order.
	 *
	 * @var array<int, string>
	 */
	private const HANDLERS_NEEDING_SERVICE = [
		'folderManagementHandler',
		'updateFileHandler',
		'createFileHandler',
		'readFileHandler',
		'fileFormattingHandler',
		'filePublishingHandler',
	];
}//end trait
