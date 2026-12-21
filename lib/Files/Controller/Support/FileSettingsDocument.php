<?php

/**
 * OpenRegister file settings document
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Files\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Controller\Support;

use Exception;
use OCA\OpenRegister\Exception\ConfidenceThresholdOutOfRangeException;
use OCA\OpenRegister\Exception\PersonRegisterPurposeMissingException;
use OCA\OpenRegister\Exception\UnknownMaskFormException;
use OCA\OpenRegister\Exception\UnknownPatternSetException;
use OCA\OpenRegister\Exception\UploadPartSizeOutOfRangeException;
use OCA\OpenRegister\Service\File\MalwareScanGate;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Reads and writes the file management settings: the stored settings plus
 * where the documents live and whether uploads can be scanned for malware.
 *
 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2
 */
final class FileSettingsDocument {
	/**
	 * Constructor.
	 *
	 * @param FileSettingsControllerServices $services The settings service, the logger, the document store and the malware scan state.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2
	 */
	public function __construct(
		private readonly FileSettingsControllerServices $services,
	) {
	}//end __construct()

	/**
	 * The file settings, with `documentStore` and the malware scan state when known.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2
	 */
	public function read(): JSONResponse {
		try {
			$data = $this->services->settingsService->getFileSettingsOnly();
			if ($this->services->documentStore !== null) {
				$data['documentStore'] = $this->describeDocumentStore();
			}

			if ($this->services->malwareScanState !== null) {
				// Whether uploads can be scanned for malware (upload-malware-scan REQ-UMS-001).
				$data[MalwareScanGate::METADATA_KEY] = $this->services->malwareScanState->state();
			}

			return new JSONResponse(data: $data);
		} catch (Exception $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 500);
		}
	}//end read()

	/**
	 * Where the documents live, or null when the storage cannot be read.
	 *
	 * A store that cannot be described does not keep the rest of the file
	 * settings from loading; the reason is logged.
	 *
	 * @return array<string, mixed>|null The description, or null.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function describeDocumentStore(): ?array {
		try {
			return $this->services->documentStore?->describe();
		} catch (\Throwable $e) {
			$this->services->logger->warning(
				message: '[FileSettingsController] The document store cannot be described: {error}',
				context: ['error' => $e->getMessage()]
			);

			return null;
		}
	}//end describeDocumentStore()

	/**
	 * Store the posted file settings; 400 for a rejected value, 500 otherwise.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2
	 */
	public function update(array $params): JSONResponse {
		try {
			$data = self::withSelectedIds(data: $params);

			return self::updatedResponse(result: $this->services->settingsService->updateFileSettingsOnly($data));
		} catch (ConfidenceThresholdOutOfRangeException | UnknownPatternSetException | UnknownMaskFormException
			| UploadPartSizeOutOfRangeException | PersonRegisterPurposeMissingException $e
		) {
			// A rejected setting value: the client's mistake.
			return new JSONResponse(data: ['success' => false, 'error' => $e->getMessage()], statusCode: 400);
		} catch (Exception $e) {
			return new JSONResponse(data: ['success' => false, 'error' => $e->getMessage()], statusCode: 500);
		}//end try
	}//end update()

	/**
	 * The answer to a successful settings update.
	 *
	 * @param array $result The saved file settings.
	 *
	 * @return JSONResponse The answer.
	 */
	private static function updatedResponse(array $result): JSONResponse {
		return new JSONResponse(
			data: [
				'success' => true,
				'message' => 'File settings updated successfully',
				'data' => $result,
			]
		);
	}//end updatedResponse()

	/**
	 * The request data with `provider` and `chunkingStrategy` reduced to the id of the object the frontend sent.
	 *
	 * @param array<string, mixed> $data The request parameters.
	 *
	 * @return array<string, mixed> The data to save.
	 */
	private static function withSelectedIds(array $data): array {
		foreach (['provider', 'chunkingStrategy'] as $key) {
			if (($data[$key] ?? null) !== null && is_array($data[$key]) === true) {
				$data[$key] = $data[$key]['id'] ?? null;
			}
		}

		return $data;
	}//end withSelectedIds()
}//end class
