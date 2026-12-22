<?php

/**
 * Break-glass takes read from the audit trail, shared into BreakGlassService.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\AuditTrail\ActionLookupOptions;
use OCA\OpenRegister\Kernel\Contracts\AuditRecordInterface;
use Throwable;

/**
 * Break-glass takes read from the audit trail, shared into BreakGlassService.
 */
trait BreakGlassTakeReads {

	/**
	 * The takes recorded on one record, newest first; none when the trail cannot be read.
	 *
	 * @param string $objectUuid The record.
	 *
	 * @return array<int, BreakGlassTake> The takes.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
	 */
	public function takesOn(string $objectUuid): array {
		try {
			$rows = $this->trail->findObjectActions(
				objectUuid: $objectUuid,
				options: new ActionLookupOptions(actions: [self::TAKEN_ACTION], limit: self::TAKES_READ)
			);
		} catch (Throwable $e) {
			// Fail CLOSED: a take that cannot be read admits nobody.
			$this->runtime->logger->warning(
				message: '[BreakGlassService] Could not read the emergency takes; none holds',
				context: ['file' => __FILE__, 'line' => __LINE__, 'objectUuid' => $objectUuid, 'error' => $e->getMessage()]
			);
			return [];
		}

		$takes = [];
		foreach ($rows as $row) {
			$take = $this->takeOf(row: $row);
			if ($take !== null) {
				$takes[] = $take;
			}
		}

		return $takes;
	}//end takesOn()

	/**
	 * The take one trail row holds, only when the row's actor is its grantee.
	 *
	 * The actor check means a row naming somebody else as grantee, however it
	 * got there, grants that somebody nothing.
	 *
	 * @param mixed $row One trail row.
	 *
	 * @return BreakGlassTake|null The take.
	 */
	private function takeOf(mixed $row): ?BreakGlassTake {
		if (($row instanceof AuditRecordInterface) === false || $row->getAction() !== self::TAKEN_ACTION) {
			return null;
		}

		return $this->ownTake(row: $row);
	}//end takeOf()

	/**
	 * The take a TAKEN row holds, only when the row's actor is its grantee.
	 *
	 * @param AuditRecordInterface $row One TAKEN trail row.
	 *
	 * @return BreakGlassTake|null The take.
	 */
	private function ownTake(AuditRecordInterface $row): ?BreakGlassTake {
		$take = BreakGlassTake::fromContext(context: $row->getChanged());
		if ($take === null || $take->grantee !== $row->getUser()) {
			return null;
		}

		return $take;
	}//end ownTake()
}//end trait
