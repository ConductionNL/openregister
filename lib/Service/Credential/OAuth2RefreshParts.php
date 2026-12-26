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
	 * @param OAuth2RefreshKit    $kit    The refresh steps, the lock and the diagnostics.
	 */
	public function __construct(OAuth2RefreshStores $stores, OAuth2RefreshKit $kit) {
		$this->stored = new OAuth2StoredTokenSet(stores: $stores);
		$mirror       = new OAuth2CredentialMirror(
			writer: new OAuth2MetadataWriter(objects: new OAuth2CredentialObjects(objectService: $stores->objectService), logger: $kit->hold->logger),
			notifier: $kit->steps->relinkNotifier
		);
		$this->rotation = new OAuth2TokenRotation(
			custody: new OAuth2TokenCustody(stores: $stores, mirror: $mirror),
			tools: new OAuth2RotationTools(lock: $kit->hold->lock, exchange: $kit->steps->exchange)
		);
	}//end __construct()
}//end class
