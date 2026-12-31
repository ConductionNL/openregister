<?php

/**
 * OpenRegister Schema Import — the transport a test run binds instead of the network: answers from fixtures.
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

use Override;
use RuntimeException;

/**
 * Answers every GET from a FixtureManifest and never opens a socket.
 *
 * GuardedFetchTransport still runs FetchUrlGuard before each hop, so the
 * real guard sees every URL. A URL the manifest has no entry for fails as a
 * transport failure, which the fetcher reports as provider_unreachable.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
final class FixtureFetchTransport implements SchemaFetchTransport {

	/**
	 * Constructor.
	 *
	 * @param FixtureManifest $manifest The checked-in upstream.
	 */
	public function __construct(
		private readonly FixtureManifest $manifest,
	) {
	}//end __construct()

	/**
	 * {@inheritDoc}
	 *
	 * @param FetchRequest $request The URL, request headers and byte cap.
	 *
	 * @return FetchResponse The fixture response, its body cut one byte past the cap.
	 *
	 * @throws RuntimeException When the manifest has no response for the URL.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	#[Override]
	public function send(FetchRequest $request): FetchResponse {
		$response = $this->manifest->response(url: $request->url);
		if ($response === null) {
			throw new RuntimeException(message: 'No schema import fixture for ' . $request->url . '.');
		}

		$response['body'] = substr($response['body'], 0, ($request->maxBytes + 1));
		return new FetchResponse(record: $response);
	}//end send()

}//end class
