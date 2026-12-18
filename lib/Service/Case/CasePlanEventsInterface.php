<?php

/**
 * CasePlanEventsInterface: what the case listeners feed into case plans.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Case
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Case;

/**
 * The events the case listeners hand to the plans: timers, object events, finished realisations.
 */
interface CasePlanEventsInterface {

	/**
	 * Terminate an item whose timer fired.
	 *
	 * @param string $itemUuid  The item.
	 * @param string $timerUuid The timer that fired.
	 *
	 * @return boolean True when the item was terminated.
	 */
	public function onTimerExpired(string $itemUuid, string $timerUuid): bool;

	/**
	 * Feed an object event to the plans that listen for it.
	 *
	 * @param CasePlanTrigger $trigger The object, the catalog event id and the object's data after the change.
	 *
	 * @return void
	 */
	public function onObjectEvent(CasePlanTrigger $trigger): void;

	/**
	 * Advance the item a finished task or run realised.
	 *
	 * @param string $taskUuid The task.
	 *
	 * @return void
	 */
	public function onRealisationTerminal(string $taskUuid): void;
}//end interface
