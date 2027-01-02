<?php

/**
 * What a notification action's deeplink is built from.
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

use OCA\OpenRegister\Kernel\Contracts\Core\AppDeepLinksInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IURLGenerator;

/**
 * What a notification action's deeplink is built from. Each source is optional;
 * a missing one leaves the links it would build out.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final readonly class ActionLinkSources {
	/**
	 * Constructor.
	 *
	 * @param ?IURLGenerator             $urlGenerator     URL generator for action-target deeplinks.
	 * @param ?ObjectOperationsInterface $objectService    Object resolver for relation-target deeplinks (RBAC).
	 * @param ?AppDeepLinksInterface     $deepLinkRegistry Canonical per-app deeplink resolver.
	 */
	public function __construct(
		public ?IURLGenerator $urlGenerator = null,
		public ?ObjectOperationsInterface $objectService = null,
		public ?AppDeepLinksInterface $deepLinkRegistry = null,
	) {
	}//end __construct()
}//end class
