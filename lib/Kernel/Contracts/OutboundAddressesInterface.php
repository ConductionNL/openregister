<?php

/**
 * OutboundAddressesInterface: resolves a host and classifies the addresses it reaches, for the outbound URL checks.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec exclude address classification shared by the outbound URL checks.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * The address checks the outbound URL guards (Integrations) need.
 *
 * The Kernel address guard implements it; SafeFetchUrl::addressGuard() hands one out,
 * so a caller in another component does not name the guard class itself.
 *
 * @spec exclude address classification shared by the outbound URL checks.
 */
interface OutboundAddressesInterface {

	/**
	 * Every address a host reaches: the host itself when it is a literal, otherwise its A and AAAA records.
	 *
	 * @param string $host The host, with or without IPv6 brackets.
	 *
	 * @return array<string> The addresses; empty when the host does not resolve.
	 *
	 * @spec exclude address classification shared by the outbound URL checks.
	 */
	public function addressesOf(string $host): array;

	/**
	 * Whether an address is not routable on the open internet.
	 *
	 * @param string $ipAddress The address to classify.
	 *
	 * @return boolean True for private, loopback, link-local, reserved and unparseable addresses.
	 *
	 * @spec exclude address classification shared by the outbound URL checks.
	 */
	public function isInternal(string $ipAddress): bool;
}//end interface
