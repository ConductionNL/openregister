<?php

/**
 * OpenRegister Flow Messaging Platform
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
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

namespace OCA\OpenRegister\Service\Flow;

use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * What a flow send reports with: the app config, the logger and the event dispatcher.
 *
 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
 */
final readonly class FlowMessagingPlatform {

	/**
	 * Bundle the collaborators.
	 *
	 * @param IAppConfig $appConfig App config for the recipient bound.
	 * @param LoggerInterface $logger Logger for send diagnostics.
	 * @param IEventDispatcher $eventDispatcher Announces each sent email (FlowEmailSentEvent).
	 */
	public function __construct(
		public IAppConfig $appConfig,
		public LoggerInterface $logger,
		public IEventDispatcher $eventDispatcher,
	) {
	}//end __construct()
}//end class
