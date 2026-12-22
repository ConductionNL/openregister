<?php

/**
 * OAuth2RefreshParts: the collaborators OAuth2RefreshService delegates to, assembled from its bundles.
 *
 * Split out of {@see OAuth2RefreshService} so the service names one collaborator instead of four.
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

use Psr\Log\LoggerInterface;

/**
 * The stored-set reader and the token rotation of one refresh service.
 */
final class OAuth2RefreshParts {
	/**
	 * Reads the stored token set and refuses a blocked credential.
	 *
	 * @var OAuth2StoredTokenSet
	 */
	public readonly OAuth2StoredTokenSet $stored;

	/**
	 * Spends the refresh token and stores the rotated set.
	 *
	 * @var OAuth2TokenRotation
	 */
	public readonly OAuth2TokenRotation $rotation;

	/**
	 * Constructor.
	 *
	 * @param OAuth2RefreshStores $stores The token-set store and the credential object store.
	 * @param CredentialLock      $lock   Excludes a second concurrent rotation of one credential.
	 * @param OAuth2RefreshSteps  $steps  The refresh exchange and the relink notifier.
	 * @param LoggerInterface     $logger Secret-free diagnostics.
	 */
	public function __construct(OAuth2RefreshStores $stores, CredentialLock $lock, OAuth2RefreshSteps $steps, LoggerInterface $logger) {
		$this->stored   = new OAuth2StoredTokenSet(stores: $stores);
		$this->rotation = new OAuth2TokenRotation(
			stores: $stores,
			lock: $lock,
			exchange: $steps->exchange,
			mirror: new OAuth2CredentialMirror(
				objects: new OAuth2CredentialObjects(objectService: $stores->objectService),
				notifier: $steps->relinkNotifier,
				logger: $logger
			)
		);
	}//end __construct()
}//end class
