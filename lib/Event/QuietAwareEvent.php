<?php

/**
 * OpenRegister QuietAwareEvent
 *
 * An object event that knows whether its write was quiet.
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

/**
 * Implemented by the object events a quiet write can produce.
 *
 * A listener that notifies people, delivers a webhook or starts a flow returns
 * early when `isQuiet()` is true. A listener that keeps data right ignores it.
 *
 * @spec openspec/changes/flow-runs-can-suppress-events/specs/object-events/spec.md
 */
interface QuietAwareEvent {

	/**
	 * Whether the write behind this event declared that it tells nobody.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/flow-runs-can-suppress-events/specs/object-events/spec.md
	 */
	public function isQuiet(): bool;
}//end interface
