<?php

/**
 * The plan reads CasePlanService answers with.
 *
 * The rows of one plan (visible to the caller, or unconditionally for a system caller), the plan
 * as returned with its audit, and one page of items across cases by type and state.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Case
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-the-case-is-the-openregister-object
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Case;

use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Db\CaseItemAudit;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Plan reads and their visibility check.
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-the-case-is-the-openregister-object
 */
final class CasePlanReads {

	/**
	 * Constructor.
	 *
	 * @param CasePlanStore $store The plan-item table, the audit, the transaction and the failure log.
	 * @param CasePlanAnchorAccess $anchorAccess The fail-closed decisions, the anchor reader and the result write-through.
	 */
	public function __construct(
		private readonly CasePlanStore $store,
		private readonly CasePlanAnchorAccess $anchorAccess,
	) {
	}//end __construct()

	/**
	 * The read shape of a plan: settings, rows and their audit.
	 *
	 * @param string $objectUuid The object.
	 * @param array<int, CaseItem> $rows Its rows.
	 *
	 * @return array<string, mixed> objectUuid, settings, items, audit.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-the-case-is-the-openregister-object
	 */
	public function planOf(string $objectUuid, array $rows): array {
		$ids = [];
		foreach ($rows as $row) {
			$ids[] = (int)$row->getId();
		}

		return [
			'objectUuid' => $objectUuid,
			'settings' => (new CasePlanTree(items: $rows))->settings(),
			'items' => array_map(static fn (CaseItem $row): array => $row->jsonSerialize(), $rows),
			'audit' => array_map(static fn (CaseItemAudit $entry): array => $entry->jsonSerialize(), $this->store->audits->findForItems(caseItemIds: $ids)),
		];
	}//end planOf()

	/**
	 * The plan's rows, only if the caller may read the anchoring object.
	 *
	 * @param string $objectUuid The object.
	 * @param string|null $uid The reading identity.
	 *
	 * @return array<int, CaseItem> The rows.
	 *
	 * @throws DoesNotExistException When there is no plan, or it is invisible (same answer, deliberately).
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-the-case-is-the-openregister-object
	 */
	public function visibleRows(string $objectUuid, string|null $uid): array {
		$rows = $this->store->items->findByObject(objectUuid: $objectUuid);
		if ($rows === []) {
			throw new DoesNotExistException(sprintf('Object %s has no case plan.', $objectUuid));
		}

		$first = $rows[0];
		$visible = $this->anchorAccess->authorization->isAdministrator(uid: $uid)
			|| ($uid !== null && $this->anchorAccess->anchor->mayRead(
				anchor: new CaseAnchor(objectUuid: $objectUuid, registerId: $first->getRegisterId(), schemaId: $first->getSchemaId())
			) === true);
		if ($visible === false) {
			throw new DoesNotExistException(sprintf('Object %s has no case plan.', $objectUuid));
		}

		return $rows;
	}//end visibleRows()

	/**
	 * The rows of a plan, which must exist.
	 *
	 * @param string $objectUuid The anchoring object.
	 * @param string $missing The message when it has none (`%s` is the object).
	 *
	 * @return array<int, CaseItem> The rows.
	 *
	 * @throws DoesNotExistException When the object has no plan.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-the-case-is-the-openregister-object
	 */
	public function rowsOf(string $objectUuid, string $missing = 'Object %s has no case plan.'): array {
		$rows = $this->store->items->findByObject(objectUuid: $objectUuid);
		if ($rows === []) {
			throw new DoesNotExistException(sprintf($missing, $objectUuid));
		}

		return $rows;
	}//end rowsOf()

	/**
	 * One page of items by type and state, with the total computed in the datastore.
	 *
	 * @param ListQuery $query The page, and the `type` and `state` filters (either null for any).
	 *
	 * @return array<string, mixed> results, total, limit, offset.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-state-is-stored-as-rows-never-as-an-encoded-blob
	 */
	public function stuckPage(ListQuery $query): array {
		$type = ($query->filters['type'] ?? null);
		$state = ($query->filters['state'] ?? null);
		$offset = (int)$query->offset;
		$rows = $this->store->items->findByTypeAndState(query: $query);

		return [
			'results' => array_map(static fn (CaseItem $row): array => $row->jsonSerialize(), $rows),
			'total' => $this->store->items->countByTypeAndState(type: $type, state: $state),
			'limit' => $query->limit,
			'offset' => $offset,
		];
	}//end stuckPage()
}//end class
