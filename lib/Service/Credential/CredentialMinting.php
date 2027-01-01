<?php

/**
 * The credential mint path: the credential object and its secret, both or neither.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use OCA\OpenRegister\Kernel\Contracts\Value\CredentialMint;
use OCA\OpenRegister\Kernel\Contracts\Value\CredentialMintOptions;
use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Throwable;

/**
 * Mints a credential for {@see CredentialBrokerService::mintCredential()}.
 *
 * Saves the credential's metadata object and writes its secret to the vault; when the
 * vault write fails the object is removed again, so a mint yields a complete credential
 * or nothing. Moved out of CredentialBrokerService unchanged.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) OutsideCustody::isOutside and OAuth2InstanceOrigin::normalise are pure reads.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class CredentialMinting
{

	/**
	 * The personal (owner-scoped) credential scope.
	 *
	 * @var string
	 */
	private const SCOPE_PERSONAL = 'personal';

	/**
	 * The organisation (membership-scoped) credential scope.
	 *
	 * @var string
	 */
	private const SCOPE_ORGANISATION = 'organisation';

	/**
	 * The metadata keys a mint accepts from its caller, in the order they are kept (an allow-list,
	 * see connectionMetadata()).
	 *
	 * @var array<int, string>
	 */
	public const CONNECTION_METADATA_KEYS = [
		'kind',
		'status',
		'scopes',
		'account',
		'expiresAt',
		'lastRefreshedAt',
		'lastError',
		'clientId',
		'clientCredentialRef',
		'custody',
		'vaultRef',
		'vaultAuthMethod',
		'vaultRoleId',
		'vaultMount',
	];

	/**
	 * Constructor.
	 *
	 * @param CredentialSources  $sources  The object service and the secret store.
	 * @param CredentialOutbound $outbound The outside custody and the logger.
	 * @param string             $register The register credential objects live in.
	 * @param string             $schema   The schema of a credential object.
	 */
	public function __construct(
		private readonly CredentialSources $sources,
		private readonly CredentialOutbound $outbound,
		private readonly string $register,
		private readonly string $schema
	) {
	}//end __construct()

	/**
	 * Where credential objects are saved and deleted.
	 *
	 * @return ObjectFindTarget
	 */
	private function target(): ObjectFindTarget {
		return new ObjectFindTarget(register: $this->register, schema: $this->schema);
	}//end target()

	/**
	 * Mint a credential: its metadata object, then its secret in the vault.
	 *
	 * The secret is trimmed once here, so every minter stores the same normalised value;
	 * an empty or all-whitespace secret mints metadata only.
	 *
	 * @param CredentialMint        $mint    The name, provider, owner and connection metadata.
	 * @param CredentialMintOptions $options The allowed apps, the secret, the resolved scope and the organisation.
	 *
	 * @return ObjectEntity The persisted credential entity.
	 *
	 * @throws InvalidArgumentException When the mint is not valid.
	 * @throws Throwable When the object save or the vault write fails (the orphaned object is removed first).
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function mint(CredentialMint $mint, #[\SensitiveParameter] CredentialMintOptions $options): ObjectEntity {
		$data = $this->mintData(mint: $mint, options: $options);

		$secret = self::trimmedSecret(secret: $options->secret());
		$this->assertOutsideMintable(data: $data, secret: $secret);

		$saved = $this->savedCredential(data: $data);
		if ($secret === null || $secret === '') {
			return $saved;
		}

		$this->storeMintedSecret(uuid: (string)$saved->getUuid(), options: $options);

		return $saved;
	}//end mint()

	/**
	 * Refuses to mint an outside credential this instance cannot hold or that names a vault connection it may not use.
	 *
	 * An outside credential holds no secret here, and must name a vault connection
	 * of its own organisation or owner (credential-outside-vault-reference 1.2).
	 *
	 * @param array<string, mixed> $data   The credential's metadata.
	 * @param string|null          $secret The trimmed secret, if any.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When outside vault credentials are unavailable or the reference is not mintable.
	 */
	private function assertOutsideMintable(array $data, #[\SensitiveParameter] ?string $secret): void {
		if (OutsideCustody::isOutside(data: $data) === false) {
			return;
		}

		if ($this->outbound->tokens->outsideCustody === null) {
			throw new InvalidArgumentException(message: 'Outside vault credentials are not available on this instance');
		}

		$this->outbound->tokens->outsideCustody->assertMintable(data: $data, secret: $secret);
	}//end assertOutsideMintable()

	/**
	 * Persists the credential-metadata object in system context.
	 *
	 * Mint is a trusted, caller-authorized operation ("authorization is the caller's" — the
	 * controller runs the provider-catalogue + organisation-admin gate; a repair-step migration
	 * is itself system-trusted), so the write MUST NOT be re-gated by RBAC here. Without
	 * `_rbac: false` a SESSIONLESS caller (an occ/repair migration folding an inline source
	 * secret into the broker) fails the create with NotAuthorizedException — the write ran as
	 * the anonymous principal. This mirrors the rollback delete in discardOrphanedCredential,
	 * which bypasses RBAC for exactly this reason.
	 *
	 * @param array<string, mixed> $data The credential's metadata.
	 *
	 * @return ObjectEntity The saved credential object.
	 */
	private function savedCredential(array $data): ObjectEntity {
		return $this->sources->objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(target: $this->target()),
			_rbac: false,
			_multitenancy: false
		);
	}//end savedCredential()

	/**
	 * Writes a minted credential's secret to the vault, discarding the credential object when that fails.
	 *
	 * @param string                $uuid    The saved credential's UUID.
	 * @param CredentialMintOptions $options The mint options, carrying the secret and the scope.
	 *
	 * @return void
	 *
	 * @throws Throwable The vault's failure, after the orphaned credential object is removed.
	 */
	private function storeMintedSecret(string $uuid, #[\SensitiveParameter] CredentialMintOptions $options): void {
		try {
			$this->sources->credentialStore->put($uuid, (string)self::trimmedSecret(secret: $options->secret()), self::mintScope(options: $options));
		} catch (Throwable $e) {
			$this->discardOrphanedCredential(uuid: $uuid);
			throw $e;
		}
	}//end storeMintedSecret()

	/**
	 * The credential object a mint persists, validated.
	 *
	 * Only an organisation-scoped credential carries scope/organisation: a personal
	 * credential's property bag stays byte-for-byte what it has always been (design D1).
	 *
	 * @param CredentialMint        $mint    The name, provider, owner and connection metadata.
	 * @param CredentialMintOptions $options The allowed apps, the resolved scope and the organisation.
	 *
	 * @return array<string, mixed> The object data.
	 *
	 * @throws InvalidArgumentException When the name or provider is empty, an organisation-scoped mint carries
	 *                                  no organisation, or the supplied instance host is not a safe public https origin.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function mintData(CredentialMint $mint, #[\SensitiveParameter] CredentialMintOptions $options): array {
		$name = self::mintName(mint: $mint);
		$data = array_merge(
			[
				'name' => $name,
				'provider' => $mint->provider,
				'owner' => $mint->owner,
				'allowedApps' => array_values($options->allowedApps),
				'createdAt' => date(DATE_ATOM),
			],
			self::connectionMetadata(metadata: $mint->metadata)
		);

		return self::withMintScope(data: $data, options: $options);
	}//end mintData()

	/**
	 * The trimmed name of a credential to mint, which must name a provider too.
	 *
	 * @param CredentialMint $mint The name and provider to mint.
	 *
	 * @return string The trimmed name.
	 *
	 * @throws InvalidArgumentException When the name or the provider is empty.
	 */
	private static function mintName(CredentialMint $mint): string {
		$name = trim($mint->name);
		if ($name === '' || trim($mint->provider) === '') {
			throw new InvalidArgumentException(message: 'A credential requires a name and a provider');
		}

		return $name;
	}//end mintName()

	/**
	 * A credential's data with its organisation scope set, for an organisation-scoped mint.
	 *
	 * @param array<string, mixed>  $data    The credential's data.
	 * @param CredentialMintOptions $options The resolved scope and the organisation.
	 *
	 * @return array<string, mixed> The data, unchanged for a personal mint.
	 *
	 * @throws InvalidArgumentException When an organisation-scoped mint carries no organisation.
	 */
	private static function withMintScope(array $data, #[\SensitiveParameter] CredentialMintOptions $options): array {
		if (self::mintScope(options: $options) !== self::SCOPE_ORGANISATION) {
			return $data;
		}

		$organisation = trim((string)$options->organisation);
		if ($organisation === '') {
			throw new InvalidArgumentException(message: 'An organisation-scoped credential requires an organisation');
		}

		$data['scope']        = self::SCOPE_ORGANISATION;
		$data['organisation'] = $organisation;

		return $data;
	}//end withMintScope()

	/**
	 * The scope a mint stores under: organisation when asked for, personal for anything else.
	 *
	 * @param CredentialMintOptions $options The mint options.
	 *
	 * @return string `organisation` or `personal`.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private static function mintScope(#[\SensitiveParameter] CredentialMintOptions $options): string {
		if ($options->scope === self::SCOPE_ORGANISATION) {
			return self::SCOPE_ORGANISATION;
		}

		return self::SCOPE_PERSONAL;
	}//end mintScope()

	/**
	 * Reduce caller-supplied connection metadata to the properties a mint may set.
	 *
	 * An ALLOW-LIST rather than a filter of forbidden keys, because the failure mode
	 * of a deny-list is a property nobody thought of. `instanceBaseUrl` is validated
	 * here rather than trusted, because a mint is the one moment it may be written:
	 * afterwards it is the credential's host-lock and the controller refuses to
	 * change it.
	 *
	 * @param array<string, mixed> $metadata The caller's proposed metadata.
	 *
	 * @return array<string, mixed> The accepted subset.
	 *
	 * @throws InvalidArgumentException When `instanceBaseUrl` is not a safe public https origin.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-a-per-account-host-is-pinned-at-mint-and-immutable-afterwards
	 */
	public static function connectionMetadata(array $metadata): array {
		$accepted = [];
		foreach (self::CONNECTION_METADATA_KEYS as $key) {
			if (array_key_exists($key, $metadata) === true) {
				$accepted[$key] = $metadata[$key];
			}
		}

		$host = trim((string)($metadata['instanceBaseUrl'] ?? ''));
		if ($host !== '') {
			$accepted['instanceBaseUrl'] = OAuth2InstanceOrigin::normalise(candidate: $host);
		}

		return $accepted;
	}//end connectionMetadata()

	/**
	 * Remove a credential metadata object whose vault write failed (mint rollback).
	 *
	 * Best-effort by design: the caller is already unwinding a vault failure and that
	 * error must reach it unmasked, so a delete failure is logged (secret-free) and
	 * swallowed. Worst case the orphan survives and fails closed at broker time.
	 *
	 * @param string $uuid The orphaned credential object's UUID.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function discardOrphanedCredential(string $uuid): void {
		try {
			$this->deleteCredentialObject(uuid: $uuid);
		} catch (Throwable $e) {
			$this->outbound->logger->error(
				'Credential broker: failed to roll back credential {uuid} after its secret could not be stored',
				['uuid' => $uuid, 'exception' => $e]
			);
		}
	}//end discardOrphanedCredential()

	/**
	 * Delete a credential metadata object in the broker's own register and schema, without an RBAC check.
	 *
	 * @param string $uuid The credential object's UUID.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function deleteCredentialObject(string $uuid): void {
		$this->sources->objectService->deleteObject(
			deletion: new ObjectDeletion(
				uuid: $uuid,
				target: $this->target()
			),
			_rbac: false
		);
	}//end deleteCredentialObject()

	/**
	 * A secret with surrounding whitespace removed; null stays null.
	 *
	 * @param string|null $secret The secret as given.
	 *
	 * @return string|null The trimmed secret, or null unchanged.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-credential-secret-is-trimmed-of-surrounding-whitespace-before-storage
	 */
	private static function trimmedSecret(#[\SensitiveParameter] ?string $secret): ?string {
		if ($secret === null) {
			return null;
		}

		return trim($secret);
	}//end trimmedSecret()
}//end class
