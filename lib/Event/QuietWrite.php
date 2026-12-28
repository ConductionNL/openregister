<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Event
 * @package  OCA\\OpenRegister\\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

/**
 * Lets an object event say that its write was quiet.
 *
 * A quiet write comes from a flow run that declared it suppresses events, such
 * as a resync or a backfill. The listeners that tell people or other systems
 * (notifications, activity, webhooks, object-triggered flows) skip a quiet
 * event; everything that keeps data right (audit trail, search index, caches)
 * still handles it.
 *
 * @spec openspec/changes/flow-runs-can-suppress-events/specs/flow-engine/spec.md#requirement-a-flow-run-can-declare-that-its-writes-suppress-events
 */
trait QuietWrite {
	/**
	 * Whether the write that raised this event was quiet.
	 *
	 * @var boolean
	 */
	private bool $quiet = false;

	/**
	 * The same event, saying that its write was quiet.
	 *
	 * @return static A copy of this event that says it is quiet.
	 *
	 * @spec openspec/changes/flow-runs-can-suppress-events/specs/flow-engine/spec.md#requirement-a-flow-run-can-declare-that-its-writes-suppress-events
	 */
	public function asQuiet(): static {
		$quiet        = clone $this;
		$quiet->quiet = true;

		return $quiet;
	}//end asQuiet()

	/**
	 * Whether the write that raised this event was quiet.
	 *
	 * @return bool True when listeners that tell people or other systems skip it.
	 *
	 * @spec openspec/changes/flow-runs-can-suppress-events/specs/flow-engine/spec.md#requirement-a-flow-run-can-declare-that-its-writes-suppress-events
	 */
	public function isQuiet(): bool {
		return $this->quiet;
	}//end isQuiet()
}//end trait
