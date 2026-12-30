<?php

/**
 * How the PDOK geocoder reaches the Locatieserver.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Geo
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Geo;

use Closure;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;

/**
 * The app manager that says whether OpenConnector is enabled, the container
 * that lazily resolves its CallService, and an optional transport override
 * that replaces both (tests, through withTransport()).
 *
 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-005
 */
final class PdokConnection {

	/**
	 * Optional transport override: `fn(string $url, array $params): ?array`.
	 *
	 * @var Closure|null
	 */
	private ?Closure $transport = null;

	/**
	 * Constructor.
	 *
	 * @param IAppManager        $appManager NC app manager: detects whether OpenConnector is enabled.
	 * @param ContainerInterface $container  DI container: lazily resolves OpenConnector's CallService.
	 */
	public function __construct(
		public readonly IAppManager $appManager,
		public readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * A copy of this connection whose requests go through the given transport.
	 *
	 * Tests use it to exercise response shaping without a live OpenConnector.
	 *
	 * @param callable|null $transport `fn(string $url, array $params): ?array`, or null for none.
	 *
	 * @return self The copy.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geo-005-geocoding-via-pdok-locatieserver
	 */
	public function withTransport(?callable $transport): self {
		$copy = clone $this;
		$copy->transport = null;
		if ($transport !== null) {
			$copy->transport = $transport(...);
		}

		return $copy;
	}//end withTransport()

	/**
	 * The transport override, or null when requests go through OpenConnector.
	 *
	 * @return Closure|null The transport.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geo-005-geocoding-via-pdok-locatieserver
	 */
	public function transport(): ?Closure {
		return $this->transport;
	}//end transport()
}//end class
