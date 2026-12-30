<?php

/**
 * What a task carried over from elsewhere keeps of its history.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use DateTime;

/**
 * The moment a carried-over task was created and the fields its completion is
 * in, each when known, as {@see TaskImport} takes them.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-one-lifecycle-with-every-legacy-value-mapped-onto-it
 */
final class TaskCarryOver {

	/**
	 * Constructor.
	 *
	 * @param DateTime|null             $createdAt  The moment the task was created elsewhere; null stamps the task
	 *                                              and its audit entry with now.
	 * @param array<string, mixed>|null $completion The fields a closed task carries its completion in
	 *                                              (`completedAt`, `completedBy`), so a migrated task keeps its
	 *                                              completion date.
	 */
	public function __construct(
		public readonly ?DateTime $createdAt = null,
		public readonly ?array $completion = null,
	) {
	}//end __construct()
}//end class
