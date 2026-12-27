<?php

/**
 * OpenRegister AppHost: applies a published manifest's schedules as scheduled flows.
 *
 * Each schedule becomes or updates one flow, a schedule gone from the manifest
 * loses its flow, and a repeat apply writes nothing. It runs in the publisher's
 * session. Without a publisher who is a member of the application's organisation
 * nothing is written: a write with no session would count as code-initiated and
 * skip the delegation check.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\AppHost\Scheduling
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/apphost-scheduling/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Scheduling;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ScheduleManifestReaderInterface;
use OCA\OpenRegister\Service\Flow\FlowTenantMembershipInterface;
use Throwable;

/**
 * Brings one application's compiled flows in line with its production manifest.
 *
 * @spec openspec/specs/apphost-scheduling/spec.md
 */
class ScheduleFlowSync {
	/**
	 * Constructor.
	 *
	 * @param ScheduleFlowStore $store The compiled flows.
	 * @param FlowTenantMembershipInterface $membership Answers whether the publisher is in the organisation.
	 * @param ScheduleAuditTrail $audit Records identity changes.
	 * @param ScheduleRefusals $refusals Logs a refusal and keeps it for the response.
	 * @param ScheduleManifestReaderInterface $manifests Reads the manifest's schedules and their flow nodes.
	 */
	public function __construct(
		private readonly ScheduleFlowStore $store,
		private readonly FlowTenantMembershipInterface $membership,
		private readonly ScheduleAuditTrail $audit,
		private readonly ScheduleRefusals $refusals,
		private readonly ScheduleManifestReaderInterface $manifests,
	) {
	}//end __construct()

	/**
	 * Apply one published manifest.
	 *
	 * @param ScheduleRelease $release The publish.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-scheduling/spec.md
	 */
	public function apply(ScheduleRelease $release): void {
		if ($release->refusal !== null) {
			$this->refusals->refuse(release: $release, reason: $release->refusal);
			return;
		}

		$schedules = $this->schedulesOf(release: $release);
		if ($schedules !== [] && $this->mayPublish(release: $release) === false) {
			return;
		}

		$this->replaceFlows(release: $release, schedules: $schedules);
	}//end apply()

	/**
	 * Store a flow per schedule and remove the application's flows no schedule names any more.
	 *
	 * @param ScheduleRelease      $release   The publish.
	 * @param ScheduleDescriptor[] $schedules The manifest's valid schedules.
	 *
	 * @return void
	 */
	private function replaceFlows(ScheduleRelease $release, array $schedules): void {
		$stored = $this->store->ofApplication(application: $release->applicationUuid());
		foreach ($schedules as $schedule) {
			$this->applySchedule(compiled: $this->compile(schedule: $schedule, release: $release), stored: $stored);
			unset($stored[$release->flowUuid(scheduleId: $schedule->id)]);
		}

		foreach ($stored as $flow) {
			$this->store->remove(flow: $flow);
		}
	}//end replaceFlows()

	/**
	 * The manifest's valid schedules, logging the entries that are not.
	 *
	 * @param ScheduleRelease $release The publish.
	 *
	 * @return ScheduleDescriptor[] The schedules.
	 */
	private function schedulesOf(ScheduleRelease $release): array {
		$manifest = $this->manifests->read(applicationId: $release->slug(), manifest: $release->manifest);
		foreach ($manifest['diagnostics'] as $diagnostic) {
			$this->refusals->refuse(release: $release, reason: $diagnostic);
		}

		return $manifest['schedules'];
	}//end schedulesOf()

	/**
	 * Whether this publish may set a schedule's identity and tenant.
	 *
	 * @param ScheduleRelease $release The publish.
	 *
	 * @return bool False after logging why not.
	 */
	private function mayPublish(ScheduleRelease $release): bool {
		$reason = $this->publishRefusal(release: $release);
		if ($reason === null) {
			return true;
		}

		$this->refusals->refuse(release: $release, reason: $reason);
		return false;
	}//end mayPublish()

	/**
	 * Why this publish may not set a schedule's identity and tenant; null when it may.
	 *
	 * @param ScheduleRelease $release The publish.
	 *
	 * @return string|null
	 */
	private function publishRefusal(ScheduleRelease $release): ?string {
		$publisher    = $release->publisher;
		$organisation = $release->organisation();
		if ($publisher === null) {
			return 'Nobody signed in published it.';
		}

		if ($organisation === null) {
			return 'The application has no organisation.';
		}

		if ($this->membership->isMember(uid: $publisher, organisation: $organisation) === false) {
			return 'The publisher is not a member of its organisation.';
		}

		return null;
	}//end publishRefusal()

	/**
	 * The flow of a schedule, or null after logging why it may not run.
	 *
	 * @param ScheduleDescriptor $schedule The schedule.
	 * @param ScheduleRelease $release The publish.
	 *
	 * @return CompiledScheduleFlow|null The flow.
	 */
	private function compile(ScheduleDescriptor $schedule, ScheduleRelease $release): ?CompiledScheduleFlow {
		$cron = $schedule->cronExpression();
		if ($cron === null) {
			$this->refusals->refuse(release: $release, reason: 'Schedule "' . $schedule->id . '": no exact cron for its interval.');
			return null;
		}

		$node = $this->manifests->flowNode(schedule: $schedule);
		if ($node === null) {
			$this->refusals->refuse(release: $release, reason: 'Schedule "' . $schedule->id . '": action or argument not allowed.');
			return null;
		}

		return self::compiled(schedule: $schedule, release: $release, cron: $cron, node: $node);
	}//end compile()

	/**
	 * The compiled flow of a schedule that has a cron and an allowed node.
	 *
	 * @param ScheduleDescriptor   $schedule The schedule.
	 * @param ScheduleRelease      $release  The release it belongs to.
	 * @param string               $cron     The exact cron expression.
	 * @param array<string, mixed> $node     The flow node.
	 *
	 * @return CompiledScheduleFlow
	 */
	private static function compiled(ScheduleDescriptor $schedule, ScheduleRelease $release, string $cron, array $node): CompiledScheduleFlow {
		return new CompiledScheduleFlow(
			release: $release,
			scheduleId: $schedule->id,
			enabled: $schedule->enabled,
			cron: $cron,
			node: $node
		);
	}//end compiled()

	/**
	 * Create or update one schedule's flow, when it differs from what is stored.
	 *
	 * One schedule failing must not stop the others of the manifest.
	 *
	 * @param CompiledScheduleFlow|null $compiled The flow, or null when refused.
	 * @param array<string, Flow> $stored The application's stored flows.
	 *
	 * @return void
	 */
	private function applySchedule(CompiledScheduleFlow|null $compiled, array $stored): void {
		if ($compiled === null) {
			return;
		}

		$flow = ($stored[$compiled->uuid()] ?? null);
		if ($flow !== null && $compiled->matches(flow: $flow) === true) {
			return;
		}

		try {
			$this->recordIdentity(compiled: $compiled, previous: $flow?->scheduledRunAs());
			$this->store->write(compiled: $compiled, stored: $flow);
		} catch (Throwable $e) {
			$this->refusals->refuseFailure(release: $compiled->release, failure: $e);
		}
	}//end applySchedule()

	/**
	 * Audit a changed identity, before the write: no identity changes unaudited.
	 *
	 * @param CompiledScheduleFlow $compiled The flow.
	 * @param string|null $previous The stored identity.
	 *
	 * @return void
	 */
	private function recordIdentity(CompiledScheduleFlow $compiled, ?string $previous): void {
		if ($previous !== $compiled->release->publisher) {
			$this->audit->recordRunAs(compiled: $compiled, previous: $previous);
		}
	}//end recordIdentity()
}//end class
