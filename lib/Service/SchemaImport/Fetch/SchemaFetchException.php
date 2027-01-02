<?php

/**
 * OpenRegister Schema Import — a fetch failure in the error model of
 * design.md section 3.4: a code, an HTTP status, a sentence a person can
 * act on and a detail map. Never the upstream body, never a credential.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Fetch
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport\Fetch;

use RuntimeException;

/**
 * A typed schema fetch failure.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
class SchemaFetchException extends RuntimeException {

	/**
	 * Optional record keys and their defaults.
	 *
	 * @var array<string, mixed>
	 */
	private const DEFAULTS = ['detail' => [], 'previous' => null];

	/**
	 * The error code (provider_unreachable, provider_auth_failed, unsafe_url, reference_not_found, not_a_schema, document_too_large).
	 *
	 * @var string
	 */
	public readonly string $errorCode;

	/**
	 * The HTTP status to answer with.
	 *
	 * @var int
	 */
	public readonly int $httpStatus;

	/**
	 * The detail map.
	 *
	 * @var array<string, mixed>
	 */
	public readonly array $detail;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $record The fields by name: errorCode, httpStatus, message, detail, previous (detail, previous optional).
	 */
	public function __construct(array $record) {
		$record = $record + self::DEFAULTS;
		$this->errorCode = $record['errorCode'];
		$this->httpStatus = $record['httpStatus'];
		$this->detail = $record['detail'];
		parent::__construct(message: $record['message'], code: 0, previous: $record['previous']);
	
	}//end __construct()

	/**
	 * The 422 refusal for a document that is not in the importer's dialect.
	 *
	 * @param string $message The reason, naming the expected format.
	 * @param string $url     The document URL.
	 *
	 * @return self The `unsupported_format` error.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public static function unsupportedFormat(string $message, string $url): self {
		return new self(
			record: [
				'errorCode' => 'unsupported_format',
				'httpStatus' => 422,
				'message' => $message,
				'detail' => ['url' => $url],
			]
		);
	}//end unsupportedFormat()

	/**
	 * The 400 refusal for a reference that names a folder, not a schema file.
	 *
	 * @param string $reference The reference the caller sent.
	 *
	 * @return self The `not_a_schema` error.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
	 */
	public static function notASchema(string $reference): self {
		return new self(
			record: [
				'errorCode' => 'not_a_schema',
				'httpStatus' => 400,
				'message' => 'This is a folder. Pick a schema inside it.',
				'detail' => ['reference' => $reference],
			]
		);
	}//end notASchema()

	/**
	 * The error-model body.
	 *
	 * @return array{error: string, message: string, detail: array<string, mixed>} The body.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public function toArray(): array {
		return ['error' => $this->errorCode, 'message' => $this->getMessage(), 'detail' => $this->detail];
	}//end toArray()

}//end class
