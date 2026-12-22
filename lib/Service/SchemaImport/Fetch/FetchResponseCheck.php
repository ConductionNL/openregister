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
	 * Map a non-2xx response to the error model; never echo the body.
	 *
	 * @param SchemaProvider $provider The provider.
	 * @param string $url The URL.
	 * @param FetchResponse $response The response.
	 *
	 * @return void
	 *
	 * @throws SchemaFetchException For every non-2xx status or a body over the cap.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public function assertSuccess(SchemaProvider $provider, string $url, FetchResponse $response): void {
		$status = $response->status;
		$this->assertAuthorised(provider: $provider, url: $url, response: $response);

		if ($status === 404 || $status === 410) {
			throw new SchemaFetchException([
				'errorCode' => 'reference_not_found',
				'httpStatus' => 404,
				'message' => 'The schema provider has no document at this address.',
				'detail' => ['url' => $url, 'status' => $status],
			]);
		}

		if ($status < 200 || $status >= 300) {
			throw new SchemaFetchException([
				'errorCode' => 'provider_unreachable',
				'httpStatus' => 502,
				'message' => 'The schema provider answered with an error. Try again later.',
				'detail' => ['url' => $url, 'status' => $status],
			]);
		}

		if (strlen($response->body) > SchemaDocumentFetcher::MAX_BYTES) {
			throw new SchemaFetchException([
				'errorCode' => 'document_too_large',
				'httpStatus' => 422,
				'message' => 'The document is larger than 8 MiB and cannot be imported.',
				'detail' => ['url' => $url],
			]);
		}
	}//end assertSuccess()

	/**
	 * Refuse a rate-limited or unauthorised response.
	 *
	 * @param SchemaProvider $provider The provider.
	 * @param string $url The URL.
	 * @param FetchResponse $response The response.
	 *
	 * @return void
	 *
	 * @throws SchemaFetchException provider_unreachable (rate limit) or provider_auth_failed.
	 */
	private function assertAuthorised(SchemaProvider $provider, string $url, FetchResponse $response): void {
		$status = $response->status;
		if ($status === 403 && $response->header(name: 'x-ratelimit-remaining') === '0') {
			throw new SchemaFetchException([
				'errorCode' => 'provider_unreachable',
				'httpStatus' => 502,
				'message' => 'GitHub rate limit reached. An administrator can store a GitHub token in the settings to raise the limit.',
				'detail' => ['url' => $url, 'status' => $status],
			]);
		}

		if ($status === 401 || $status === 403) {
			throw new SchemaFetchException([
				'errorCode' => 'provider_auth_failed',
				'httpStatus' => 502,
				'message' => 'The schema provider refused the request. Ask your administrator to check its credential.',
				'detail' => ['url' => $url, 'status' => $status, 'secretLabel' => $provider->secretLabel],
			]);
		}

	}//end assertAuthorised()

}//end class
