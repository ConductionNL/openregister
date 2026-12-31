<?php

/**
 * AudienceContext: what a notification rule reads around the event.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCP\IConfig;
use OCP\IUserSession;

/**
 * The object's register, the recipient's stored language and the user who caused the event.
 *
 * Each is optional: without a register mapper the register's defaults are not read,
 * without a config the recipient's language is not looked up, and without a session
 * no `excludeActor` entry can name the actor.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final readonly class AudienceContext {
	/**
	 * Constructor.
	 *
	 * @param ?RegisterMapperInterface $registerMapper Resolves the object's register (default originApp, languages).
	 * @param ?IConfig                 $config         User config for the recipient's language.
	 * @param ?IUserSession            $userSession    The session of the user who caused the event, for `excludeActor` entries.
	 */
	public function __construct(
		public RegisterMapperInterface|null $registerMapper=null,
		public IConfig|null $config=null,
		public IUserSession|null $userSession=null,
	) {
	}//end __construct()
}//end class
