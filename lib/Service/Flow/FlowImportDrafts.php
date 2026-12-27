<?php

/**
 * FlowImportDrafts: the version reads an import needs, and its draft-then-save write.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/flow-import-hygiene/specs/flow-import-hygiene/spec.md#requirement-a-failed-flow-in-an-import-leaves-nothing-behind
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use Closure;
use OCA\OpenRegister\Db\Flow;
use OCP\IDBConnection;
use Throwable;

/**
 * Opens a new draft on a published flow and saves the imported graph onto it, all or nothing.
 *
 * @spec openspec/changes/flow-import-hygiene/specs/flow-import-hygiene/spec.md#requirement-a-failed-flow-in-an-import-leaves-nothing-behind
 */
class FlowImportDrafts {

	/**
	 * Constructor.
	 *
	 * @param FlowVersionServiceInterface $versions Opens the draft and lists a flow's versions.
	 * @param IDBConnection               $db       Holds the draft and the save in one transaction.
	 */
	public function __construct(
		public readonly FlowVersionServiceInterface $versions,
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * Open a new draft of the flow, then save onto it; a refused save rolls the draft back.
	 *
	 * @param Flow    $flow The published flow.
	 * @param Closure $save The save of the imported graph, returning the stored flow.
	 *
	 * @return Flow The stored flow.
	 *
	 * @throws Throwable When the draft or the save fails; nothing is left written.
	 *
	 * @spec openspec/changes/flow-import-hygiene/specs/flow-import-hygiene/spec.md#requirement-a-failed-flow-in-an-import-leaves-nothing-behind
	 */
	public function draftThenSave(Flow $flow, Closure $save): Flow {
		$this->db->beginTransaction();
		try {
			$this->versions->createDraft(flow: $flow);
			$stored = $save();
			$this->db->commit();
		} catch (Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}

		return $stored;
	}//end draftThenSave()
}//end class
