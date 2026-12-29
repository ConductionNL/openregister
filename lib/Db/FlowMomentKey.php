<?php

/**
 * FlowMomentKey: the flow and the calendar trigger node a moment belongs to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

/**
 * One calendar trigger of one flow; with a record it names exactly one moment.
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#1-calendar-trigger
 */
final class FlowMomentKey {

	/**
	 * Constructor.
	 *
	 * @param string $flowUuid The flow.
	 * @param string $nodeId   The calendar trigger node.
	 */
	public function __construct(
		public readonly string $flowUuid,
		public readonly string $nodeId,
	) {
	}//end __construct()
}//end class
