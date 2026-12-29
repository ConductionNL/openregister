<?php

/**
 * FileAuditHandler
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use DateTime;
use Exception;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\RetainedAuditRowInterface;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Handles file download audit logging.
 *
 * Creates audit trail entries for all file downloads (authenticated and anonymous),
 * tracks download counts, and logs bulk downloads.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 * @version  1.0.0
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-download-with-access-logging
 */
class FileAuditHandler implements FileAuditHandlerInterface {

	/**
	 * The actions a public caller makes: without a session they are `anonymous`, every other one is `System`.
	 *
	 * @var array<int, string>
	 */
	private const PUBLIC_ACTIONS = ['file.downloaded', 'file.bulk_downloaded'];

	/**
	 * Constructor for FileAuditHandler.
	 *
	 * @param RetainedAuditRowInterface $auditTrailMapper Core's audit-row port: retention expiry and insert.
	 * @param IUserSession $userSession User session for current user context.
	 * @param IRequest $request Request object for IP and user-agent.
	 * @param LoggerInterface $logger Logger for logging operations.
	 */
	public function __construct(
		private readonly RetainedAuditRowInterface $auditTrailMapper,
		private readonly IUserSession $userSession,
		private readonly IRequest $request,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Log a bulk download event (ZIP archive) as a SINGLE audit-trail row.
	 *
	 * One audit row per ZIP — not one per included file — to match the
	 * file-actions spec requirement that bulk download is recorded as a
	 * single auditable event. The fileIds + fileNames array is captured
	 * in the `changed` payload so consumers can reconstruct the contents
	 * of the archive.
	 *
	 * @param ObjectEntity        $object  The parent object whose files were zipped.
	 * @param BulkDownloadArchive $archive The file ids, file names, ZIP name and byte total of the archive.
	 *
	 * @return AuditTrail|null The persisted audit row, or null on failure.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-audit-trail-immutable/tasks.md#task-4
	 */
	#[\Override]
	public function logBulkDownload(ObjectEntity $object, BulkDownloadArchive $archive): ?AuditTrail {
		try {
			return $this->persistRow(auditTrail: $this->bulkDownloadRow(object: $object, archive: $archive), object: $object);
		} catch (Exception $e) {
			$this->logger->warning(
				message: '[FileAuditHandler] Failed to log bulk download: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return null;
		}//end try
	}//end logBulkDownload()

	/**
	 * The bulk-download audit row, attributed to the session user or, without one,
	 * to the anonymous caller as a single download is.
	 *
	 * @param ObjectEntity        $object  The parent object whose files were zipped.
	 * @param BulkDownloadArchive $archive The file ids, file names, ZIP name and byte total of the archive.
	 *
	 * @return AuditTrail The unsaved row.
	 */
	private function bulkDownloadRow(ObjectEntity $object, BulkDownloadArchive $archive): AuditTrail {
		$auditTrail = $this->newAuditRow(object: $object, action: 'file.bulk_downloaded');
		$auditTrail->setChanged(
			$this->attribute(auditTrail: $auditTrail, data: $this->bulkDownloadChanges(archive: $archive), action: 'file.bulk_downloaded')
		);

		return $auditTrail;
	}//end bulkDownloadRow()

	/**
	 * The archive's contents as the row's `changed` payload, so consumers can
	 * reconstruct what was in the ZIP.
	 *
	 * @param BulkDownloadArchive $archive The file ids, file names, ZIP name and byte total of the archive.
	 *
	 * @return array<string, mixed> The payload.
	 */
	private function bulkDownloadChanges(BulkDownloadArchive $archive): array {
		return [
			'fileIds' => array_values($archive->fileIds),
			'fileNames' => array_values($archive->fileNames),
			'fileCount' => count($archive->fileIds),
			'zipName' => $archive->zipName,
			'totalBytes' => $archive->totalBytes,
		];
	}//end bulkDownloadChanges()

	/**
	 * Log a file-action audit trail entry tied to the parent object.
	 *
	 * Creates an `AuditTrail` row whose `action` field is the namespaced
	 * file event (e.g. `file.renamed`, `file.locked`, `file.version_restored`)
	 * and whose `changed` payload carries action-specific metadata.
	 *
	 * The audit row is keyed off the parent ObjectEntity (object/objectUuid/
	 * register/schema columns) so file events surface in the same audit
	 * timeline as object updates -- this matches how the existing
	 * `createAuditTrail` flow stamps rows.
	 *
	 * Without a signed-in user, a public download is recorded as `anonymous`
	 * with its address and user-agent, and any other action as `System`: a
	 * background job that runs inside a web request (AJAX or webcron mode)
	 * is not a visitor.
	 *
	 * Failures are swallowed and logged: audit logging must never break
	 * the underlying file operation.
	 *
	 * @param ObjectEntity $object The parent object the file belongs to.
	 * @param int $fileId The file ID the action targeted.
	 * @param string $action The namespaced action (e.g. 'file.renamed').
	 * @param array $data Action-specific metadata (newName, targetUuid, etc.).
	 *
	 * @return AuditTrail|null The persisted audit row, or null on failure.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-audit-trail-immutable/tasks.md#task-4
	 */
	#[\Override]
	public function logFileAction(ObjectEntity $object, int $fileId, string $action, array $data=[]): ?AuditTrail {
		try {
			$auditTrail = $this->newAuditRow(object: $object, action: $action);
			$auditTrail->setChanged(['fileId' => $fileId, 'data' => $this->attribute(auditTrail: $auditTrail, data: $data, action: $action)]);

			return $this->persistRow(auditTrail: $auditTrail, object: $object);
		} catch (Exception $e) {
			// Audit logging should never break the file operation.
			$this->logger->warning(
				message: '[FileAuditHandler] Failed to log file action ' . $action . ': ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return null;
		}//end try

	}//end logFileAction()

	/**
	 * Attribute the row to the signed-in user, or else to the caller without a session.
	 *
	 * @param AuditTrail           $auditTrail The row to attribute.
	 * @param array<string, mixed> $data       The action's metadata.
	 * @param string               $action     The namespaced action (e.g. 'file.downloaded').
	 *
	 * @return array<string, mixed> The metadata, with an anonymous caller's address and user-agent added.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-download-with-access-logging
	 */
	private function attribute(AuditTrail $auditTrail, array $data, string $action): array {
		if ($this->stampSessionUser(auditTrail: $auditTrail) === true) {
			return $data;
		}

		if (in_array($action, self::PUBLIC_ACTIONS, true) === false) {
			$this->stampSystem(auditTrail: $auditTrail);

			return $data;
		}

		return $this->stampWithoutSession(auditTrail: $auditTrail, data: $data);
	}//end attribute()

	/**
	 * Attribute a row that has no signed-in user.
	 *
	 * A web request without a session is an anonymous caller: the row says
	 * `anonymous` and its data gains the caller's address and user-agent, so
	 * the trail can say who saw a public file. Without a remote address there
	 * is no web caller (a background job or the command line), and the row
	 * says `System` as before.
	 *
	 * @param AuditTrail           $auditTrail The row to attribute.
	 * @param array<string, mixed> $data       The action's metadata.
	 *
	 * @return array<string, mixed> The metadata, with the caller's address and user-agent for an anonymous caller.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-download-with-access-logging
	 */
	private function stampWithoutSession(AuditTrail $auditTrail, array $data): array {
		$remote = $this->request->getRemoteAddress();
		if ($remote === '') {
			$this->stampSystem(auditTrail: $auditTrail);

			return $data;
		}

		$auditTrail->setUser('anonymous');
		$auditTrail->setUserName('anonymous');
		$auditTrail->setIpAddress($remote);
		$data['remoteAddress'] = $remote;
		$data['userAgent'] = $this->request->getHeader('User-Agent');

		return $data;
	}//end stampWithoutSession()

	/**
	 * Attribute a row to the system: a background job or the command line.
	 *
	 * @param AuditTrail $auditTrail The row.
	 *
	 * @return void
	 */
	private function stampSystem(AuditTrail $auditTrail): void {
		$auditTrail->setUser('System');
		$auditTrail->setUserName('System');
	}//end stampSystem()

	/**
	 * A new audit row keyed off the parent object, carrying the action.
	 *
	 * @param ObjectEntity $object The parent object the file belongs to.
	 * @param string       $action The namespaced action (e.g. 'file.renamed').
	 *
	 * @return AuditTrail The unsaved row.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess)
	 */
	private function newAuditRow(ObjectEntity $object, string $action): AuditTrail {
		$auditTrail = new AuditTrail();
		$auditTrail->setUuid((string)Uuid::v4());
		$auditTrail->setObject($object->getId());
		$auditTrail->setObjectUuid($object->getUuid());
		$auditTrail->stampObjectScope(register: $object->getRegister(), schema: $object->getSchema());
		$auditTrail->setAction($action);

		return $auditTrail;
	}//end newAuditRow()

	/**
	 * Attribute the row to the signed-in user, when there is one.
	 *
	 * @param AuditTrail $auditTrail The row to attribute.
	 *
	 * @return bool Whether a signed-in user was found; the caller attributes the row otherwise.
	 */
	private function stampSessionUser(AuditTrail $auditTrail): bool {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return false;
		}

		$auditTrail->setUser($user->getUID());
		$auditTrail->setUserName($user->getDisplayName());

		return true;
	}//end stampSessionUser()

	/**
	 * Stamp the creation time, retention expiry and size, and insert the row.
	 *
	 * @param AuditTrail   $auditTrail The row to persist.
	 * @param ObjectEntity $object     The parent object whose retention the row follows.
	 *
	 * @return AuditTrail The persisted row.
	 */
	private function persistRow(AuditTrail $auditTrail, ObjectEntity $object): AuditTrail {
		$auditTrail->setCreated(new DateTime());
		// Expiry follows the record's retention, not a flat 30 days (or#4101).
		$this->auditTrailMapper->applyRetentionExpiry(auditTrail: $auditTrail, objectEntity: $object);
		// Minimum default size from AuditTrailMapper::createAuditTrail.
		$auditTrail->setSize(14);

		return $this->auditTrailMapper->insert($auditTrail);
	}//end persistRow()

}//end class
