<?php

/**
 * Portal Upload Constraints
 *
 * The upload checks of a portal task completion: the file count, a case
 * object to land on, each file's name and size, and the accepted types
 * (an exact media type, a `type/*` wildcard, or an extension). Each refusal
 * names the constraint it enforces.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Portal
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-portal-task/spec.md#requirement-an-upload-completion-lands-as-a-file-attachment-on-the-case-object
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Portal;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Exception\TaskValidationException;

/**
 * Checks a portal task's uploads against its `metadata.upload` constraints.
 *
 * @spec openspec/specs/flow-portal-task/spec.md#requirement-an-upload-completion-lands-as-a-file-attachment-on-the-case-object
 */
final class PortalUploadConstraints {

	/**
	 * Refuse a completion that violates the task's upload constraints,
	 * naming the constraint.
	 *
	 * @param Task $task The task, carrying `metadata.upload`.
	 * @param array<int, array<string, mixed>> $files The uploads.
	 *
	 * @return void
	 *
	 * @throws TaskValidationException On the first violated constraint.
	 *
	 * @spec openspec/specs/flow-portal-task/spec.md#requirement-an-upload-completion-lands-as-a-file-attachment-on-the-case-object
	 */
	public function assert(Task $task, array $files): void {
		$constraints = (array)(($task->getMetadata() ?? [])['upload'] ?? []);
		$this->assertFileSet(files: $files, constraints: $constraints);
		if ($files !== [] && trim((string)$task->getObjectUuid()) === '') {
			throw new TaskValidationException(message: 'This task is anchored to no case object, so a file has nowhere to land.');
		}

		$maxBytesLimit = $this->maxBytesOf(constraints: $constraints);
		$accepted = array_values(array_filter(array_map('strval', (array)($constraints['acceptedTypes'] ?? []))));
		foreach ($files as $file) {
			$this->assertFileAllowed(file: $file, maxBytes: $maxBytesLimit);
			$this->assertTypeAccepted(file: $file, accepted: $accepted);
		}
	}//end assert()

	/**
	 * Refuse a file set that breaks a count constraint: none sent while one
	 * is required, or more than the maximum.
	 *
	 * @param array<int, array<string, mixed>> $files       The uploads.
	 * @param array<string, mixed>             $constraints The task's `metadata.upload`.
	 *
	 * @return void
	 *
	 * @throws TaskValidationException On the violated constraint.
	 */
	private function assertFileSet(array $files, array $constraints): void {
		if (($constraints['required'] ?? false) === true && $files === []) {
			throw new TaskValidationException(message: 'This task requires at least one file (uploadRequired).');
		}

		$maxFiles = (int)($constraints['maxFiles'] ?? 1);
		if ($maxFiles > 0 && count($files) > $maxFiles) {
			throw new TaskValidationException(
				message: sprintf('At most %d file(s) are accepted (uploadMaxFiles); %d were sent.', $maxFiles, count($files))
			);
		}
	}//end assertFileSet()

	/**
	 * The per-file size limit in bytes; 0 when none is set or it is not numeric.
	 *
	 * @param array<string, mixed> $constraints The task's `metadata.upload`.
	 *
	 * @return int The limit.
	 */
	private function maxBytesOf(array $constraints): int {
		$maxBytes = ($constraints['maxSizeBytes'] ?? null);
		if (is_numeric($maxBytes) === true) {
			return (int)$maxBytes;
		}

		return 0;
	}//end maxBytesOf()

	/**
	 * Refuse ONE file that breaks a per-file constraint, naming it.
	 *
	 * The name and the size; the type is assertTypeAccepted()'s, asked next.
	 *
	 * @param array<string, mixed> $file     The upload.
	 * @param int                  $maxBytes The size limit; 0 for none.
	 *
	 * @return void
	 *
	 * @throws TaskValidationException On the violated constraint.
	 */
	private function assertFileAllowed(array $file, int $maxBytes): void {
		$name = trim((string)($file['name'] ?? ''));
		if ($name === '') {
			throw new TaskValidationException(message: 'Every uploaded file needs a name.');
		}

		$size = (int)($file['size'] ?? 0);
		if ($maxBytes > 0 && $size > $maxBytes) {
			throw new TaskValidationException(
				message: sprintf("File '%s' is %d bytes, larger than the %d byte limit (uploadMaxSizeMb).", $name, $size, $maxBytes)
			);
		}
	}//end assertFileAllowed()

	/**
	 * Refuse ONE file whose type the accepted-type list does not admit, naming it.
	 *
	 * @param array<string, mixed> $file     The upload, its name already checked.
	 * @param array<int, string>   $accepted The accepted types; empty for any.
	 *
	 * @return void
	 *
	 * @throws TaskValidationException When the type is not accepted.
	 */
	private function assertTypeAccepted(array $file, array $accepted): void {
		if ($accepted === [] || $this->typeAccepted(file: $file, accepted: $accepted) === true) {
			return;
		}

		$name = trim((string)($file['name'] ?? ''));
		$type = trim((string)($file['type'] ?? ''));
		throw new TaskValidationException(
			message: sprintf("File '%s' has type '%s', which is not one of %s (uploadAcceptedTypes).", $name, $type, implode(', ', $accepted))
		);
	}//end assertTypeAccepted()

	/**
	 * Whether a file matches the accepted-type list: an exact media type, a
	 * `type/*` wildcard, or an extension (`pdf` or `.pdf`).
	 *
	 * @param array<string, mixed> $file     The upload: its name and declared media type.
	 * @param array<int, string>   $accepted The accepted entries.
	 *
	 * @return bool True when at least one entry admits the file.
	 */
	private function typeAccepted(array $file, array $accepted): bool {
		$declared = [
			'type' => strtolower(trim((string)($file['type'] ?? ''))),
			'extension' => strtolower((string)pathinfo(trim((string)($file['name'] ?? '')), PATHINFO_EXTENSION)),
		];
		foreach ($accepted as $entry) {
			if ($this->entryAdmits(entry: strtolower(trim($entry)), declared: $declared) === true) {
				return true;
			}
		}

		return false;
	}//end typeAccepted()

	/**
	 * Whether ONE accepted entry admits a file: a media type (exact or
	 * `type/*`) when it holds a slash, an extension otherwise; a blank entry admits nothing.
	 *
	 * @param string                                  $entry    The accepted entry, lower-cased and trimmed.
	 * @param array{type: string, extension: string} $declared The file's media type and extension, lower-cased.
	 *
	 * @return bool True when the entry admits the file.
	 */
	private function entryAdmits(string $entry, array $declared): bool {
		if ($entry === '') {
			return false;
		}

		if (str_contains($entry, '/') === true) {
			return $this->mediaTypeMatches(entry: $entry, type: $declared['type']);
		}

		return ltrim($entry, '.') === $declared['extension'] && $declared['extension'] !== '';
	}//end entryAdmits()

	/**
	 * Whether an accepted media-type entry admits a declared type: exactly,
	 * or as a `type/*` wildcard.
	 *
	 * @param string $entry The accepted entry, lower-cased.
	 * @param string $type The declared media type, lower-cased.
	 *
	 * @return bool True when the entry admits the type.
	 */
	private function mediaTypeMatches(string $entry, string $type): bool {
		if ($entry === $type) {
			return true;
		}

		return str_ends_with($entry, '/*') === true && $type !== '' && str_starts_with($type, substr($entry, 0, -1)) === true;
	}//end mediaTypeMatches()
}//end class
