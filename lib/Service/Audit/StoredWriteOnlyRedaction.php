<?php

/**
 * Redacts the writeOnly values already stored in one object's audit rows.
 *
 * New entries no longer store a writeOnly value (AuditTrailMapper); rows
 * written before that still hold them. This rewrites such a row's change set
 * to the stored form a new entry gets (PropertyAccessInterface::storedWriteOnlyChanges()), records
 * the act as its own entry and re-seals the hash chain from the first
 * rewritten row, as the archival anonymisation does.
 *
 * Idempotent: a row already in the stored form is left alone, and an object
 * with no row to rewrite gets no act entry and no re-seal.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use DateTime;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\AuditDiffStoreInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;
use Symfony\Component\Uid\UuidV4;

/**
 * One object's stored audit rows brought to the writeOnly stored form.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */
final class StoredWriteOnlyRedaction {

	/**
	 * The action of the entry that records the redaction.
	 */
	public const ACTION = 'audit.writeonly_redaction';

	/**
	 * Constructor.
	 *
	 * @param AuditDiffStoreInterface $store   Reads and rewrites stored diffs, records the act.
	 * @param AuditResealInterface    $chain   Verifies and re-seals the hash chain.
	 * @param PropertyAccessInterface $changes The stored form of a change set.
	 */
	public function __construct(
		private readonly AuditDiffStoreInterface $store,
		private readonly AuditResealInterface $chain,
		private readonly PropertyAccessInterface $changes,
	) {
	}//end __construct()

	/**
	 * Redact one object's stored rows; the ids of the rows rewritten.
	 *
	 * @param Schema   $schema     The object's schema.
	 * @param string   $objectUuid The object.
	 * @param int|null $objectId   The object's id, for the act entry.
	 *
	 * @return list<int> The rewritten row ids; empty when nothing held a writeOnly value.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function redactObject(Schema $schema, string $objectUuid, ?int $objectId = null): array {
		if ($schema->hasWriteOnlyProperties() === false && $schema->getWriteOnlyPaths() === []) {
			return [];
		}

		$rewritten = $this->rewrittenDiffs(schema: $schema, objectUuid: $objectUuid);
		if ($rewritten === []) {
			return [];
		}

		$this->apply(
			rewritten: $rewritten,
			act: self::actEntry(objectUuid: $objectUuid, objectId: $objectId, changed: ['redactedEntries' => array_keys($rewritten)])
		);

		return array_keys($rewritten);
	}//end redactObject()

	/**
	 * Rewrite the rows, record the act with the chain verdict before, re-seal from the first row.
	 *
	 * @param array<int, array<string, mixed>> $rewritten The rewritten diffs, by row id.
	 * @param AuditTrail                       $act       The act entry.
	 *
	 * @return void
	 */
	private function apply(array $rewritten, AuditTrail $act): void {
		$firstId = min(array_keys($rewritten));
		$report  = $this->chain->verifyChain(from: $firstId);
		foreach ($rewritten as $id => $changed) {
			$this->store->rewriteDiff(id: $id, changed: $changed);
		}

		$verdict = ['valid' => ($report['valid'] ?? null), 'brokenAt' => ($report['brokenAt'] ?? null)];
		$act->setChanged(array_merge((array)$act->getChanged(), ['chainBeforeRedaction' => $verdict]));
		$this->store->recordAct(entry: $act);
		$this->chain->resealFrom(fromId: $firstId);
	}//end apply()

	/**
	 * The stored form of every row that still holds a writeOnly value, by row id.
	 *
	 * @param Schema $schema     The object's schema.
	 * @param string $objectUuid The object.
	 *
	 * @return array<int, array<string, mixed>> The rewritten diffs.
	 */
	private function rewrittenDiffs(Schema $schema, string $objectUuid): array {
		$rewritten = [];
		foreach ($this->store->diffsOfObject(objectUuid: $objectUuid) as $id => $changed) {
			$stored = $this->changes->storedWriteOnlyChanges(schema: $schema, changed: $changed);
			if ($stored !== $changed) {
				$rewritten[(int)$id] = $stored;
			}
		}

		return $rewritten;
	}//end rewrittenDiffs()

	/**
	 * The entry that records the redaction.
	 *
	 * @param string               $objectUuid The object.
	 * @param int|null             $objectId   The object's id.
	 * @param array<string, mixed> $changed    What was redacted, and the chain before.
	 *
	 * @return AuditTrail The act entry.
	 */
	private static function actEntry(string $objectUuid, ?int $objectId, array $changed): AuditTrail {
		$entry = new AuditTrail();
		$entry->setUuid((string)new UuidV4());
		$entry->setAction(self::ACTION);
		$entry->setObjectUuid($objectUuid);
		if ($objectId !== null) {
			$entry->setObject($objectId);
		}

		$entry->setUser('system');
		$entry->setUserName('System');
		$entry->setChanged($changed);
		$entry->setCreated(new DateTime());

		return $entry;
	}//end actEntry()
}//end class
