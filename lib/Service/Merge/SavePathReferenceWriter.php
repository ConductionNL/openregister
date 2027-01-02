<?php

/**
 * SavePathReferenceWriter: writes one reference move through the save path, with RBAC.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Merge
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-relinks-every-reference-to-the-losing-record
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Merge;

use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectAccess;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\WriteCause;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the referencing object and saves it with the moved field, both with
 * RBAC and multitenancy on, so the merging user's rights, the schema's
 * validation and the audit trail all apply. A refusal of any kind leaves the
 * object as it was and answers false; nothing is forced (design D-1).
 *
 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-relinks-every-reference-to-the-losing-record
 */
final class SavePathReferenceWriter implements ReferenceWriterInterface {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects The object read and save path.
	 * @param LoggerInterface           $logger  Receives a write that failed for another reason than rights.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Apply one move as the actor; false when it could not be written.
	 *
	 * @param ReferenceMove $move  The field to rewrite, with its new value.
	 * @param string        $actor The merging user, who is the session's user.
	 *
	 * @return bool True when the move was written.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-relinks-every-reference-to-the-losing-record
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	#[\Override]
	public function write(ReferenceMove $move, string $actor): bool {
		try {
			return $this->relink(move: $move);
		} catch (NotAuthorizedException $e) {
			return false;
		} catch (Throwable $e) {
			$this->logger->warning(
				'[SavePathReferenceWriter] "' . $actor . '" could not relink "' . $move->path . '" on "' . $move->objectUuid . '": ' . $e->getMessage()
			);
			return false;
		}//end try
	}//end write()

	/**
	 * Load the referencing object, point its path at the new uuid and save it, all with RBAC and tenancy on.
	 *
	 * @param ReferenceMove $move The object, the path and the uuid it now points at.
	 *
	 * @return bool False when the object is not there.
	 *
	 * @throws NotAuthorizedException When the caller may not read or write the object.
	 */
	private function relink(ReferenceMove $move): bool {
		$entity = (new WriteCause())->asLookup(fn () => $this->objects->find(id: $move->objectUuid, access: ObjectAccess::Scoped));
		if ($entity === null) {
			return false;
		}

		$data = RoundTripDates::normalise(data: ($entity->getObject() ?? []));
		$data[$move->path] = $move->after;
		$entity->setObject($data);
		$target = new ObjectFindTarget(register: $entity->getRegister(), schema: $entity->getSchema());
		$options = new ObjectSaveOptions(target: $target, uuid: $entity->getUuid());
		$this->objects->saveObject(object: $entity, options: $options, _rbac: true, _multitenancy: true);

		return true;
	}//end relink()
}//end class
