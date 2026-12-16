<?php

/**
 * Seals a line about one object into the audit hash chain.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\AuditTrail
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\AuditTrail;

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\ObjectAuditSealInterface;
use Throwable;

/**
 * The audit mapper behind {@see ObjectAuditSealInterface}.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
 */
class ObjectAuditSeal implements ObjectAuditSealInterface {

	/**
	 * Constructor.
	 *
	 * @param AuditTrailMapperInterface $auditTrails The sealing audit insert path.
	 */
	public function __construct(
		private readonly AuditTrailMapperInterface $auditTrails,
	) {
	}//end __construct()

	/**
	 * Write one line about an object into the hash chain, under a uuid the caller chose.
	 *
	 * @param ObjectEntityInterface $object The object the line is about.
	 * @param string                $action The audit action.
	 * @param array<string, mixed>  $fields Merged into the line's changes.
	 * @param string                $uuid   The uuid the line carries.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the object is not a stored object entity.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
	 */
	#[\Override]
	public function sealObjectLine(ObjectEntityInterface $object, string $action, array $fields, string $uuid): void {
		if ($object instanceof ObjectEntity === false) {
			throw new InvalidArgumentException('Only a stored object entity can be sealed into the audit trail.');
		}

		$row = $this->auditTrails->buildEntry(change: new AuditedChange(old: $object, new: $object, action: $action));
		$row->setChanged(array_merge($row->getChanged(), $fields));
		$row->setUuid($uuid);

		$this->auditTrails->insertAuditTrails(entries: [$row]);
	}//end sealObjectLine()

	/**
	 * The chain hashes of a sealed line.
	 *
	 * @param string $uuid The line's uuid.
	 *
	 * @return array{hash: string|null, previousHash: string|null}|null The hashes, or null when the line cannot be read.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
	 */
	#[\Override]
	public function chainHashesOf(string $uuid): ?array {
		try {
			$rows = $this->auditTrails->findTrail(query: new ListQuery(limit: 1, filters: ['uuid' => $uuid]));
		} catch (Throwable) {
			return null;
		}

		$row = ($rows[0] ?? null);
		if (is_object($row) === false) {
			return null;
		}

		return ['hash' => $row->getHash(), 'previousHash' => $row->getPreviousHash()];
	}//end chainHashesOf()
}//end class
