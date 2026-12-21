<?php

/**
 * OpenRegister XwikiProviderLookup
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/integration-xwiki/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use Exception;
use OCA\OpenRegister\Service\Integration\Providers\XwikiProvider;
use OCA\OpenRegister\Support\FleetAppId;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Finds the xWiki provider: whether the connector app is enabled, and the late-bound provider from the
 * container. A missing provider is null, so the callers degrade to the unconfigured-source state (ADR-019 AD-23).
 *
 * @spec openspec/specs/integration-xwiki/spec.md
 */
final class XwikiProviderLookup {

	// The connector answers to `integriq` on development and `openconnector`
	// on beta/main; FleetAppId holds both spellings, so this names the app
	// rather than one spelling of it. Never compare it to an id directly —
	// go through FleetAppId, or the comparison is false on half the fleet.
	private const REQUIRED_APP = 'integriq';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Container for the late-bound provider.
	 * @param LinkServiceRuntime $runtime   The app manager and the logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LinkServiceRuntime $runtime,
	) {
	}//end __construct()

	/**
	 * Whether OpenConnector (which carries the `xwiki` source + credentials) is installed + enabled.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/integration-xwiki/spec.md
	 */
	public function isConnectorAvailable(): bool {
		return FleetAppId::isInstalled($this->runtime->appManager(), self::REQUIRED_APP);
	}//end isConnectorAvailable()

	/**
	 * Lazily resolve the XwikiProvider from the container; null when it can't be resolved.
	 *
	 * @return XwikiProvider|null
	 *
	 * @spec openspec/specs/integration-xwiki/spec.md
	 */
	public function provider(): ?XwikiProvider {
		try {
			$provider = $this->container->get(XwikiProvider::class);
			if ($provider instanceof XwikiProvider) {
				return $provider;
			}

			return null;
		} catch (Throwable $e) {
			$this->runtime->logger()->debug('XwikiLinkService: XwikiProvider unavailable: ' . $e->getMessage());
			return null;
		}
	}//end provider()

	/**
	 * The provider when OpenConnector is enabled and the provider resolves, else null.
	 *
	 * @return XwikiProvider|null
	 *
	 * @spec openspec/specs/integration-xwiki/spec.md
	 */
	public function available(): ?XwikiProvider {
		if ($this->isConnectorAvailable() === false) {
			return null;
		}

		return $this->provider();
	}//end available()

	/**
	 * The available provider, for the mutating paths.
	 *
	 * @return XwikiProvider
	 *
	 * @throws Exception 503 when OpenConnector or the provider is not available.
	 *
	 * @spec openspec/specs/integration-xwiki/spec.md
	 */
	public function required(): XwikiProvider {
		$provider = $this->available();
		if ($provider === null) {
			throw new Exception('OpenConnector is not available', 503);
		}

		return $provider;
	}//end required()
}//end class
