<?php

/**
 * OpenRegister annotation dispatch work
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob\Support;

use OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationRulesInterface;

/**
 * What the annotation notification dispatch works with: the deferred entries with their objects, and the notification dispatcher.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class AnnotationDispatchWork {
	/**
	 * Bundle the services.
	 *
	 * @param DeferredEntryObjects       $entries    Runs the entries as the actor captured with them, each with its current object.
	 * @param NotificationRulesInterface $dispatcher Notification dispatcher doing the real work.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		public readonly DeferredEntryObjects $entries,
		public readonly NotificationRulesInterface $dispatcher,
	) {
	}//end __construct()
}//end class
