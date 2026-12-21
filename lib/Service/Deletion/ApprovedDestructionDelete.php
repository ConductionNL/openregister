<?php

/**
 * ApprovedDestructionDelete — deletes an object once its destruction is approved.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Deletion
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deletion;

use LogicException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Service\Object\DeleteObject;
use OCA\OpenRegister\Service\Object\DeletionOptions;
use OCA\OpenRegister\Service\Object\DeletionRequest;
use OCA\OpenRegister\Service\Object\RetentionDestruction;
use OCA\OpenRegister\Service\Object\RetentionDestructionInterface;

/**
 * The delete behind DestructionServices::delete(): the unscoped delete, inside the retention destruction frame.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deletion
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
final class ApprovedDestructionDelete {
	/**
	 * Wire the deleter and the frame.
	 *
	 * @param DeleteObject|null                  $deleter              Deletes an object for an approved destruction; the
	 *                                                                 container always resolves it, null only where a
	 *                                                                 test never deletes.
	 * @param RetentionDestructionInterface|null $retentionDestruction The scope the guards read as an approved
	 *                                                                 destruction; null uses the shared one.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ?DeleteObject $deleter=null,
		private readonly ?RetentionDestructionInterface $retentionDestruction=null,
	) {
	}//end __construct()

	/**
	 * Delete the object of an approved destruction, without RBAC or multitenancy, inside the retention destruction frame.
	 *
	 * @param ObjectDeletion $deletion The object's uuid, its register and schema, and whether the delete is permanent.
	 *
	 * @return bool Whether the object was deleted.
	 *
	 * @throws LogicException When no object deleter is wired.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function delete(ObjectDeletion $deletion): bool {
		$deleter = $this->deleter ?? throw new LogicException('No object deleter is wired for an approved destruction.');
		$request = new DeletionRequest(
			register: $deletion->target->register,
			schema: $deletion->target->schema,
			uuid: $deletion->uuid,
			options: new DeletionOptions(permanent: $deletion->permanent)
		);
		$scope   = $this->retentionDestruction ?? new RetentionDestruction();

		return (bool)$scope->run(fn (): bool => $deleter->deleteObject($request, false, false));
	}//end delete()
}//end class
