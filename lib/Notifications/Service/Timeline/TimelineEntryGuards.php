<?php

/**
 * TimelineEntryGuards: who may read an entry, and whether its object takes one.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Timeline
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Timeline;

use OCA\OpenRegister\Kernel\Contracts\EntryClosureCheckInterface;

/**
 * The audience and the closure check of an entry.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final readonly class TimelineEntryGuards {
	/**
	 * Bundle the guards.
	 *
	 * @param TimelineAudience                $audience The caller, the groups an entry is for and the reader's.
	 * @param EntryClosureCheckInterface|null $closures Refuses an entry on an object closed to new entries;
	 *                                                  none is refused without it.
	 */
	public function __construct(
		public TimelineAudience $audience,
		public ?EntryClosureCheckInterface $closures=null,
	) {
	}//end __construct()
}//end class
