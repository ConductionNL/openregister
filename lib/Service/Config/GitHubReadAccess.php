<?php

/**
 * GitHubReadAccess — how one GitHub API read is made: brokered or anonymous.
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

/**
 * The broker credential of a GitHub read, if any, and who a brokered read is made for.
 *
 * A read with a credential goes through the broker under the identity; a read
 * without one (null or '') is anonymous and the identity is never used.
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */
final class GitHubReadAccess {

	/**
	 * Constructor.
	 *
	 * @param string|null    $credentialId The broker credential, or null/'' for an anonymous read.
	 * @param BrokerIdentity $identity     Who a brokered read is made for.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly ?string $credentialId,
		public readonly BrokerIdentity $identity,
	) {
	}//end __construct()

	/**
	 * Access for a credential, made as the given identity or as OpenRegister.
	 *
	 * @param string|null         $credentialId The broker credential, or null/'' for an anonymous read.
	 * @param BrokerIdentity|null $identity     Who a brokered read is made for; OpenRegister when null.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public static function of(?string $credentialId, ?BrokerIdentity $identity = null): self {
		return new self(credentialId: $credentialId, identity: ($identity ?? BrokerIdentity::of()));
	}//end of()

	/**
	 * Whether the read goes through the broker.
	 *
	 * @return bool True when a credential was given.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function isBrokered(): bool {
		return ($this->credentialId !== null && $this->credentialId !== '');
	}//end isBrokered()
}//end class
