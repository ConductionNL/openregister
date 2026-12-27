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

		$this->parse(notification: $notification, l: $l);
		$this->withAppIcon(notification: $notification);
		$this->addOpenFlowAction(notification: $notification, l: $l);

		return $notification;
	}//end render()

	/**
	 * Set the parsed subject and message: which flow's schedule was switched off, and why.
	 *
	 * @param INotification $notification The notification.
	 * @param IL10N         $l            The translator.
	 *
	 * @return void
	 */
	private function parse(INotification $notification, IL10N $l): void {
		$parameters = $notification->getSubjectParameters();
		$flow       = self::flowName(parameters: $parameters);

		$notification->setParsedSubject($l->t('The schedule of %s was switched off', [$flow]));
		$notification->setParsedMessage(
			$l->t(
				'The schedule of flow %1$s was switched off because its runs cannot be attributed to an account: %2$s',
				[$flow, (string) ($parameters['reason'] ?? '')]
			)
		);
	}//end parse()

	/**
	 * The flow's name, or its id when it has none.
	 *
	 * @param array<array-key, mixed> $parameters The subject parameters.
	 *
	 * @return string
	 */
	private static function flowName(array $parameters): string {
		$flow = (string) ($parameters['flow'] ?? '');
		if ($flow === '') {
			return (string) ($parameters['flowId'] ?? '');
		}

		return $flow;
	}//end flowName()

	/**
	 * Link the notification to the flow's page, when it names the flow's id.
	 *
	 * @param INotification $notification The notification.
	 * @param IL10N         $l            The translator.
	 *
	 * @return void
	 */
	private function addOpenFlowAction(INotification $notification, IL10N $l): void {
		$flowId = (string) ($notification->getSubjectParameters()['flowId'] ?? '');
		if ($flowId === '') {
			return;
		}

		$url = $this->urlGenerator->linkToRouteAbsolute(routeName: 'openregister.dashboard.page') . '#/flows/' . rawurlencode($flowId);
		$notification->addParsedAction(
			$this->primaryAction(notification: $notification, label: $l->t('Open flow'))->setLink(link: $url, requestType: IAction::TYPE_WEB)
		);
	}//end addOpenFlowAction()
}//end class
