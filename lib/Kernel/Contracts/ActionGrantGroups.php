<?php

/**
 * ActionGrantGroups: the special group names the action-authorization matrix knows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * The group value that grants an action to every signed-in user, for code that reads a
 * matrix entry without depending on the action-authorization service itself.
 *
 * GenericActionAuthService::EVERYONE refers to this constant, so both names give the same value.
 *
 * @spec openspec/specs/apphost-store-plane/spec.md#requirement-only-a-user-the-apps-named-groups-admit-may-publish
 */
final class ActionGrantGroups {

	/**
	 * Every signed-in user: an explicit, revocable grant, not a default.
	 *
	 * @var string
	 */
	public const EVERYONE = '@authenticated';
}//end class
