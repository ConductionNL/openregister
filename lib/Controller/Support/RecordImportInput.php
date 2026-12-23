<?php

/**
 * OpenRegister record import input
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use InvalidArgumentException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Reads the uploaded record file, the column decisions, the identifier and the progress key out of an import request.
 *
 * @spec openspec/specs/widget-record-import/spec.md
 */
final class RecordImportInput {

	/**
	 * The import request.
	 *
	 * @var IRequest
	 */
	private readonly IRequest $request;

	/**
	 * The reader, progress and session services.
	 *
	 * @var RecordImportControllerServices
	 */
	private readonly RecordImportControllerServices $services;

	/**
	 * Constructor.
	 *
	 * @param IRequest                       $request  The import request.
	 * @param RecordImportControllerServices $services The reader, progress and session services.
	 *
	 * @return void
	 */
	public function __construct(IRequest $request, RecordImportControllerServices $services) {
		$this->request  = $request;
		$this->services = $services;

	}//end __construct()

	/**
	 * The uploaded record file's temporary path and format, or a 400.
	 *
	 * @return array{path: string, format: string}|JSONResponse
	 */
	public function uploadedFile(): array|JSONResponse {
		$file = $this->request->getUploadedFile(key: 'file');
		if (self::isUsableUpload(file: $file) === false) {
			return self::refusal(message: 'Upload the record file as "file".', status: Http::STATUS_BAD_REQUEST);
		}

		try {
			$format = $this->services->reading->reader->formatOf(fileName: (string)($file['name'] ?? ''));
		} catch (InvalidArgumentException $notARecordFile) {
			return self::refusal(message: $notARecordFile->getMessage(), status: Http::STATUS_BAD_REQUEST);
		}

		return ['path' => $file['tmp_name'], 'format' => $format];
	}//end uploadedFile()

	/**
	 * Whether an uploaded-file entry arrived without error and has a temporary path.
	 *
	 * @param mixed $file The entry from the request.
	 *
	 * @return bool True when it can be read.
	 */
	private static function isUsableUpload(mixed $file): bool {
		return is_array($file) === true
			&& ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK
			&& is_string($file['tmp_name'] ?? null) === true
			&& $file['tmp_name'] !== '';
	}//end isUsableUpload()

	/**
	 * The user's column decisions, or null when they are not a column => property|null object.
	 *
	 * @return array<string, string|null>|null
	 */
	public function decisions(): ?array {
		$raw = $this->request->getParam(key: 'decisions', default: []);
		if (is_string($raw) === true) {
			$raw = json_decode($raw, true);
		}

		if (is_array($raw) === false) {
			return null;
		}

		return self::columnDecisions(raw: $raw);
	}//end decisions()

	/**
	 * The decoded decisions keyed by column, or null when a property is neither a string nor null.
	 *
	 * @param array $raw The decoded decisions.
	 *
	 * @return array<string, string|null>|null
	 */
	private static function columnDecisions(array $raw): ?array {
		$decisions = [];
		foreach ($raw as $column => $property) {
			if ($property !== null && is_string($property) === false) {
				return null;
			}

			$decisions[(string)$column] = $property;
		}

		return $decisions;
	}//end columnDecisions()

	/**
	 * The nominated identifying property; null (create only) when none or an empty one is sent.
	 *
	 * @return string|null
	 */
	public function identifier(): ?string {
		$identifier = $this->request->getParam(key: 'identifier');
		if (is_string($identifier) === false || trim($identifier) === '') {
			return null;
		}

		return trim($identifier);
	}//end identifier()

	/**
	 * The progress key of this import, or null when the request asked for no (valid) progress token.
	 *
	 * @return string|null
	 */
	public function progressKey(): ?string {
		$token = $this->request->getParam(key: 'progress');
		if (is_string($token) === false) {
			return null;
		}

		return $this->services->outcome->progress->key(userId: $this->userId(), token: $token);
	}//end progressKey()

	/**
	 * The signed-in user's id, or an empty string when there is none.
	 *
	 * @return string
	 */
	public function userId(): string {
		return (string)$this->services->userSession->getUser()?->getUID();
	}//end userId()

	/**
	 * A 400 refusal.
	 *
	 * @param string $message The message.
	 * @param int    $status  The HTTP status.
	 *
	 * @return JSONResponse
	 */
	private static function refusal(string $message, int $status): JSONResponse {
		return new JSONResponse(data: ['error' => $message], statusCode: $status);
	}//end refusal()
}//end class
