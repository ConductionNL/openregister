<?php

/**
 * OpenRegister QuietEventTrait
 *
 * The quiet flag of an object event, read from the quiet-write scope when the event is made.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Event
 * @package  OCA\OpenRegister\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-runs-can-suppress-events/specs/object-events/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

use OCA\OpenRegister\Kernel\Contracts\Objects\QuietWrites;

/**
 * Stamps an event quiet when it is made inside the quiet-write scope.
 *
 * @spec openspec/changes/flow-runs-can-suppress-events/specs/object-events/spec.md
 */
trait QuietEventTrait {

	/**
	 * Whether the write behind this event was quiet.
	 *
	 * @var boolean
	 */
	private bool $quiet = false;

	/**
	 * Read the quiet-write scope; called from the event's constructor.
	 *
	 * @return void
	 */
	private function stampQuiet(): void {
		$this->quiet = (new QuietWrites())->active();
	}//end stampQuiet()

	/**
	 * Whether the write behind this event declared that it tells nobody.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/flow-runs-can-suppress-events/specs/object-events/spec.md
	 */
	public function isQuiet(): bool {
		return $this->quiet;
	}//end isQuiet()
}//end trait
