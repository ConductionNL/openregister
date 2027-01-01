<?php

/**
 * The outcomes of the expiry sweep: one object's action with its audit entry, and the report they are counted in.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Retention
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/expired-object-sweep/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Retention;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Archival\ObjectTrailRedaction;
use OCA\OpenRegister\Service\Archival\TrailRedactionRequest;
use OCA\OpenRegister\Kernel\Contracts\Core\ExpiredObjectStoreInterface;

/**
 * Deletes, anonymises, archives or keeps one expired object for ExpiredObjectSweeper.
 *
 * @spec openspec/specs/expired-object-sweep/spec.md
 */
final class ExpiredSweepOutcomes {

	/**
	 * Constructor.
	 *
	 * @param ExpiredObjectStoreInterface $store Where the objects live; the sweeper reads its
	 *                                           opted-in tables and expired batches from it too.
	 * @param ObjectTrailRedaction        $trail Takes removed values out of the audit trail.
	 */
	public function __construct(
		public readonly ExpiredObjectStoreInterface $store,
		private readonly ObjectTrailRedaction $trail,
	) {
	}//end __construct()

	/**
	 * A report for one table with every count at zero.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return array{register: string, schema: string, deleted: int, anonymised: int, archived: int, kept: int, held: int, failed: int, left: int}
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md
	 */
	public function emptyReport(Register $register, Schema $schema): array {
		$counts = array_fill_keys(['deleted', 'anonymised', 'archived', 'kept', 'held', 'failed', 'left'], 0);
		return [
			'register' => (string)($register->getSlug() ?? $register->getId()),
			'schema' => (string)($schema->getSlug() ?? $schema->getId()),
		] + $counts;
	}//end emptyReport()

	/**
	 * Delete, anonymise, archive or keep one object, by the action its expiry declares, and write its audit entry.
	 *
	 * @param ExpiredTableSweep $sweep  The register, schema and expiry.
	 * @param ObjectEntity      $object The object.
	 *
	 * @return string deleted, anonymised, archived, kept or failed.
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md
	 */
	public function apply(ExpiredTableSweep $sweep, ObjectEntity $object): string {
		return match ($sweep->declaration->actionFor(data: $object->getObject())) {
			ExpiryDeclaration::ACTION_DELETE => $this->delete(sweep: $sweep, object: $object),
			ExpiryDeclaration::ACTION_ARCHIVE => $this->archive(sweep: $sweep, object: $object),
			ExpiryDeclaration::ACTION_KEEP => $this->keep(sweep: $sweep, object: $object),
			default => $this->anonymise(sweep: $sweep, object: $object),
		};
	}//end apply()

	/**
	 * The audit context every action records: the expiry the object had, read before the action clears it.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array{expires: string|null}
	 */
	private static function auditContext(ObjectEntity $object): array {
		return ['expires' => $object->getExpires()?->format(DATE_ATOM)];
	}//end auditContext()

	/**
	 * Delete one object and audit it.
	 *
	 * @param ExpiredTableSweep $sweep  The register and schema.
	 * @param ObjectEntity      $object The object.
	 *
	 * @return string deleted or failed.
	 */
	private function delete(ExpiredTableSweep $sweep, ObjectEntity $object): string {
		$context = self::auditContext(object: $object);
		if ($this->store->delete(register: $sweep->register, schema: $sweep->schema, object: $object) === false) {
			return 'failed';
		}

		$this->store->audit(object: $object, action: ExpiredObjectSweeper::AUDIT_DELETED, context: $context);
		return 'deleted';
	}//end delete()

	/**
	 * Archive one object and audit it.
	 *
	 * @param ExpiredTableSweep $sweep  The register and schema.
	 * @param ObjectEntity      $object The object.
	 *
	 * @return string archived.
	 */
	private function archive(ExpiredTableSweep $sweep, ObjectEntity $object): string {
		$context = self::auditContext(object: $object);
		$this->store->archive(register: $sweep->register, schema: $sweep->schema, object: $object, reason: ExpiredObjectSweeper::ARCHIVE_REASON);
		$this->store->audit(object: $object, action: ExpiredObjectSweeper::AUDIT_ARCHIVED, context: $context);
		return 'archived';
	}//end archive()

	/**
	 * Keep one object (its expiry cleared) and audit it.
	 *
	 * @param ExpiredTableSweep $sweep  The register and schema.
	 * @param ObjectEntity      $object The object.
	 *
	 * @return string kept.
	 */
	private function keep(ExpiredTableSweep $sweep, ObjectEntity $object): string {
		$context = self::auditContext(object: $object);
		$this->store->keep(register: $sweep->register, schema: $sweep->schema, object: $object);
		$this->store->audit(object: $object, action: ExpiredObjectSweeper::AUDIT_KEPT, context: $context);
		return 'kept';
	}//end keep()

	/**
	 * Anonymise one object and audit it. The removed values first leave the
	 * object's earlier audit entries.
	 *
	 * @param ExpiredTableSweep $sweep  The register, schema and expiry.
	 * @param ObjectEntity      $object The object.
	 *
	 * @return string anonymised.
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md#requirement-anonymisation-takes-the-removed-values-out-of-the-audit-trail-req-exp-004
	 */
	private function anonymise(ExpiredTableSweep $sweep, ObjectEntity $object): string {
		$context = self::auditContext(object: $object) + ['kept' => $sweep->declaration->keep];
		// The trail first: a redaction that fails leaves the object as it was, so the next run takes it again.
		$anonymised = $this->redactTrail(declaration: $sweep->declaration, object: $object);
		$this->store->anonymise(register: $sweep->register, schema: $sweep->schema, object: $object, data: $anonymised);
		$this->store->audit(object: $object, action: ExpiredObjectSweeper::AUDIT_ANONYMISED, context: $context);

		return 'anonymised';
	}//end anonymise()

	/**
	 * Anonymise an object's data, and take the removed values out of its earlier audit entries.
	 * The object's own identity is always kept; the act entry names the sweep as the job.
	 *
	 * @param ExpiryDeclaration $declaration The schema's expiry.
	 * @param ObjectEntity      $object      The object.
	 *
	 * @return array<string, mixed> The object's data after anonymisation.
	 */
	private function redactTrail(ExpiryDeclaration $declaration, ObjectEntity $object): array {
		$anonymised = $declaration->anonymised(data: $object->getObject());
		$this->trail->redactTrail(
			object: $object,
			redaction: new TrailRedactionRequest(
				profile: ExpiredObjectSweeper::AUDIT_ANONYMISED,
				keep: array_values(array_unique(array_merge($declaration->keep, ['id']))),
				after: $anonymised,
				job: ExpiredObjectSweeper::TRAIL_JOB
			)
		);

		return $anonymised;
	}//end redactTrail()
}//end class
