<?php

/**
 * The rights a flow step that changes objects checks, and the identity it acts under.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectReadRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectUpdateRightsInterface;
use OCA\OpenRegister\Service\Rbac\NoteAuthorVerdict;
use OCA\OpenRegister\Service\WriteCause;
use OCP\IUser;
use RuntimeException;
use Throwable;

/**
 * Scopes work to the run identity, refuses objects it may not update, and asks whether a person may read one.
 *
 * Every check fails closed: an object that cannot be loaded, or a check that
 * cannot be made, counts as a refusal.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 */
class ObjectStepRights {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface   $objects    Scopes work to an identity and loads objects.
	 * @param ObjectUpdateRightsInterface $update     Answers whether an account may update an object.
	 * @param ObjectReadRightsInterface   $read       Answers whether an account may read an object.
	 * @param SchemaMapperInterface       $schemas    Loads an object's schema for the read check.
	 * @param NoteAuthorVerdict|null      $noteAs     Answers whether an account may file a note under another account.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly ObjectUpdateRightsInterface $update,
		private readonly ObjectReadRightsInterface $read,
		private readonly SchemaMapperInterface $schemas,
		private readonly ?NoteAuthorVerdict $noteAs = null,
	) {
	}//end __construct()

	/**
	 * Run an operation as an account.
	 *
	 * @param IUser    $actor     The account.
	 * @param callable $operation The work.
	 *
	 * @return mixed What the work returns.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	public function runAs(IUser $actor, callable $operation): mixed {
		return $this->objects->runAs($actor, $operation);
	}//end runAs()

	/**
	 * Refuse an object the account may not update.
	 *
	 * @param string $uuid    The object uuid.
	 * @param IUser  $actor   The account.
	 * @param string $refusal The message of the refusal.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the object cannot be loaded or may not be updated.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	public function requireUpdate(string $uuid, IUser $actor, string $refusal): void {
		try {
			$mayWrite = $this->update->mayUpdateObject(uuid: $uuid, userId: $actor->getUID());
		} catch (Throwable $e) {
			$mayWrite = false;
		}

		if ($mayWrite === false) {
			throw new RuntimeException($refusal);
		}
	}//end requireUpdate()

	/**
	 * Whether the account holds `noteAs` on the object; false when it cannot be loaded or checked.
	 *
	 * @param string $uuid  The object uuid.
	 * @param IUser  $actor The account.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/note-as-another-author-right/specs/flow-object-notes-and-follows/spec.md
	 */
	public function mayNoteAs(string $uuid, IUser $actor): bool {
		if ($this->noteAs === null) {
			return false;
		}

		try {
			$object = (new WriteCause())->asLookup(fn () => $this->objects->find(id: $uuid));
			if (($object instanceof ObjectEntity) === false) {
				return false;
			}

			$schema = $this->schemas->find((string)$object->getSchema());
		} catch (Throwable $e) {
			return false;
		}

		return $this->noteAs->mayNoteAs(userId: $actor->getUID(), schema: $schema, object: $object);
	}//end mayNoteAs()

	/**
	 * The object, when the account may read it; null when it may not or it cannot be checked.
	 *
	 * @param string $uuid   The object uuid.
	 * @param IUser  $reader The account.
	 *
	 * @return ObjectEntity|null The object.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	public function readableBy(string $uuid, IUser $reader): ?ObjectEntity {
		try {
			// A lookup for the check, not a person opening the object: no recent read is recorded.
			$object = (new WriteCause())->asLookup(fn () => $this->objects->find(id: $uuid));
			if (($object instanceof ObjectEntity) === false) {
				return null;
			}

			$schema = $this->schemas->find((string)$object->getSchema());
			if ($this->read->mayRead(userId: $reader->getUID(), object: $object, schema: $schema) === false) {
				return null;
			}
		} catch (Throwable $e) {
			return null;
		}

		return $object;
	}//end readableBy()
}//end class
