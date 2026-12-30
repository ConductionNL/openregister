<?php

/**
 * BrokerOutboundCall — the outbound HTTP call a broker call makes.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

/**
 * The method, provider-relative path, extra headers and raw body of a brokered outbound call.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-background-acting-user-resolution
 */
final class BrokerOutboundCall {
	/**
	 * Constructor.
	 *
	 * @param string $method  The HTTP method.
	 * @param string $path    The provider-relative path.
	 * @param array<string, string> $headers Optional extra request headers.
	 * @param string|null $body Optional raw request body.
	 */
	public function __construct(
		public readonly string $method,
		public readonly string $path,
		public readonly array $headers = [],
		public readonly ?string $body = null,
	) {
	}//end __construct()
}//end class
