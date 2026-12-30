<?php

/**
 * OpenRegister Schema Import — the outbound URL guard in front of every GET.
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

/**
 * Checks every URL with the guard before the transport sends it, so a redirect cannot reach a private address.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
class GuardedFetchTransport {

	/**
	 * Constructor.
	 *
	 * @param SchemaFetchTransport $transport The redirect-free transport.
	 * @param FetchUrlGuard $urlGuard The outbound URL guard.
	 */
	public function __construct(
		private readonly SchemaFetchTransport $transport,
		private readonly FetchUrlGuard $urlGuard,
	) {
	}//end __construct()

	/**
	 * Send one GET after the guard accepted its URL.
	 *
	 * @param FetchRequest $request The request.
	 *
	 * @return FetchResponse The response, also for 3xx, 4xx and 5xx.
	 *
	 * @throws SchemaFetchException unsafe_url, or provider_unreachable on a transport failure.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public function send(FetchRequest $request): FetchResponse {
		$this->urlGuard->assertSafe(url: $request->url);
		try {
			return $this->transport->send($request);
		} catch (\RuntimeException $e) {
			throw new SchemaFetchException(record: [
				'errorCode' => 'provider_unreachable',
				'httpStatus' => 502,
				'message' => 'The schema provider could not be reached. Try again later, or ask your administrator to check the provider.',
				'detail' => ['url' => $request->url],
				'previous' => $e,
			]);
		}
	}//end send()

}//end class
