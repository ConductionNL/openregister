<?php

/**
 * Fetches a JSON schema referenced by an external URI, behind the outbound URL guard.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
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

namespace OCA\OpenRegister\Service\Object;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use OCA\OpenRegister\Service\Security\SafeFetchUrl;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UriInterface;
use RuntimeException;

/**
 * Reads the body at an external schema URI.
 *
 * Every hop is checked by SafeFetchUrl: the first URL before the request, and
 * every redirect target before it is followed. The request has a timeout, and
 * reading stops once the body passes the size ceiling.
 *
 * @spec openspec/specs/object-validation/spec.md
 */
final class ExternalSchemaFetcher {

	/**
	 * Seconds the whole request may take.
	 *
	 * @var int
	 */
	public const TIMEOUT = 10;

	/**
	 * Seconds the connection may take.
	 *
	 * @var int
	 */
	public const CONNECT_TIMEOUT = 5;

	/**
	 * The largest schema body read, in bytes.
	 *
	 * @var int
	 */
	public const MAX_BYTES = 2097152;

	/**
	 * The most redirects followed.
	 *
	 * @var int
	 */
	public const MAX_REDIRECTS = 5;

	/**
	 * The bytes read per chunk.
	 *
	 * @var int
	 */
	private const CHUNK = 8192;

	/**
	 * Constructor.
	 *
	 * @param ClientInterface|null $client The HTTP client; a plain Guzzle client when null.
	 */
	public function __construct(
		private readonly ?ClientInterface $client = null,
	) {
	}//end __construct()

	/**
	 * The schema body at a URL.
	 *
	 * @param string $url The schema URL.
	 *
	 * @return string The body.
	 *
	 * @throws \InvalidArgumentException When the URL, or a redirect target, is not a public http(s) address.
	 * @throws RuntimeException When the body is larger than MAX_BYTES.
	 * @throws GuzzleException When the request fails.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SafeFetchUrl is the shared stateless outbound guard.
	 *
	 * @spec openspec/specs/object-validation/spec.md
	 */
	public function fetch(string $url): string {
		SafeFetchUrl::assert(url: $url);

		$response = $this->client()->request('GET', $url, $this->options());

		return self::read(response: $response);
	}//end fetch()

	/**
	 * The request options: timeouts, a streamed body and a guarded redirect hop.
	 *
	 * @return array<string, mixed>
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) Guzzle hands on_redirect the request and response; only the target is checked.
	 * @SuppressWarnings(PHPMD.StaticAccess) SafeFetchUrl is the shared stateless outbound guard.
	 */
	private function options(): array {
		return [
			'timeout'         => self::TIMEOUT,
			'connect_timeout' => self::CONNECT_TIMEOUT,
			'stream'          => true,
			'allow_redirects' => [
				'max'         => self::MAX_REDIRECTS,
				'protocols'   => ['http', 'https'],
				'referer'     => false,
				'on_redirect' => static function (RequestInterface $request, ResponseInterface $response, UriInterface $target): void {
					SafeFetchUrl::assert(url: (string) $target);
				},
			],
		];
	}//end options()

	/**
	 * The client to send the request with.
	 *
	 * @return ClientInterface
	 */
	private function client(): ClientInterface {
		return ($this->client ?? new Client());
	}//end client()

	/**
	 * Read a response body, stopping as soon as it passes the ceiling.
	 *
	 * @param ResponseInterface $response The response.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When the declared or the read length passes the ceiling.
	 */
	private static function read(ResponseInterface $response): string {
		$length = $response->getHeaderLine('Content-Length');
		if ($length !== '' && (int) $length > self::MAX_BYTES) {
			throw self::tooLarge();
		}

		return self::readCapped(stream: $response->getBody());
	}//end read()

	/**
	 * Read a stream in chunks, refusing it once it passes the ceiling.
	 *
	 * @param StreamInterface $stream The body stream.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When the body passes the ceiling.
	 */
	private static function readCapped(StreamInterface $stream): string {
		$body  = '';
		$chunk = $stream->read(self::CHUNK);
		while ($chunk !== '') {
			$body .= $chunk;
			if (strlen($body) > self::MAX_BYTES) {
				throw self::tooLarge();
			}

			$chunk = $stream->read(self::CHUNK);
		}

		return $body;
	}//end readCapped()

	/**
	 * The refusal for a body past the ceiling.
	 *
	 * @return RuntimeException
	 */
	private static function tooLarge(): RuntimeException {
		return new RuntimeException(sprintf('The external schema is larger than %d bytes.', self::MAX_BYTES));
	}//end tooLarge()
}//end class
