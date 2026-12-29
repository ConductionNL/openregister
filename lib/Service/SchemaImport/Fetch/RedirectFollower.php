<?php

/**
 * OpenRegister Schema Import — redirects followed by hand, each hop guarded.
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
 * Follows at most three redirects, guarding every hop and adding the credential only for the provider's own hosts.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
class RedirectFollower {

	/**
	 * At most this many redirects are followed.
	 *
	 * @var int
	 */
	public const MAX_REDIRECTS = 3;

	/**
	 * Redirect statuses.
	 *
	 * @var array<int, int>
	 */
	private const REDIRECTS = [301, 302, 303, 307, 308];

	/**
	 * Constructor.
	 *
	 * @param GuardedFetchTransport $transport The guarded transport.
	 * @param CredentialHeaders $credentials The provider credential per URL.
	 */
	public function __construct(
		private readonly GuardedFetchTransport $transport,
		private readonly CredentialHeaders $credentials,
	) {
	}//end __construct()

	/**
	 * The final URL and response.
	 *
	 * @param SchemaProvider $provider The provider.
	 * @param FetchRequest $request The first request.
	 *
	 * @return FetchResponse The final response, naming the URL that answered.
	 *
	 * @throws SchemaFetchException unsafe_url, or provider_unreachable on a transport failure or too many redirects.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public function follow(SchemaProvider $provider, FetchRequest $request): FetchResponse {
		$current = $request->url;
		for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
			$response = $this->transport->send($request->forUrl(url: $current, extra: $this->credentials->forUrl(provider: $provider, url: $current)));
			$next = $this->location(response: $response);
			if ($next === '') {
				return $response->at(url: $current);
			}

			$current = (new RedirectLocation(base: $current))->resolve(location: $next);
		}

		throw $this->tooManyRedirects(url: $request->url);
	}//end follow()

	/**
	 * The refusal after more than MAX_REDIRECTS hops.
	 *
	 * @param string $url The first URL.
	 *
	 * @return SchemaFetchException The exception.
	 */
	private function tooManyRedirects(string $url): SchemaFetchException {
		return new SchemaFetchException(record: [
			'errorCode' => 'provider_unreachable',
			'httpStatus' => 502,
			'message' => 'The schema provider redirected more than ' . self::MAX_REDIRECTS . ' times.',
			'detail' => ['url' => $url],
		]);
	}//end tooManyRedirects()

	/**
	 * The redirect target, or '' when the response is not a redirect.
	 *
	 * @param FetchResponse $response The response.
	 *
	 * @return string The Location header of a redirect.
	 */
	private function location(FetchResponse $response): string {
		if (in_array($response->status, self::REDIRECTS, true) === false) {
			return '';
		}

		return (string)$response->header(name: 'location');
	}//end location()

}//end class
