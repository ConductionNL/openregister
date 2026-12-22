<?php

/**
 * OpenRegister ExampleSetRowDeletes
 *
 * Deletes the rows an example set removes, as the system, refusing a row under a legal hold.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use Closure;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * ExampleSetRowDeletes
 *
 * Deletes the rows an example set removes, as the system, refusing a row under a legal hold.
 *
 * @spec openspec/specs/example-sets/spec.md
 */
class ExampleSetRowDeletes {


	/**
	 * Constructor.
	 *
	 * @param Closure            $objectService Answers the ObjectOperationsInterface, or null when it is not there.
	 * @param ExampleSetRowReads $reads         Reads a row before it is deleted.
	 * @param LoggerInterface    $logger        Logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly Closure $objectService,
		private readonly ExampleSetRowReads $reads,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Delete one row the set's install record lists; '' when it is gone, otherwise why not.
	 *
	 * Removing an example set is an administrative act on data the set itself
	 * wrote, not a user deleting a record. So a row of a schema that declares
	 * `x-openregister-archival` is deleted through the system path the
	 * retention sweep uses (`_retentionSweep: true`), and, as on that path, a
	 * row under an active legal hold is never deleted. The remover is the only
	 * caller, and only with ids from the install record.
	 *
	 * @param ObjectRef $ref The register slug, the schema slug and the row's id, as the install record holds it.
	 *
	 * @return string '' when the row is gone; otherwise the reason it stays.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-what-the-set-wrote-even-in-an-archival-schema-and-says-why-anything-stays-req-exs-022
	 */
	public function deleteRecorded(ObjectRef $ref): string {
		$service = ($this->objectService)();
		if ($service === null) {
			return 'OpenRegister\'s object service is not available';
		}

		$refusal = self::refusalBeforeDelete(read: $this->readBeforeDelete(service: $service, ref: $ref));
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->deleteFound(service: $service, ref: $ref);
	}//end deleteRecorded()

	/**
	 * What stops a recorded object being deleted: a failed read, or a legal hold. Empty when it is already gone.
	 *
	 * @param array{row: mixed, error: string} $read The read before the delete.
	 *
	 * @return string|null Null when the object may be deleted.
	 */
	private static function refusalBeforeDelete(array $read): ?string {
		if ($read['error'] !== '') {
			return $read['error'];
		}

		if ($read['row']?->hasActiveLegalHold() === true) {
			return 'it is under an active legal hold';
		}

		if ($read['row'] === null) {
			return '';
		}

		return null;
	}//end refusalBeforeDelete()

	/**
	 * The row a delete is about, null when OpenRegister says it is not there, or why it could not be read.
	 *
	 * Only a row OpenRegister says is not there is gone; a read that failed
	 * proves nothing, so the row stays in the record and the reason is named.
	 *
	 * @param ObjectOperationsInterface $service The object service.
	 * @param ObjectRef                 $ref     The register slug, the schema slug and the row's id.
	 *
	 * @return array{row: ObjectEntity|null, error: string}
	 */
	private function readBeforeDelete(ObjectOperationsInterface $service, ObjectRef $ref): array {
		try {
			$row = $this->reads->findUnscoped(service: $service, ref: $ref);
		} catch (DoesNotExistException) {
			return ['row' => null, 'error' => ''];
		} catch (Throwable $e) {
			$context = ['schema' => $ref->schema, 'id' => $ref->id, 'reason' => $e->getMessage()];
			$this->logger->warning('OpenRegister: example set read before delete failed', $context);
			return ['row' => null, 'error' => 'it could not be read: '.$e->getMessage()];
		}

		return ['row' => $row, 'error' => ''];
	}//end readBeforeDelete()

	/**
	 * Delete a row that was read, through the system path; '' when it is gone, otherwise why not.
	 *
	 * @param ObjectOperationsInterface $service The object service.
	 * @param ObjectRef                 $ref     The register slug, the schema slug and the row's id.
	 *
	 * @return string
	 */
	private function deleteFound(ObjectOperationsInterface $service, ObjectRef $ref): string {
		try {
			$deleted = self::deleteInSweep(service: $service, ref: $ref);
		} catch (Throwable $e) {
			$this->logger->warning('OpenRegister: example set delete failed', ['schema' => $ref->schema, 'id' => $ref->id, 'reason' => $e->getMessage()]);
			return $e->getMessage();
		}

		if ($deleted === false) {
			return 'OpenRegister did not delete it';
		}

		return '';
	}//end deleteFound()

	/**
	 * Delete one object with RBAC and multitenancy off, as a retention sweep does.
	 *
	 * @param ObjectOperationsInterface $service The object service.
	 * @param ObjectRef                 $ref     The object.
	 *
	 * @return bool Whether it was deleted.
	 */
	private static function deleteInSweep(ObjectOperationsInterface $service, ObjectRef $ref): bool {
		return $service->deleteObject(
			deletion: new ObjectDeletion(uuid: $ref->id, target: new ObjectFindTarget(register: $ref->register, schema: $ref->schema)),
			_rbac: false,
			_multitenancy: false,
			_retentionSweep: true
		);
	}//end deleteInSweep()

}//end class
