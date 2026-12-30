<?php

/**
 * Refuses a write whose JSON body does not decode.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Nextcloud's request object drops a JSON body that does not decode without
 * saying so, so a stray trailing comma reached the save path as an object with
 * no properties at all. This reads the raw bytes once and answers 400 instead.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/malformed-json-body-refused/specs/objects-crud/spec.md#requirement-a-request-body-that-is-not-valid-json-is-refused
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The 400 for a JSON write body that does not decode, or null.
 *
 * @spec openspec/changes/malformed-json-body-refused/specs/objects-crud/spec.md#requirement-a-request-body-that-is-not-valid-json-is-refused
 */
class MalformedJsonBody {

	/**
	 * The message a client gets.
	 */
	public const MESSAGE = 'The request body is not valid JSON.';

	/**
	 * The body and the request it belongs to.
	 *
	 * @param IRequest       $request  The request.
	 * @param RawRequestBody $raw      Its raw body.
	 * @param int            $maxBytes The most bytes read; a longer body is left to the request object.
	 *
	 * @spec openspec/changes/malformed-json-body-refused/specs/objects-crud/spec.md#requirement-a-request-body-that-is-not-valid-json-is-refused
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly RawRequestBody $raw,
		private readonly int $maxBytes,
	) {
	}//end __construct()

	/**
	 * 400 when a POST, PUT or PATCH declares a JSON body that does not decode.
	 *
	 * An empty body is not malformed: it is the empty object it has always been.
	 * A body at the read limit is not judged, because its end was not read.
	 *
	 * @return JSONResponse|null The refusal, or null when the body is fine or not JSON.
	 *
	 * @spec openspec/changes/malformed-json-body-refused/specs/objects-crud/spec.md#requirement-a-request-body-that-is-not-valid-json-is-refused
	 */
	public function refusal(): ?JSONResponse {
		if ($this->isJsonWrite() === false) {
			return null;
		}

		$body = $this->raw->read(max: $this->maxBytes);
		if (trim($body) === '' || strlen($body) >= $this->maxBytes || json_validate($body) === true) {
			return null;
		}

		return new JSONResponse(
			data: ['error' => self::MESSAGE, 'detail' => json_last_error_msg()],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end refusal()

	/**
	 * Whether the request is a POST, PUT or PATCH that declares a JSON body.
	 *
	 * @return bool True for a JSON write.
	 *
	 * @spec openspec/changes/malformed-json-body-refused/specs/objects-crud/spec.md#requirement-a-request-body-that-is-not-valid-json-is-refused
	 */
	private function isJsonWrite(): bool {
		$method = strtolower((string)$this->request->getMethod());
		$type   = (string)$this->request->getHeader('Content-Type');

		return in_array($method, ['post', 'put', 'patch'], true) === true
			&& preg_match('/^application\/(?:[\w.+-]+\+)?json\b/i', $type) === 1;
	}//end isJsonWrite()
}//end class
