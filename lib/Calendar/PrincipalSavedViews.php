<?php

/**
 * PrincipalSavedViews: the saved views a calendar principal owns, listed as that principal.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Calendar
 * @package  OCA\OpenRegister\Calendar
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Calendar;

use OCA\OpenRegister\Kernel\Contracts\NamedUserScopeInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\SavedViewsInterface;
use OCP\IUser;

/**
 * Lists a principal's saved views through the Search port, run as the principal through the
 * named-user scope (the object access path's runAs scope), so the views are the ones that user may see.
 *
 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
 */
class PrincipalSavedViews {

	/**
	 * Constructor.
	 *
	 * @param NamedUserScopeInterface $userScope Runs the listing as the principal.
	 * @param SavedViewsInterface     $views     The saved views, through the Search port.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
	 */
	public function __construct(
		private readonly NamedUserScopeInterface $userScope,
		private readonly SavedViewsInterface $views,
	) {
	}//end __construct()

	/**
	 * The views the principal owns, listed as the principal.
	 *
	 * @param IUser $user The principal.
	 *
	 * @return mixed What the Search port lists: an array of views.
	 *
	 * @throws \Throwable When the views cannot be listed.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
	 */
	public function ownedBy(IUser $user): mixed {
		return $this->userScope->run($user, fn () => $this->views->ownedBy(userId: $user->getUID()));
	}//end ownedBy()
}//end class
