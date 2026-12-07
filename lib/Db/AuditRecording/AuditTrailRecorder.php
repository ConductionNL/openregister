<?php
/**
 * OpenRegister AuditTrailRecorder
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\AuditRecording
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\AuditRecording;

use OCA\OpenRegister\Db\AuditTrail\PurposeRefusal;
use OCA\OpenRegister\Db\AuditTrail\SlugBackfill;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * Answers Core's AuditRecorderInterface over the audit trail mapper.
 *
 * Each method delegates once, with the same arguments and the same failure behaviour; the row the
 * mapper returns is dropped (recordChange, recordSlugBackfill, recordPurposeRefusal) or serialised
 * (trailOf), so the port's callers never hold an audit row.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */
final class AuditTrailRecorder implements AuditRecorderInterface {

	/**
	 * Constructor.
	 *
	 * @param AuditTrailMapperInterface $mapper The audit trail mapper.
	 */
	public function __construct(
		private readonly AuditTrailMapperInterface $mapper,
	) {
	}//end __construct()

	/**
	 * Record the change from one state of an object to another.
	 *
	 * @param ObjectEntity|null $old The object before the change (null on create).
	 * @param ObjectEntity|null $new The object after the change (null on delete).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function recordChange(?ObjectEntity $old, ?ObjectEntity $new): void {
		$this->mapper->createAuditTrail(old: $old, new: $new);
	}//end recordChange()

	/**
	 * Record one slug backfill run.
	 *
	 * @param SlugBackfill $backfill The changes, the summary and the register/schema it ran on.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function recordSlugBackfill(SlugBackfill $backfill): void {
		$this->mapper->recordSlugBackfill(backfill: $backfill);
	}//end recordSlugBackfill()

	/**
	 * Record a read refused for want of a usable purpose.
	 *
	 * @param PurposeRefusal $refusal The rule, the purpose named, and the register and schema read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	public function recordPurposeRefusal(PurposeRefusal $refusal): void {
		$this->mapper->recordPurposeRefusal(refusal: $refusal);
	}//end recordPurposeRefusal()

	/**
	 * One page of the audit trail, each entry as its serialised fields.
	 *
	 * @param ListQuery $query The limit, offset, filters, sort and search.
	 *
	 * @return list<array<string, mixed>> The entries.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function trailOf(ListQuery $query): array {
		$entries = [];
		foreach ($this->mapper->findTrail(query: $query) as $row) {
			$entries[] = $row->jsonSerialize();
		}

		return $entries;
	}//end trailOf()
}//end class
