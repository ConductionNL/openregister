<?php

/**
 * The two app-data files of an upload token: its record and its bytes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

use OCP\Files\SimpleFS\ISimpleFolder;

/**
 * Read and delete one token's files in the store folder.
 *
 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
 */
final class FormUploadTokenFiles {

	/**
	 * Constructor.
	 *
	 * @param ISimpleFolder $folder The store folder.
	 */
	public function __construct(
		private readonly ISimpleFolder $folder,
	) {

	}//end __construct()

	/**
	 * A token's record, or null when the token is malformed, absent or unreadable.
	 *
	 * @param string $token The token.
	 *
	 * @return array{formId: string, property: string, name: string, type: string, size: int, expiresAt: int}|null The record.
	 *
	 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
	 */
	public function record(string $token): ?array {
		if (preg_match('/^[a-f0-9]{32}$/', $token) !== 1 || $this->holds(token: $token) === false) {
			return null;
		}

		return $this->recordOf(json: $this->folder->getFile($token . '.json')->getContent());
	}//end record()

	/**
	 * Delete a token's two files, whichever exist.
	 *
	 * @param string $token The token.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
	 */
	public function delete(string $token): void {
		foreach ([$token . '.bin', $token . '.json'] as $name) {
			if ($this->folder->fileExists($name) === true) {
				$this->folder->getFile($name)->delete();
			}
		}
	}//end delete()


	/**
	 * Whether the folder holds both files of a token: its record and its bytes.
	 *
	 * @param string $token The token.
	 *
	 * @return bool True when both exist.
	 */
	private function holds(string $token): bool {
		return $this->folder->fileExists($token . '.json') === true && $this->folder->fileExists($token . '.bin') === true;
	}//end holds()


	/**
	 * A stored record, typed, or null when it is not one.
	 *
	 * @param string $json The record file's content.
	 *
	 * @return array{formId: string, property: string, name: string, type: string, size: int, expiresAt: int}|null The record.
	 */
	private function recordOf(string $json): ?array {
		$meta = json_decode($json, true);
		if (is_array($meta) === false || is_int($meta['expiresAt'] ?? null) === false) {
			return null;
		}

		return [
			'formId' => (string)($meta['formId'] ?? ''),
			'property' => (string)($meta['property'] ?? ''),
			'name' => (string)($meta['name'] ?? 'upload'),
			'type' => (string)($meta['type'] ?? 'application/octet-stream'),
			'size' => (int)($meta['size'] ?? 0),
			'expiresAt' => $meta['expiresAt'],
		];
	}//end recordOf()
}//end class
