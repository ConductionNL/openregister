<?php

/**
 * Removes the stored secret of one deleted brokered credential, logging a failure instead of throwing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Asks the credential store to remove a deleted credential's secret in the credential's own scope.
 *
 * @spec openspec/changes/credential-delete-purges-secret/specs/credential-broker/spec.md#requirement-deleting-a-credential-by-any-route-removes-its-stored-secret
 */
final class CredentialSecretRemoval {
	/**
	 * Constructor.
	 *
	 * @param CredentialStore $store  Removes the stored secret.
	 * @param LoggerInterface $logger Records a secret that could not be removed, by uuid only.
	 */
	public function __construct(
		private readonly CredentialStore $store,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Remove the credential's stored secret; a failure is logged, never thrown.
	 *
	 * @param ObjectEntity $object The deleted credential.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/credential-delete-purges-secret/specs/credential-broker/spec.md#requirement-deleting-a-credential-by-any-route-removes-its-stored-secret
	 */
	public function remove(ObjectEntity $object): void {
		$uuid = (string)$object->getUuid();
		try {
			$this->store->delete($uuid, self::scopeOf(data: $object->getObject()));
		} catch (Throwable $error) {
			$this->logger->error(
				'[CredentialSecretPurgeListener] the stored secret of deleted credential {uuid} could not be removed: {class}',
				['uuid' => $uuid, 'class' => $error::class]
			);
		}
	}//end remove()

	/**
	 * The credential's scope: `organisation` when it says so, else `personal`.
	 *
	 * @param array<string,mixed> $data The credential object's data.
	 *
	 * @return string
	 */
	private static function scopeOf(array $data): string {
		if ((string)($data['scope'] ?? '') === 'organisation') {
			return 'organisation';
		}

		return 'personal';
	}//end scopeOf()
}//end class
