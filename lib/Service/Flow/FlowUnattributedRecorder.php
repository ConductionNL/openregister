<?php

/**
 * Records an unattributed flow-run refusal on its flow, and switches a dead schedule off.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/delegated-identity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\Flow;
use OCP\Notification\IManager as INotificationManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The flow-side record of a run refused for having no identity to act as.
 *
 * Split from {@see FlowRunService}, which refuses the run and then hands the
 * refusal here: putting the flow in error, switching a schedule off and telling
 * its owner is one job with its own collaborators (the flow mapper and the
 * notification manager), none of which the run itself needs.
 *
 * @spec openspec/specs/delegated-identity/spec.md
 * @spec openspec/specs/flow-engine/spec.md
 */
final class FlowUnattributedRecorder {

	/**
	 * The notification a flow's owner gets when its schedule is switched off;
	 * equal to FlowSubjectRenderer::SUBJECT_SCHEDULE_DISABLED (pinned by a test).
	 *
	 * @var string
	 */
	public const SUBJECT_SCHEDULE_DISABLED = 'flow_schedule_disabled';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Lazily resolves the flow mapper and the notification manager.
	 * @param LoggerInterface    $logger    The logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Make an unattributed refusal visible on the flow, and stop a dead schedule.
	 *
	 * A logged warning is not a control surface. `FlowDeadEnd` already learned
	 * this: it writes status and status_message onto the flow so the author sees
	 * why without reading logs, and this follows the same path for the same
	 * reason.
	 *
	 * 🔴 A SCHEDULE is additionally DISABLED, and that asymmetry is deliberate.
	 * Every other trigger is driven by something that will notice — a person
	 * clicking, an event with a caller, a parent run that gets an exception. A
	 * schedule retries every tick forever with nobody watching, so leaving it
	 * enabled means it stays "on" in the UI while firing nothing, indefinitely.
	 * A schedule that quietly stops working is an instrument that lies; one that
	 * is switched off with a reason attached is a fault someone can act on.
	 *
	 * Best-effort by construction. A failure to record the refusal must not
	 * replace it — the caller still gets `FlowUnattributed`, which is the part
	 * that actually prevents the run.
	 *
	 * @param FlowUnattributed $refusal The refusal: the flow that could not be attributed, what started
	 *                                  the run, and the message that is stored.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegated-identity/spec.md
	 */
	public function record(FlowUnattributed $refusal): void {
		$flowId = $refusal->getFlowId();
		try {
			$this->markFlowUnattributed(refusal: $refusal);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[FlowUnattributedRecorder] Could not record the unattributed refusal on the flow: ' . $e->getMessage(),
				context: [
					'file' => __FILE__,
					'line' => __LINE__,
					'flow' => $flowId,
				]
			);
		}//end try

	}//end record()

	/**
	 * Put the flow in error with the refusal's message, switch off its schedule when a
	 * schedule started the run, and tell the owner when that switched a live schedule off.
	 *
	 * @param FlowUnattributed $refusal The refusal.
	 *
	 * @return void
	 *
	 * @throws Throwable When the flow cannot be read or written.
	 */
	private function markFlowUnattributed(FlowUnattributed $refusal): void {
		$mapper = $this->container->get('OCA\OpenRegister\Db\FlowMapper');
		$flow = $mapper->findByUuid($refusal->getFlowId());

		$flow->setStatus(Flow::STATUS_ERROR);
		$flow->setStatusMessage($refusal->getMessage());

		$switchedOff = ($refusal->getTrigger() === 'schedule' && (bool) $flow->getEnabled() === true);
		if ($refusal->getTrigger() === 'schedule') {
			$flow->setEnabled(false);
		}

		$mapper->update($flow);

		if ($switchedOff === true) {
			$this->notifyScheduleSwitchedOff(flow: $flow, refusal: $refusal);
		}
	}//end markFlowUnattributed()

	/**
	 * Tell the flow's owner that its schedule was switched off, and why.
	 *
	 * Only on the tick that switches it off: the flow is disabled from then on,
	 * so this is sent once, not on every tick. A flow without an owner has
	 * nobody to tell; its status message is the record.
	 *
	 * Best-effort, like the recording it follows: a notification that cannot be
	 * sent must not undo the disable.
	 *
	 * @param Flow             $flow    The flow whose schedule was switched off.
	 * @param FlowUnattributed $refusal The refusal, carrying the reason.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function notifyScheduleSwitchedOff(Flow $flow, FlowUnattributed $refusal): void {
		if ((string) $flow->getOwner() === '') {
			return;
		}

		try {
			$this->sendScheduleSwitchedOff(flow: $flow, refusal: $refusal);
		} catch (Throwable $e) {
			$this->warnScheduleNoticeFailed(refusal: $refusal, error: $e);
		}//end try
	}//end notifyScheduleSwitchedOff()

	/**
	 * Log that the owner could not be told its schedule was switched off; the switch-off stands.
	 *
	 * @param FlowUnattributed $refusal The refusal that switched the schedule off.
	 * @param Throwable        $error   Why the notification failed.
	 *
	 * @return void
	 */
	private function warnScheduleNoticeFailed(FlowUnattributed $refusal, Throwable $error): void {
		$this->logger->warning(
			message: '[FlowUnattributedRecorder] Could not tell the flow owner its schedule was switched off: ' . $error->getMessage(),
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'flow' => $refusal->getFlowId(),
			]
		);
	}//end warnScheduleNoticeFailed()

	/**
	 * Send the flow's owner the notification that its schedule was switched off.
	 *
	 * @param Flow             $flow    The flow whose schedule was switched off; it has an owner.
	 * @param FlowUnattributed $refusal The refusal, carrying the reason.
	 *
	 * @return void
	 */
	private function sendScheduleSwitchedOff(Flow $flow, FlowUnattributed $refusal): void {
		$manager = $this->container->get(INotificationManager::class);
		$notification = $manager->createNotification();
		$notification->setApp('openregister')
			->setUser((string) $flow->getOwner())
			->setDateTime(new DateTime())
			->setObject(type: 'flow', id: $refusal->getFlowId())
			->setSubject(
				subject: self::SUBJECT_SCHEDULE_DISABLED,
				parameters: $this->scheduleSwitchedOffParameters(flow: $flow, refusal: $refusal)
			);
		$manager->notify($notification);
	}//end sendScheduleSwitchedOff()

	/**
	 * The subject parameters of the schedule-switched-off notification.
	 *
	 * @param Flow             $flow    The flow whose schedule was switched off.
	 * @param FlowUnattributed $refusal The refusal, carrying the reason.
	 *
	 * @return array{flowId: mixed, flow: string, reason: string}
	 */
	private function scheduleSwitchedOffParameters(Flow $flow, FlowUnattributed $refusal): array {
		return [
			'flowId' => $refusal->getFlowId(),
			'flow' => $this->flowLabel(flow: $flow, refusal: $refusal),
			'reason' => $refusal->getMessage(),
		];
	}//end scheduleSwitchedOffParameters()

	/**
	 * The name a flow is called by in a notice: its own name, else its id.
	 *
	 * @param Flow             $flow    The flow.
	 * @param FlowUnattributed $refusal The refusal, carrying the flow's id.
	 *
	 * @return string The label.
	 */
	private function flowLabel(Flow $flow, FlowUnattributed $refusal): string {
		$name = (string) $flow->getName();
		if ($name === '') {
			return $refusal->getFlowId();
		}

		return $name;
	}//end flowLabel()
}//end class
