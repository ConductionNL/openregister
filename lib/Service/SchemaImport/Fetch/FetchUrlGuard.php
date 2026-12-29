<?php

/**
 * OpenRegister Schema Import — the guard every fetch hop passes:
 * SafeFetchUrl unless a test injects its own check.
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

use Closure;
use InvalidArgumentException;
use OCA\OpenRegister\Service\Security\SafeFetchUrl;
use OCA\OpenRegister\Service\Security\UnresolvedHostException;

/**
 * Refuses a URL that is not a public http(s) address.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
class FetchUrlGuard {

	/**
	 * The check: throws InvalidArgumentException for an unsafe URL.
	 *
	 * @var Closure(string): void
	 */
	private readonly Closure $check;

	/**
	 * Constructor.
	 *
	 * @param Closure|null $check The check; null means SafeFetchUrl::assert.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SafeFetchUrl::assert is the app's one shared outbound URL guard.
	 */
	public function __construct(?Closure $check = null) {
		$this->check = $check ?? static function (string $url): void {
			SafeFetchUrl::assert(url: $url);
		};
	}//end __construct()

	/**
	 * Refuse a URL SafeFetchUrl refuses.
	 *
	 * @param string $url The URL.
	 *
	 * @return void
	 *
	 * @throws SchemaFetchException host_unresolved when the host could not be looked up, else unsafe_url.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public function assertSafe(string $url): void {
		try {
			($this->check)($url);
		} catch (UnresolvedHostException $e) {
			// A lookup that failed is not a security refusal: the fetch is still refused, but says why.
			throw new SchemaFetchException(record: [
				'errorCode' => 'host_unresolved',
				'httpStatus' => 502,
				'message' => 'This address could not be looked up. Try again in a moment.',
				'detail' => ['url' => $url],
				'previous' => $e,
			]);
		} catch (InvalidArgumentException $e) {
			throw new SchemaFetchException(record: [
				'errorCode' => 'unsafe_url',
				'httpStatus' => 400,
				'message' => 'This address cannot be fetched: it is not a public http or https address.',
				'detail' => ['url' => $url],
				'previous' => $e,
			]);
		}
	}//end assertSafe()

}//end class
