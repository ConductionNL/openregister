<?php

/**
 * Renders the notifications a flow sends its owner.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Notification
 * @package  OCA\OpenRegister\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notification;

use OCP\IL10N;
use OCP\Notification\IAction;
use OCP\Notification\INotification;

/**
 * Tells the owner of a flow that its schedule was switched off because no account can run it.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
class FlowSubjectRenderer extends SubjectRenderer {

	/**
	 * The subject FlowRunService sends when it disables a schedule nothing can attribute.
	 *
	 * @var string
	 */
	public const SUBJECT_SCHEDULE_DISABLED = 'flow_schedule_disabled';

	/**
	 * Render a flow notification.
	 *
	 * @param INotification $notification The notification to prepare
	 * @param IL10N         $l            The localization instance
	 *
	 * @return INotification|null The prepared notification, or null for another subject
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function render(INotification $notification, IL10N $l): ?INotification {
		if ($notification->getSubject() !== self::SUBJECT_SCHEDULE_DISABLED) {
			return null;
		}

		$this->withParsedTexts(notification: $notification, l: $l);
		$this->withAppIcon(notification: $notification);
		$this->withOpenFlowAction(notification: $notification, l: $l);

		return $notification;
	}//end render()

	/**
	 * Set the parsed subject and message: which flow's schedule was switched off, and why.
	 *
	 * The flow is named by its `flow` parameter, else by its `flowId`.
	 *
	 * @param INotification $notification The notification.
	 * @param IL10N         $l            The translator for the reader's language.
	 *
	 * @return void
	 */
	private function withParsedTexts(INotification $notification, IL10N $l): void {
		$parameters = $notification->getSubjectParameters();
		$flow = (string) ($parameters['flow'] ?? '');
		if ($flow === '') {
			$flow = (string) ($parameters['flowId'] ?? '');
		}

		$notification->setParsedSubject($l->t('The schedule of %s was switched off', [$flow]));
		$notification->setParsedMessage(
			$l->t(
				'The schedule of flow %1$s was switched off because its runs cannot be attributed to an account: %2$s',
				[$flow, (string) ($parameters['reason'] ?? '')]
			)
		);
	}//end withParsedTexts()

	/**
	 * Add an "Open flow" action linking to the flow, when the notification names its id.
	 *
	 * @param INotification $notification The notification.
	 * @param IL10N         $l            The translator for the reader's language.
	 *
	 * @return void
	 */
	private function withOpenFlowAction(INotification $notification, IL10N $l): void {
		$flowId = (string) ($notification->getSubjectParameters()['flowId'] ?? '');
		if ($flowId === '') {
			return;
		}

		$url = $this->urlGenerator->linkToRouteAbsolute(routeName: 'openregister.dashboard.page') . '#/flows/' . rawurlencode($flowId);
		$notification->addParsedAction(
			$this->primaryAction(notification: $notification, label: $l->t('Open flow'))->setLink(link: $url, requestType: IAction::TYPE_WEB)
		);
	}//end withOpenFlowAction()

}//end class
