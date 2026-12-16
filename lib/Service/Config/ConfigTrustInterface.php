<?php

/**
 * The trust settings that decide which configuration sources and publishers are accepted.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Config
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

use UnexpectedValueException;

/**
 * The signing key, the trust config and the source allowlist.
 *
 * Every method is described on the implementation of FederatedConfigServiceInterface.
 */
interface ConfigTrustInterface {

	/**
	 * This instance's signing public key (base64) for others to trust.
	 *
	 * @return string The base64 Ed25519 public key.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function publicKey(): string;

	/**
	 * The organisation's trust configuration (for a governance UI).
	 *
	 * @return array{sourceAllowlist: string, trustedKeys: string, publishGroups: string, installGroups: string}
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function getTrustConfig(): array;

	/**
	 * Set one trust-configuration value (the allowlist, trusted keys, or a group list).
	 *
	 * @param string $field One of `sourceAllowlist|trustedKeys|publishGroups|installGroups|allowUnverifiedBundles`.
	 * @param string $value The new value (comma-separated).
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the field is unknown.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function setTrustValue(string $field, string $value): void;

	/**
	 * Add a base64 public key to the trusted-keys allowlist (a convenience over
	 * hand-editing the comma-separated list).
	 *
	 * @param string $publicKey The base64 Ed25519 public key to trust.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function trustPublisherKey(string $publicKey): void;

	/**
	 * Whether a source may be installed from.
	 *
	 * An empty allowlist allows nothing, and an empty source is never allowed.
	 *
	 * @param string $source The source id (a repo, an org).
	 *
	 * @return boolean Whether it is allowed.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function isSourceAllowed(string $source): bool;
}//end interface
