<?php
/**
 * CredentialBrokerStoreInterface: where brokered credentials live, minting one, its provider, and forgetting a cached one.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\CredentialMint;
use OCA\OpenRegister\Kernel\Contracts\Value\CredentialMintOptions;

/**
 * Where brokered credentials live, minting one, its provider, and forgetting a cached one.
 *
 * A role of CredentialBrokerInterface; type a caller against the role it uses instead of the whole interface.
 */
interface CredentialBrokerStoreInterface {

	/**
	 * Register slug holding the credential metadata objects.
	 *
	 * @var string
	 */
	public const REGISTER = 'credential-broker';

	/**
	 * Schema slug of the credential metadata objects.
	 *
	 * @var string
	 */
	public const SCHEMA = 'brokeredcredential';

	/**
	 * Persist a credential object and store its secret.
	 *
	 * @param CredentialMint        $mint    The name, provider, owner and connection metadata.
	 * @param CredentialMintOptions $options The allowed apps, the secret, the scope and the organisation.
	 *
	 * @return ObjectEntity The persisted credential object; its UUID is the credential id.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function mintCredential(CredentialMint $mint, #[\SensitiveParameter] CredentialMintOptions $options): ObjectEntity;

	/**
	 * The provider of a credential, or null when there is no such credential or it cannot be read.
	 *
	 * @param string $credentialId The credential object UUID.
	 *
	 * @return string|null The provider id.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function providerOf(string $credentialId): ?string;

	/**
	 * Remove a credential object and its stored secret; both are attempted.
	 *
	 * @param string $credentialId The credential object UUID.
	 * @param string $scope        The scope the secret is stored under (`personal` or `organisation`).
	 *
	 * @return void
	 *
	 * @throws \RuntimeException When the object or the secret could not be removed.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function forget(string $credentialId, string $scope): void;
}//end interface
