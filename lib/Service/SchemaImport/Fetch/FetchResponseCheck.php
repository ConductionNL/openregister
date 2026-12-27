<?php

/**
 * OpenRegister Schema Import — maps a schema fetch response to the error
 * model of design.md section 3.4. Never echoes the upstream body.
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

use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;

/**
 * Refuses a non-2xx or oversized response with a typed failure.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
class FetchResponseCheck {

	/**
	 * The refusal of a 404 or 410: [error code, answer status, message].
	 *
	 * @var array{0: string, 1: int, 2: string}
	 */
	private const NOT_FOUND = ['reference_not_found', 404, 'The schema provider has no document at this address.'];

	/**
	 * The refusal of a body over the cap.
	 *
	 * @var array{0: string, 1: int, 2: string}
	 */
	private const TOO_LARGE = ['document_too_large', 422, 'The document is larger than 8 MiB and cannot be imported.'];

	/**
	 * The refusal of a GitHub rate limit.
	 *
	 * @var array{0: string, 1: int, 2: string}
	 */
	private const RATE_LIMITED = [
		'provider_unreachable',
		502,
		'GitHub rate limit reached. An administrator can store a GitHub token in the settings to raise the limit.',
	];

	/**
	 * The refusal of a 401 or 403.
	 *
	 * @var array{0: string, 1: int, 2: string}
	 */
	private const AUTH_FAILED = [
		'provider_auth_failed',
		502,
		'The schema provider refused the request. Ask your administrator to check its credential.',
	];

	/**
	 * Map a non-2xx response to the error model; never echo the body.
	 *
	 * @param SchemaProvider $provider The provider.
	 * @param FetchResponse $response The response, naming the URL that answered.
	 *
	 * @return void
	 *
	 * @throws SchemaFetchException For every non-2xx status or a body over the cap.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public function assertSuccess(SchemaProvider $provider, FetchResponse $response): void {
		$this->assertAuthorised(provider: $provider, response: $response);
		$refusal = $this->refusal(response: $response);
		if ($refusal !== []) {
			throw $this->failure(refusal: $refusal, detail: ['url' => $response->url, 'status' => $response->status]);
		}

		if (strlen($response->body) > SchemaDocumentFetcher::MAX_BYTES) {
			throw $this->failure(refusal: self::TOO_LARGE, detail: ['url' => $response->url]);
		}
	}//end assertSuccess()

	/**
	 * The refusal for a 404/410 or another non-2xx status, or [] for a 2xx.
	 *
	 * @param FetchResponse $response The response.
	 *
	 * @return array{0: string, 1: int, 2: string}|array{} Error code, answer status and message.
	 */
	private function refusal(FetchResponse $response): array {
		if (in_array($response->status, [404, 410], true) === true) {
			return self::NOT_FOUND;
		}

		if ($response->status < 200 || $response->status >= 300) {
			return ['provider_unreachable', 502, 'The schema provider answered with an error. Try again later.'];
		}

		return [];
	}//end refusal()

	/**
	 * Refuse a rate-limited or unauthorised response.
	 *
	 * @param SchemaProvider $provider The provider.
	 * @param FetchResponse $response The response.
	 *
	 * @return void
	 *
	 * @throws SchemaFetchException provider_unreachable (rate limit) or provider_auth_failed.
	 */
	private function assertAuthorised(SchemaProvider $provider, FetchResponse $response): void {
		$detail = ['url' => $response->url, 'status' => $response->status];
		if ($response->status === 403 && $response->header(name: 'x-ratelimit-remaining') === '0') {
			throw $this->failure(refusal: self::RATE_LIMITED, detail: $detail);
		}

		if (in_array($response->status, [401, 403], true) === true) {
			throw $this->failure(refusal: self::AUTH_FAILED, detail: $detail + ['secretLabel' => $provider->secretLabel]);
		}
	}//end assertAuthorised()

	/**
	 * The exception for one refusal.
	 *
	 * @param array{0: string, 1: int, 2: string} $refusal Error code, answer status and message.
	 * @param array<string, mixed> $detail The detail map; never the body.
	 *
	 * @return SchemaFetchException The exception.
	 */
	private function failure(array $refusal, array $detail): SchemaFetchException {
		return new SchemaFetchException(record: [
			'errorCode' => $refusal[0],
			'httpStatus' => $refusal[1],
			'message' => $refusal[2],
			'detail' => $detail,
		]);
	}//end failure()

}//end class
