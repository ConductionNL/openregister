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
	 * @param IL10N $l The localization instance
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

		$parameters = $notification->getSubjectParameters();
		$flow = self::flowName(parameters: $parameters);

		$notification->setParsedSubject($l->t('The schedule of %s was switched off', [$flow]));
		$notification->setParsedMessage($l->t(
			'The schedule of flow %1$s was switched off because its runs cannot be attributed to an account: %2$s',
			[$flow, (string)($parameters['reason'] ?? '')]
		));
		$this->withAppIcon(notification: $notification);

		$this->addOpenFlowAction(notification: $notification, l: $l, flowId: (string)($parameters['flowId'] ?? ''));

		return $notification;
	}//end render()

	/**
	 * The flow's name, or its id when the notification carries no name.
	 *
	 * @param array<array-key, mixed> $parameters The subject parameters.
	 *
	 * @return string The name to show.
	 */
	private static function flowName(array $parameters): string {
		$flow = (string)($parameters['flow'] ?? '');
		if ($flow === '') {
			$flow = (string)($parameters['flowId'] ?? '');
		}

		return $flow;
	}//end flowName()

	/**
	 * Add the action that opens the flow, when the notification names one.
	 *
	 * @param INotification $notification The notification being rendered.
	 * @param IL10N $l The language of the recipient.
	 * @param string $flowId The flow id, '' when none.
	 *
	 * @return void
	 */
	private function addOpenFlowAction(INotification $notification, IL10N $l, string $flowId): void {
		if ($flowId === '') {
			return;
		}

		$url = $this->urlGenerator->linkToRouteAbsolute(routeName: 'openregister.dashboard.page') . '#/flows/' . rawurlencode($flowId);
		$notification->addParsedAction(
			$this->primaryAction(notification: $notification, label: $l->t('Open flow'))->setLink(link: $url, requestType: IAction::TYPE_WEB)
		);
	}//end addOpenFlowAction()
}//end class
