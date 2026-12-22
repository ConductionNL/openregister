<?php

/**
 * OpenRegister file settings reader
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
use OCA\OpenRegister\Service\File\MalwareScanGate;
use OCP\AppFramework\Http\JSONResponse;
use Throwable;

/**
 * Reads the file settings and adds the document store and the malware scan state to them.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class FileSettingsReader {
	/**
	 * Name where the settings come from.
	 *
	 * @param FileSettingsControllerServices $services The settings service, the logger, the document store and the malware scan state.
	 */
	public function __construct(private readonly FileSettingsControllerServices $services)
	{
	}//end __construct()

	/**
	 * The file settings, with `documentStore` and the malware scan state when they are available.
	 *
	 * @return JSONResponse 200 with the settings; 500 with the error.
	 *
	 * @spec openspec/specs/file-actions/spec.md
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
		} catch (Throwable $e) {
			$this->services->logger->warning(
				message: '[FileSettingsController] The document store cannot be described: {error}',
				context: ['error' => $e->getMessage()]
			);

			return null;
		}
	}//end describeDocumentStore()
}//end class
