<?php

/**
 * OAuth2RefreshKit: The refresh steps and the hold a refresh service is wired with.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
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

namespace OCA\OpenRegister\Service\Credential;

/**
 * The refresh steps and the hold a refresh service is wired with.
 *
 * @spec openspec/specs/credential-oauth2-connect/spec.md
 */
final class OAuth2RefreshKit {
	/**
	 * Bundle the services.
	 *
	 * @param OAuth2RefreshSteps $steps The refresh exchange and the relink notifier.
	 * @param OAuth2RefreshHold $hold The lock and the diagnostics.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md
	 */
	public function __construct(
		public readonly OAuth2RefreshSteps $steps,
		public readonly OAuth2RefreshHold $hold,
	) {
	}//end __construct()
}//end class
