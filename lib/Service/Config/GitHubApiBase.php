<?php

/**
 * The API base anonymous federated-config reads go to: GitHub unless an administrator names another.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Config
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/federated-store-api-base/specs/federated-config-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

use OCP\IAppConfig;

/**
 * Resolves the base URL of the GitHub-shaped API that discovery and package reads use.
 *
 * The default is https://api.github.com. An administrator can point the
 * anonymous reads at another server that answers the same paths (a GitHub
 * Enterprise host, or a local fixture server for end-to-end tests) by setting
 * the app-config key `federated_config_api_base`. A value that is not an
 * absolute http(s) URL with a host is ignored and the default is used.
 * Brokered reads and every write stay on the broker's own host.
 *
 * @spec openspec/changes/federated-store-api-base/specs/federated-config-sharing/spec.md
 */
final class GitHubApiBase {

	/**
	 * The default API base.
	 */
	public const DEFAULT = 'https://api.github.com';

	/**
	 * The app-config key an administrator sets to use another API base.
	 */
	public const CONFIG_KEY = 'federated_config_api_base';

	/**
	 * The app whose config holds the key.
	 */
	private const APP_ID = 'openregister';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig|null $appConfig The app config; the default base when null.
	 */
	public function __construct(
		private readonly ?IAppConfig $appConfig = null,
	) {
	}//end __construct()

	/**
	 * The API base the app config names, or the default.
	 *
	 * @return string The base, without a trailing slash.
	 *
	 * @spec openspec/changes/federated-store-api-base/specs/federated-config-sharing/spec.md
	 */
	public function url(): string {
		if ($this->appConfig === null) {
			return self::DEFAULT;
		}

		return self::normalise(value: $this->appConfig->getValueString(self::APP_ID, self::CONFIG_KEY, ''));
	}//end url()

	/**
	 * A configured value as an API base, or the default when it is not a usable one.
	 *
	 * @param string $value The configured value.
	 *
	 * @return string The base, without a trailing slash.
	 *
	 * @spec openspec/changes/federated-store-api-base/specs/federated-config-sharing/spec.md
	 */
	public static function normalise(string $value): string {
		$value = rtrim(trim($value), '/');
		if ($value === '') {
			return self::DEFAULT;
		}

		$parts = parse_url($value);
		if (is_array($parts) === false || self::hasHttpHost(parts: $parts) === false || self::hasExtras(parts: $parts) === true) {
			return self::DEFAULT;
		}

		return $value;
	}//end normalise()

	/**
	 * Whether a parsed URL has an http or https scheme and a host.
	 *
	 * @param array $parts The parts parse_url() returned.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/federated-store-api-base/specs/federated-config-sharing/spec.md
	 */
	private static function hasHttpHost(array $parts): bool {
		return in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true) === true
			&& (string)($parts['host'] ?? '') !== '';
	}//end hasHttpHost()

	/**
	 * Whether a parsed URL carries a query, a fragment or user info, none of which an API base may have.
	 *
	 * @param array $parts The parts parse_url() returned.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/federated-store-api-base/specs/federated-config-sharing/spec.md
	 */
	private static function hasExtras(array $parts): bool {
		return isset($parts['query']) === true || isset($parts['fragment']) === true || isset($parts['user']) === true;
	}//end hasExtras()
}//end class
