<?php

/**
 * FileLockFields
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

namespace OCA\OpenRegister\Service\File;

use OCP\Files\Lock\ILockManager;
use OCP\Files\Node;
use OCP\Lock\LockedException;
use Psr\Log\LoggerInterface;

/**
 * The lock side of a formatted file: the `locked` flag and lock envelope for
 * authenticated callers, and the minimal stub a listing shows for a file that
 * is locked while it is read. FileFormattingHandler uses it.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class FileLockFields {

	/**
	 * Builds the lock envelope shown to authenticated callers.
	 *
	 * @var FileLockEnvelope
	 */
	private readonly FileLockEnvelope $lockEnvelope;

	/**
	 * Constructor.
	 *
	 * @param ILockManager    $lockManager Lock manager for reading file lock state.
	 * @param LoggerInterface $logger      Logs a stub entry.
	 */
	public function __construct(ILockManager $lockManager, private readonly LoggerInterface $logger) {
		$this->lockEnvelope = new FileLockEnvelope(lockManager: $lockManager, logger: $logger);
	}//end __construct()

	/**
	 * One file formatted, or its stub when it raised LockedException.
	 *
	 * @param Node     $file            The file node.
	 * @param bool     $isAuthenticated Whether the request has a user session.
	 * @param callable $format          Formats the file; may raise LockedException.
	 *
	 * @return array<string, mixed> The formatted file or its stub.
	 */
	public function formatOrStub(Node $file, bool $isAuthenticated, callable $format): array {
		try {
			return $format();
		} catch (LockedException $lockedException) {
			$stub = $this->buildLockedStubEntry(file: $file, isAuthenticated: $isAuthenticated);
			$this->logLockedStub(stub: $stub, reason: $lockedException->getMessage());
			return $stub;
		}
	}//end formatOrStub()

	/**
	 * Add the `locked` flag and, when there is one, the lock envelope.
	 *
	 * Only called for authenticated callers.
	 *
	 * @param int                  $fileId   The file id.
	 * @param array<string, mixed> $metadata The metadata so far.
	 *
	 * @return array<string, mixed> The metadata with the lock fields.
	 */
	public function withLock(int $fileId, array $metadata): array {
		$lockEnvelope = $this->lockEnvelope->forFile(fileId: $fileId);
		$metadata['locked'] = $lockEnvelope !== null;
		if ($lockEnvelope !== null) {
			$metadata['lock'] = $lockEnvelope;
		}

		return $metadata;
	}//end withLock()

	/**
	 * Build a minimal stub entry for a file that raised `LockedException`
	 * during formatting.
	 *
	 * For authenticated callers the stub carries the standard `locked`/`lock`
	 * fields populated with best-effort lock metadata; for anonymous callers
	 * it omits both fields entirely so the authentication gate is honoured
	 * even on the error path. See design.md Decisions 3 and 6.
	 *
	 * @param Node $file            The file node that failed to format.
	 * @param bool $isAuthenticated Whether the request has a user session.
	 *
	 * @return array<string, mixed>
	 */
	private function buildLockedStubEntry(Node $file, bool $isAuthenticated): array {
		$stub = ['id' => (int)$file->getId(), 'title' => $file->getName(), 'error' => 'locked'];
		if ($isAuthenticated === false) {
			return $stub;
		}

		return $this->withStubLock(stub: $stub, lock: $this->lockEnvelope->forFile(fileId: (int)$file->getId()));
	}//end buildLockedStubEntry()

	/**
	 * The stub's `locked` flag and, when one was found, its lock envelope.
	 *
	 * Only called for authenticated callers.
	 *
	 * @param array<string, mixed>      $stub The stub.
	 * @param array<string, mixed>|null $lock The best-effort lock envelope.
	 *
	 * @return array<string, mixed> The stub with its lock fields.
	 */
	private function withStubLock(array $stub, ?array $lock): array {
		$stub['locked'] = true;
		if ($lock !== null) {
			$stub['lock'] = $lock;
		}

		return $stub;
	}//end withStubLock()

	/**
	 * Log that a locked file is listed as a stub.
	 *
	 * @param array<string, mixed> $stub   The stub entry, with its best-effort lock envelope when one was found.
	 * @param string               $reason The LockedException message.
	 *
	 * @return void
	 */
	private function logLockedStub(array $stub, string $reason): void {
		$fileId = $stub['id'];
		$name = $stub['title'];
		$lock = ($stub['lock'] ?? null);
		$this->logger->info(
			message: "[FileFormattingHandler] formatFiles: file {$name} (ID: {$fileId}) is locked, emitting stub entry",
			context: [
				'file' => __FILE__, 'line' => __LINE__, 'app' => 'openregister',
				'fileId' => $fileId, 'name' => $name,
				'lockType' => $lock['type'] ?? null,
				'lockOwner' => $lock['owner'] ?? null,
				'reason' => $reason,
			]
		);
	}//end logLockedStub()
}//end class
