<?php

/**
 * OutboundRequest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Outbound
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/load-shedding/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Outbound;

/**
 * One outbound request as the caller gave it: its URI and its options.
 *
 * @spec openspec/specs/load-shedding/spec.md
 */
final class OutboundRequest {

	/**
	 * Constructor.
	 *
	 * @param string               $uri     The request URI.
	 * @param array<string, mixed> $options The caller's request options.
	 */
	public function __construct(
		public readonly string $uri,
		public readonly array $options,
	) {
	}//end __construct()

	/**
	 * The dependency this request reaches: the named dependency, else the host.
	 *
	 * @return string|null The dependency, or null when the URI names no host.
	 */
	public function dependency(): string|null {
		$named = $this->options[OutboundHttpClient::DEPENDENCY_OPTION] ?? null;
		if (is_string($named) === true && trim($named) !== '') {
			return $named;
		}

		$host = parse_url($this->uri, PHP_URL_HOST);
		if (is_string($host) === false || $host === '') {
			return null;
		}

		return $host;
	}//end dependency()
}//end class
