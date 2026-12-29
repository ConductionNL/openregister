<?php

/**
 * FlowRunWindow: the organisation and creation window a flow progress read counts over.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\FlowRun
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\FlowRun;

use DateTime;

/**
 * One organisation's runs, steps and tasks between two moments, both inclusive.
 *
 * The run, step and task mappers' progress reads take it instead of the
 * organisation and both moments as separate parameters.
 *
 * @spec openspec/changes/archive/2026-12-05-tasks-progress-report/specs/flow-progress-report/spec.md#requirement-a-flow-reports-its-progress-per-step
 */
final class FlowRunWindow {

	/**
	 * The window's first moment.
	 *
	 * @var DateTime
	 */
	public readonly DateTime $from;

	/**
	 * The window's last moment.
	 *
	 * @var DateTime
	 */
	public readonly DateTime $to;

	/**
	 * Constructor.
	 *
	 * @param string                      $organisation Count only this organisation's rows.
	 * @param array{0: DateTime, 1: DateTime} $span         The window's first and last moment.
	 */
	public function __construct(
		public readonly string $organisation,
		array $span,
	) {
		[$this->from, $this->to] = $span;
	}//end __construct()
}//end class
