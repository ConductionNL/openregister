<?php

/**
 * A written object and the lifecycle declaration its `firesAt` timers are reconciled against.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The object after a write, its schema's `x-openregister-lifecycle` block, its schema's properties and the clock.
 *
 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
 */
final class LifecycleScheduleWrite {

	/**
	 * Constructor.
	 *
	 * @param ObjectEntity         $object     The object after the write.
	 * @param array<string, mixed> $annotation The schema's `x-openregister-lifecycle` block.
	 * @param array<mixed, mixed>  $properties The schema's properties, for the date formats.
	 * @param DateTimeImmutable    $now        The clock.
	 */
	public function __construct(
		public readonly ObjectEntity $object,
		public readonly array $annotation,
		public readonly array $properties,
		public readonly DateTimeImmutable $now,
	) {
	}//end __construct()
}//end class
