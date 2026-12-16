<?php

/**
 * Core port: pruning the derived state-history projection with the audit trail.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use DateTimeInterface;

/**
 * What the log clean-up (Compliance) asks of Core's state-history projection.
 *
 * Bound to StateHistoryMapper in Core's DbRegistrar.
 *
 * @spec openspec/changes/search-over-history-and-an-administered-dictionary/specs/zoeken-filteren/spec.md
 */
interface StateHistoryPruningInterface {

	/**
	 * Drop the closed intervals of one object that ended at or before a moment.
	 *
	 * 🔴 ONLY CLOSED INTERVALS. The open one describes the state the object is
	 * in now, which the object itself still asserts; it is not derived from the
	 * purged payload and removing it would make a case sitting in bezwaar for
	 * ten years invisible to "was ever in bezwaar" the day its oldest audit row
	 * expired.
	 *
	 * @param string            $objectUuid The object.
	 * @param DateTimeInterface $horizon    The newest purged moment.
	 *
	 * @return int Rows removed.
	 */
	public function pruneClosedIntervalsBefore(string $objectUuid, DateTimeInterface $horizon): int;
}//end interface
