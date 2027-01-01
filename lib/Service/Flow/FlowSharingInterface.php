<?php

/**
 * FlowSharingInterface: one role of FlowServiceInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Flow;

/**
 * Who a flow is shared with and pinned for: update its shares and its pins.
 *
 * A role of {@see \OCA\OpenRegister\Service\Flow\FlowServiceInterface}, which extends it.
 */
interface FlowSharingInterface {

	/**
	 * Replace who a flow is shared with. Owner or administrator only.
	 *
	 * @param string $uuid    The flow uuid.
	 * @param mixed  $entries The new share list.
	 *
	 * @return Flow The stored flow.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
	 */
	public function updateShares(string $uuid, mixed $entries): Flow;

	/**
	 * Replace the author's pinned step output on the flow's draft.
	 *
	 * @param string $uuid The flow uuid.
	 * @param mixed  $pins The new pin map, step id to item list; empty clears.
	 *
	 * @return Flow The stored flow.
	 *
	 * @spec openspec/specs/flow-pins/spec.md#requirement-an-author-keeps-pinned-step-output-on-the-draft-req-pin-003
	 */
	public function updatePins(string $uuid, mixed $pins): Flow;
}//end interface
