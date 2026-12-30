<?php

/**
 * Removes a brokered credential's stored secret when its object is deleted through any route.
 *
 * DELETE /api/credentials/{id} removes the secret itself (CredentialDeletion). A delete
 * through the generic objects API did not, so the secret outlived its credential for the
 * whole retention of the soft-deleted object. This listener closes that gap: on every
 * delete of a `brokeredcredential` object, soft or permanent, it asks the credential
 * store to remove the secret. The store's delete is idempotent, so the controller path
 * removing it first is harmless.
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
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialSecretPurgeListenerInterface;
use OCP\EventDispatcher\Event;
use Throwable;

/**
 * Deletes the stored secret of a deleted `brokeredcredential` object.
 *
 * @spec openspec/changes/credential-delete-purges-secret/specs/credential-broker/spec.md#requirement-deleting-a-credential-by-any-route-removes-its-stored-secret
 *
 * @implements CredentialSecretPurgeListenerInterface<Event>
 */
final class CredentialSecretPurgeListener implements CredentialSecretPurgeListenerInterface {
	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface   $schemaSlugs Names the deleted object's schema (id to slug map).
	 * @param CredentialSecretRemoval $removal     Removes the stored secret, logging a failure.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaSlugs,
		private readonly CredentialSecretRemoval $removal,
	) {
	}//end __construct()

	/**
	 * Remove the secret of a deleted brokered credential; any other event or object is ignored.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/credential-delete-purges-secret/specs/credential-broker/spec.md#requirement-deleting-a-credential-by-any-route-removes-its-stored-secret
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectDeletedEvent) === false || $this->isCredential(object: $event->getObject()) === false) {
			return;
		}

		$this->removal->remove(object: $event->getObject());
	}//end handle()

	/**
	 * Whether the object is a brokered credential.
	 *
	 * @param ObjectEntity $object The deleted object.
	 *
	 * @return bool
	 */
	private function isCredential(ObjectEntity $object): bool {
		$schemaId = (string)$object->getSchema();
		if ($schemaId === '' || (string)$object->getUuid() === '') {
			return false;
		}

		try {
			return ($this->schemaSlugs->getIdToSlugMap()[$schemaId] ?? null) === CredentialBrokerStoreInterface::SCHEMA;
		} catch (Throwable) {
			return false;
		}
	}//end isCredential()
}//end class
