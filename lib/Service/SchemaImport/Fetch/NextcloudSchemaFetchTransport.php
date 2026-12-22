<?php

/**
 * OpenRegister Schema Import — the schema fetcher's transport over the
 * Nextcloud HTTP client: 10 s connect, 30 s total, no redirects followed,
 * no exception on 4xx/5xx, the body read in chunks and cut one byte past
 * the cap so the fetcher can refuse it.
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

use OCP\Http\Client\IClientService;
use Override;
use RuntimeException;

/**
 * Redirect-free GET over IClientService.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
class NextcloudSchemaFetchTransport implements SchemaFetchTransport {

	/**
	 * Constructor.
	 *
	 * @param IClientService $clientService The Nextcloud HTTP client factory.
	 */
	public function __construct(
		private readonly IClientService $clientService,
	) {
	}//end __construct()

	/**
	 * Send one GET, never following a redirect.
	 *
	 * @param string $url The URL.
	 * @param array<string, string> $headers The request headers.
	 * @param int $maxBytes Stop reading past this many bytes.
	 *
	 * @return FetchResponse The response.
	 *
	 * @throws RuntimeException On a transport failure.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	#[Override]
	public function send(string $url, array $headers, int $maxBytes): FetchResponse {
		try {
			$response = $this->clientService->newClient()->get(
				$url,
				[
					'headers' => $headers,
					'allow_redirects' => false,
					'connect_timeout' => 10,
					'timeout' => 30,
					'http_errors' => false,
					'stream' => true,
				]
			);
		} catch (\Throwable $e) {
			throw new RuntimeException(message: 'Transport failure: ' . $e->getMessage(), code: 0, previous: $e);
		}

		$lower = [];
		foreach ($response->getHeaders() as $name => $values) {
			$lower[strtolower((string)$name)] = implode(', ', (array)$values);
		}

		return new FetchResponse([
			'status' => $response->getStatusCode(),
			'headers' => $lower,
			'body' => $this->readCapped(body: $response->getBody(), maxBytes: $maxBytes),
		]);
	}//end send()

	/**
	 * Read a body, stopping one byte past the cap.
	 *
	 * @param mixed $body A stream resource or a string.
	 * @param int $maxBytes The cap.
	 *
	 * @return string The body, at most cap plus one bytes.
	 */
	private function readCapped(mixed $body, int $maxBytes): string {
		if (is_resource($body) === false) {
			return substr((string)$body, 0, ($maxBytes + 1));
		}

		$out = '';
		while (feof($body) === false && strlen($out) <= $maxBytes) {
			$chunk = fread($body, 65536);
			if ($chunk === false) {
				break;
			}

			$out .= $chunk;
		}

		return substr($out, 0, ($maxBytes + 1));
	}//end readCapped()

}//end class
