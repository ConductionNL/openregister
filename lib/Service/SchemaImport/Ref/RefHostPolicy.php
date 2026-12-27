<?php

/**
 * OpenRegister Schema Import — which hosts a reference may be fetched from.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Ref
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

namespace OCA\OpenRegister\Service\SchemaImport\Ref;

use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchUrlGuard;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;

/**
 * A reference is fetchable when it passes the fetch guard and its host is the provider's own host
 * or on the provider's allowedHosts list.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
class RefHostPolicy {

	/**
	 * The config keys that name the provider's own address.
	 *
	 * @var array<int, string>
	 */
	private const OWN_ADDRESS_KEYS = ['fetchBase', 'url', 'documentUrl', 'apiUrl'];

	/**
	 * Constructor.
	 *
	 * @param FetchUrlGuard $guard The outbound URL guard.
	 */
	public function __construct(
		private readonly FetchUrlGuard $guard
	) {
	}//end __construct()

	/**
	 * Whether a resolved reference URL may be fetched for this provider.
	 *
	 * @param string         $url      The resolved URL.
	 * @param SchemaProvider $provider The provider.
	 *
	 * @return bool True when it may be fetched.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function allows(string $url, SchemaProvider $provider): bool {
		try {
			$this->guard->assertSafe(url: $url);
		} catch (SchemaFetchException) {
			return false;
		}

		$host = strtolower((string) parse_url($url, PHP_URL_HOST));
		return in_array($host, $this->hosts(provider: $provider), true);
	}//end allows()

	/**
	 * The provider's own hosts plus its allowedHosts, lowercased.
	 *
	 * @param SchemaProvider $provider The provider.
	 *
	 * @return array<int, string> The hosts.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function hosts(SchemaProvider $provider): array {
		$hosts = array_map('strtolower', $provider->allowedHosts);
		foreach (self::OWN_ADDRESS_KEYS as $key) {
			$host = parse_url((string) ($provider->config[$key] ?? ''), PHP_URL_HOST);
			if (is_string($host) === true && $host !== '') {
				$hosts[] = strtolower($host);
			}
		}

		return array_values(array_unique($hosts));
	}//end hosts()

}//end class
