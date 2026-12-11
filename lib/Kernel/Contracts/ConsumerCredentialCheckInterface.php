<?php

/**
 * ConsumerCredentialCheckInterface: check an outside system's consumer credential and act as its account.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * What the request middleware (Platform) runs on a consumer credential, without
 * naming the Core AuthorizationService (ADR-013 Rule 1), which implements it.
 *
 * Both checks bind the consumer's grant as the request's ceiling BEFORE they
 * act as the consumer's account, and act only for this request.
 */
interface ConsumerCredentialCheckInterface {

	/**
	 * Authenticate a Bearer JWT against OpenRegister's consumers.
	 *
	 * @param string $authorization The Authorization header value ("Bearer <jwt>").
	 *
	 * @return void
	 *
	 * @throws \OCA\OpenRegister\Exception\AuthenticationException When the token is refused.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function authorizeJwt(string $authorization): void;

	/**
	 * Authenticate an API key against the given endpoint keys, else OpenRegister's consumers.
	 *
	 * @param string $header The presented API key.
	 * @param array  $keys   Endpoint keys mapped to account ids (empty: consumers only).
	 *
	 * @return void
	 *
	 * @throws \OCA\OpenRegister\Exception\AuthenticationException When the key is refused.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function authorizeApiKey(string $header, array $keys): void;
}//end interface
