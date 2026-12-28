<?php

/**
 * OpenRegister InjectableSecretWrites
 *
 * The broker's two writes to an admitted inject-only credential: the in-place rewrite and the field update.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use Closure;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes to a credential the broker has already admitted.
 *
 * The broker runs its guards (access, allowed app) and decides from the provider
 * whether the credential may be written at all; this class then refuses when that
 * decision says no or no writer is configured, performs the write, and logs it.
 * A refusal logs the same server-side reason and throws the same static
 * {@see CredentialAccessDeniedException} the broker's own guards throw. The broker
 * builds one per write.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) CredentialAdmission::scopeOf, the pure scope read the broker uses too.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-an-allowed-app-rewrites-an-inject-only-secret-in-place
 * @spec openspec/specs/credential-broker/spec.md#requirement-an-allowed-app-updates-fields-of-a-json-document-credential-atomically
 */
final readonly class InjectableSecretWrites {
	/**
	 * Constructor.
	 *
	 * @param InjectableSecretWriter|null $writer The writer of the secret store; null refuses every write.
	 * @param LoggerInterface             $logger The broker's logger, for the refusal and audit lines.
	 */
	public function __construct(
		private ?InjectableSecretWriter $writer,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Replace the stored secret of an admitted credential under the same id.
	 *
	 * @param array<string, mixed> $data      The admitted credential's data; scope and owner are read from it.
	 * @param string               $uuid      The credential's uuid.
	 * @param string               $secret    The new secret.
	 * @param bool                 $plain     Whether the credential is a plain inject-only secret.
	 * @param string               $appId     The calling app, for the log line.
	 *
	 * @return void
	 *
	 * @throws CredentialAccessDeniedException When the credential is not a plain inject-only secret, there is no writer, or the write is refused.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-an-allowed-app-rewrites-an-inject-only-secret-in-place
	 */
	public function rewrite(array $data, string $uuid, #[\SensitiveParameter] string $secret, bool $plain, string $appId): void {
		$writer = $this->writer;
		if ($plain === false || $writer === null) {
			$this->deny(reason: 'only a plain inject-only secret is rewritten in place', credentialId: $uuid);
		}

		$slot = self::slotOf(uuid: $uuid, data: $data);
		$writer->write(uuid: $slot->uuid, secret: $secret, scope: $slot->scope, owner: $slot->owner);
		$this->logger->info('[CredentialBroker] secret rewritten in place by ' . $appId . ': ' . $uuid);
	}//end rewrite()

	/**
	 * Set and unset top-level fields of an admitted credential's JSON document under its lock.
	 *
	 * @param array<string, mixed> $data     The admitted credential's data; scope and owner are read from it.
	 * @param string               $uuid     The credential's uuid.
	 * @param CredentialFieldChanges $changes The fields to set and unset.
	 * @param bool                 $heldHere Whether the credential is inject-only and its secret is held here.
	 * @param Closure              $read     Reads the stored document: `fn (): ?string`.
	 *
	 * @return string The version of the new document.
	 *
	 * @throws CredentialAccessDeniedException  When the credential may not be updated, there is no writer, or the document is refused.
	 * @throws CredentialFieldConflictException When another write holds the lock or the document changed since it was read.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-an-allowed-app-updates-fields-of-a-json-document-credential-atomically
	 */
	public function updateFields(array $data, string $uuid, CredentialFieldChanges $changes, bool $heldHere, Closure $read): string {
		$writer = $this->writer;
		if ($heldHere === false || $writer === null) {
			$this->deny(reason: 'only an inject-only credential held here has its fields updated', credentialId: $uuid);
		}

		return $writer->updateFields(slot: self::slotOf(uuid: $uuid, data: $data), changes: $changes, read: $read);
	}//end updateFields()

	/**
	 * Run a field update and write one audit line for it, whatever its outcome; never a value.
	 *
	 * @param InjectableSecretRequest $request The credential, the calling app and the acting user, as the caller asked.
	 * @param CredentialFieldChanges  $changes The fields to set and unset.
	 * @param Closure                 $update  Runs the guarded update: `fn (): string`, answering the new version.
	 *
	 * @return string The version of the new document.
	 *
	 * @throws Throwable Whatever the update throws, after the audit line is written.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-an-allowed-app-updates-fields-of-a-json-document-credential-atomically
	 */
	public function audited(InjectableSecretRequest $request, CredentialFieldChanges $changes, Closure $update): string {
		$result = 'updated';
		try {
			return $update();
		} catch (Throwable $e) {
			$result = 'refused: ' . get_class($e);
			throw $e;
		} finally {
			$this->logger->info(
				'[CredentialBroker] credential fields updated',
				[
					'credential' => $request->credentialId,
					'app'        => $request->appId,
					'actingUser' => $request->actingUserId,
					'set'        => $changes->setNames(),
					'unset'      => $changes->unset,
					'result'     => $result,
				]
			);
		}//end try
	}//end audited()

	/**
	 * The store slot of an admitted credential: its uuid, its scope and its owner.
	 *
	 * @param string               $uuid The credential's uuid.
	 * @param array<string, mixed> $data The admitted credential's data.
	 *
	 * @return CredentialSlot The slot.
	 */
	private static function slotOf(string $uuid, array $data): CredentialSlot {
		return new CredentialSlot(
			uuid: $uuid,
			scope: CredentialAdmission::scopeOf(data: $data),
			owner: (string)($data['owner'] ?? ($data['@self']['owner'] ?? ''))
		);
	}//end slotOf()

	/**
	 * Log the real reason server-side and refuse with the broker's static message.
	 *
	 * @param string $reason       The real, secret-free reason.
	 * @param string $credentialId The credential uuid, for correlation.
	 *
	 * @return never
	 *
	 * @throws CredentialAccessDeniedException Always.
	 */
	private function deny(string $reason, string $credentialId): never {
		$this->logger->warning(
			'[CredentialBrokerService] request denied: ' . $reason,
			['credential' => $credentialId]
		);
		throw new CredentialAccessDeniedException(message: 'Request not permitted');
	}//end deny()
}//end class
