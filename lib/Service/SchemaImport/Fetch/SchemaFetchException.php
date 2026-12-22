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
	 * Constructor.
	 *
	 * @param string $errorCode The error code (provider_unreachable, provider_auth_failed, unsafe_url, reference_not_found, document_too_large).
	 * @param int $httpStatus The HTTP status to answer with.
	 * @param string $message A sentence a person can act on.
	 * @param array<string, mixed> $detail The detail map.
	 * @param \Throwable|null $previous The cause.
	 */
	public function __construct(
		public readonly string $errorCode,
		public readonly int $httpStatus,
		string $message,
		public readonly array $detail = [],
		?\Throwable $previous = null,
	) {
		parent::__construct(message: $message, code: 0, previous: $previous);
	}//end __construct()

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
