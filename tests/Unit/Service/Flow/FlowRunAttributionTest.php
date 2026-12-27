<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service\Flow
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\Core\DelegationVerdictsInterface;
use OCA\OpenRegister\Service\Delegation\DelegationVerdicts;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Db\DelegationGrant;
use OCA\OpenRegister\Db\FlowStateMapper;
use OCA\OpenRegister\Service\Delegation\DelegationRefused;
use OCA\OpenRegister\Service\Delegation\DelegationService;
use OCA\OpenRegister\Service\Delegation\DelegationVerdict;
use OCA\OpenRegister\Service\Flow\FlowDefinitionBuilder;
use OCA\OpenRegister\Service\Flow\FlowRunStores;
use OCA\OpenRegister\Service\Flow\FlowRunWalkServices;
use OCA\OpenRegister\Service\Flow\FlowTriggerValidator;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Flow\FlowUnattributed;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Service\Flow\FlowRunQueueOptions;

/**
 * A queued run must name who it runs as and which tenant owns it.
 *
 * Every dispatch path lands in FlowRunService::queue(): manual, event trigger,
 * cron schedule, MCP, the workflow-engine operation and a sub-flow call. Only
 * the first has a session. Before this, the rest recorded `triggeredBy = null`
 * and `organisation = null`, which makes a run unattributable — and every node
 * that requires attribution then refuses (ObjectWriteNode answers "this flow
 * run has no owner"). It had been patched at four individual call sites; these
 * tests pin the behaviour at the one place they all pass through.
 */
class FlowRunAttributionTest extends TestCase {
	use PublishedVersionDouble;

	/**
	 * Build the service with a flow the mapper will return.
	 *
	 * @param Flow|null              $flow      The flow to resolve, or null to make the lookup fail.
	 * @param string|null            $activeOrg The organisation a session would resolve, if any.
	 * @param DelegationVerdict|null $verdict   The verdict the delegation service answers, or null
	 *                                          to leave the service unresolvable.
	 * @param string                 $account   The declared identity's account: enabled, gone or disabled.
	 *
	 * @return FlowRunService The service under test.
	 */
	private function service(?Flow $flow, ?string $activeOrg = null, ?DelegationVerdict $verdict = null, string $account = 'enabled'): FlowRunService {
		$runMapper = $this->createMock(FlowRunMapper::class);
		$runMapper->method('insert')->willReturnArgument(0);
		$runMapper->method('update')->willReturnArgument(0);

		$flowMapper = $this->createMock(FlowMapper::class);
		if ($flow === null) {
			$flowMapper->method('findByUuid')->willThrowException(new \RuntimeException('no such flow'));
		} else {
			$flowMapper->method('findByUuid')->willReturn($flow);
		}

		$delegation = null;
		if ($verdict !== null) {
			$delegation = $this->createMock(DelegationService::class);
			$delegation->method('verdictFor')->willReturn($verdict);
		}

		$versions = $this->publishedVersionMapper();
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($flowMapper, $activeOrg, $delegation, $versions, $account): object {
				if ($id === \OCA\OpenRegister\Db\FlowMapperInterface::class || $id === FlowMapper::class) {
					return $flowMapper;
				}

				// The schedule's declared identity is checked against the accounts.
				if ($id === IUserManager::class) {
					$user = null;
					if ($account !== 'gone') {
						$user = $this->createMock(IUser::class);
						$user->method('isEnabled')->willReturn($account === 'enabled');
					}

					$users = $this->createMock(IUserManager::class);
					$users->method('get')->willReturn($user);
					return $users;
				}

				// Version 1 is live. These fixtures are about ATTRIBUTION, so
				// they must reach the attribution code rather than stopping at
				// the unpublished-flow refusal that now precedes it.
				if ($id === \OCA\OpenRegister\Db\FlowVersionMapperInterface::class) {
					return $versions;
				}

				if ($id === DelegationVerdictsInterface::class && $delegation !== null) {
					return new DelegationVerdicts(delegation: $delegation);
				}

				// A session-less caller: OrganisationService is unavailable, so
				// activeOrganisation() yields null and the flow has to answer.
				if ($id === \OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface::class && $activeOrg !== null) {
					return new class($activeOrg) {
						public function __construct(private readonly string $uuid) {
						}

						public function getActiveOrganisation(): object {
							return new class($this->uuid) {
								public function __construct(private readonly string $uuid) {
								}

								public function getUuid(): string {
									return $this->uuid;
								}
							};
						}
					};
				}

				throw new \RuntimeException('not available: ' . $id);
			}
		);

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$registry = new FlowNodeRegistry($dispatcher, $this->createMock(LoggerInterface::class));
		$engine = new FlowEngine(new FlowDefinitionBuilder(), $this->createMock(LoggerInterface::class));

		return new FlowRunService(
			stores: new FlowRunStores(
				mapper: $runMapper,
				stateMapper: $this->createMock(FlowStateMapper::class)
			),
			walk: new FlowRunWalkServices(engine: $engine, registry: $registry),
			logger: $this->createMock(LoggerInterface::class),
			container: $container
		);
	}

	/**
	 * An owned flow with no dead ends.
	 *
	 * @param string|null $owner The flow's owner uid.
	 * @param string|null $org   The flow's organisation uuid.
	 *
	 * @return Flow The flow.
	 */
	private function ownedFlow(?string $owner, ?string $org): Flow {
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setOwner($owner);
		$flow->setOrganisation($org);
		// A single terminal node, so refuseDeadEnd() has nothing to refuse.
		$flow->setNodes([['id' => 'stop', 'type' => 'end']]);
		$flow->setEdges([]);

		return $flow;
	}

	/**
	 * A scheduled run with no declared identity is REFUSED, not borrowed.
	 *
	 * This is the behaviour ADR-099 changes, and the reason is not stylistic:
	 * `flow.owner` answers "who may edit this definition", and reading it as an
	 * acting identity turns authoring a flow into open-ended consent to
	 * unattended execution as the author, under whatever triggers anyone later
	 * adds. Nothing records that consent, so it is not assumed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegated-identity/spec.md
	 */
	public function testASessionlessRunWithNoDeclaredIdentityIsRefused(): void {
		$this->expectException(FlowUnattributed::class);

		$this->service($this->ownedFlow('alice', 'org-a'))
			->queueRun(flowId: 'flow-1', options: new FlowRunQueueOptions(trigger: 'schedule'));
	}

	/**
	 * A scheduled run acts as the identity its trigger node declares.
	 *
	 * The trigger is where a run begins, and a flow may carry several — so the
	 * identity belongs to the entry point, not to the document.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function testAScheduledRunActsAsItsTriggersDeclaredIdentity(): void {
		$flow = $this->ownedFlow('alice', 'org-a');
		$flow->setNodes([
			['id' => 'start', 'type' => 'openregister.trigger-schedule', 'config' => ['runAs' => 'carol']],
			['id' => 'stop', 'type' => 'end'],
		]);

		$run = $this->service($flow)->queueRun(flowId: 'flow-1', options: new FlowRunQueueOptions(trigger: 'schedule'));

		$this->assertSame('carol', $run->getRunAs(), 'the trigger names the acting identity');
		$this->assertNotSame('alice', $run->getRunAs(), "the flow's owner must not answer");
		$this->assertSame('org-a', $run->getOrganisation(), 'tenancy still falls back to the flow');
	}

	/**
	 * A schedule whose declared identity is no longer an account is refused and disabled.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md#scenario-a-schedule-whose-identity-has-gone-is-disabled-and-surfaced
	 */
	public function testAScheduleWhoseIdentityHasGoneIsRefusedAndDisabled(): void {
		$this->assertScheduleStopped(account: 'gone', reason: 'is no longer a user account');
	}

	/**
	 * A schedule whose declared identity is a disabled account is refused and disabled.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md#scenario-a-schedule-whose-identity-has-gone-is-disabled-and-surfaced
	 */
	public function testAScheduleWhoseIdentityIsDisabledIsRefusedAndDisabled(): void {
		$this->assertScheduleStopped(account: 'disabled', reason: 'is a disabled account');
	}

	/**
	 * Queue a schedule run as carol, whose account is in the given state, and assert it stopped.
	 *
	 * @param string $account The account state: gone or disabled.
	 * @param string $reason  What the refusal must say.
	 *
	 * @return void
	 */
	private function assertScheduleStopped(string $account, string $reason): void {
		$flow = $this->ownedFlow('alice', 'org-a');
		$flow->setEnabled(true);
		$flow->setNodes([
			['id' => 'start', 'type' => 'openregister.trigger-schedule', 'config' => ['runAs' => 'carol']],
			['id' => 'stop', 'type' => 'end'],
		]);

		try {
			$this->service($flow, null, null, $account)
				->queueRun(flowId: 'flow-1', options: new FlowRunQueueOptions(trigger: 'schedule'));
			$this->fail('a schedule whose identity is ' . $account . ' must not queue a run');
		} catch (FlowUnattributed $e) {
			$this->assertStringContainsString('"carol" (runAs) ' . $reason, $e->getMessage());
		}

		$this->assertFalse((bool)$flow->getEnabled(), 'the schedule is disabled');
		$this->assertSame(Flow::STATUS_ERROR, $flow->getStatus(), 'the flow is surfaced as in error');
		$this->assertStringContainsString('"carol" (runAs) ' . $reason, (string)$flow->getStatusMessage());
	}

	/**
	 * A calendar-fired run acts as the calendar trigger's own runAs, not the
	 * schedule trigger's, when the flow carries both.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/specs/flow-engine/spec.md#requirement-a-calendar-trigger-starts-a-flow-at-a-date-held-on-a-record
	 */
	public function testACalendarRunActsAsTheCalendarTriggersIdentity(): void {
		$flow = $this->ownedFlow('alice', 'org-a');
		$flow->setNodes([
			['id' => 'nightly', 'type' => 'openregister.trigger-schedule', 'config' => ['runAs' => 'carol']],
			['id' => 'reminder', 'type' => 'openregister.trigger-calendar', 'config' => ['runAs' => 'dave']],
			['id' => 'stop', 'type' => 'end'],
		]);

		$run = $this->service($flow)->queueRun(flowId: 'flow-1', options: new FlowRunQueueOptions(trigger: 'calendar'));

		$this->assertSame('dave', $run->getRunAs());
	}

	/**
	 * A webhook-fired run acts as the webhook trigger's runAs.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/specs/flow-engine/spec.md#requirement-an-incoming-webhook-trigger-starts-a-flow-from-a-signed-call-by-another-system
	 */
	public function testAWebhookRunActsAsTheWebhookTriggersIdentity(): void {
		$flow = $this->ownedFlow('alice', 'org-a');
		$flow->setNodes([
			['id' => 'hook', 'type' => 'openregister.trigger-webhook', 'config' => ['runAs' => 'betalingen']],
			['id' => 'stop', 'type' => 'end'],
		]);

		$run = $this->service($flow)->queueRun(flowId: 'flow-1', options: new FlowRunQueueOptions(trigger: 'webhook'));

		$this->assertSame('betalingen', $run->getRunAs());
	}

	/**
	 * A run a case plan queues without a caller (a system or cascade realisation) goes through the real queue
	 * path and acts as the identity the flow's schedule trigger declares; the flow's owner still does not answer.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-in-process-callers-act-as-a-named-app
	 */
	public function testACaseRunWithoutACallerActsAsTheFlowsDeclaredIdentity(): void {
		$flow = $this->ownedFlow('alice', 'org-a');
		$flow->setNodes([
			['id' => 'start', 'type' => 'openregister.trigger-schedule', 'config' => ['runAs' => 'carol']],
			['id' => 'stop', 'type' => 'end'],
		]);

		$run = $this->service($flow)->queueRun(flowId: 'flow-1', options: new FlowRunQueueOptions(trigger: 'case', user: null));

		$this->assertSame('carol', $run->getRunAs());
	}

	/**
	 * A case flow without a schedule trigger declares its identity on its manual trigger node (#4691).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-in-process-callers-act-as-a-named-app
	 */
	public function testACaseRunActsAsTheManualTriggersDeclaredIdentity(): void {
		$flow = $this->ownedFlow('alice', 'org-a');
		$flow->setNodes([
			['id' => 'start', 'type' => 'openregister.trigger-manual', 'config' => ['runAs' => 'dossierbeheer']],
			['id' => 'stop', 'type' => 'end'],
		]);

		$run = $this->service($flow)->queueRun(flowId: 'flow-1', options: new FlowRunQueueOptions(trigger: 'case', user: null));

		$this->assertSame('dossierbeheer', $run->getRunAs());
	}

	/**
	 * A schedule trigger's identity still answers a case run first, whatever order the nodes are in.
	 *
	 * @return void
	 */
	public function testAScheduleTriggersIdentityWinsOverTheManualOneForACaseRun(): void {
		$flow = $this->ownedFlow('alice', 'org-a');
		$flow->setNodes([
			['id' => 'manual', 'type' => 'openregister.trigger-manual', 'config' => ['runAs' => 'dossierbeheer']],
			['id' => 'cron', 'type' => 'openregister.trigger-schedule', 'config' => ['runAs' => 'carol']],
			['id' => 'stop', 'type' => 'end'],
		]);

		$run = $this->service($flow)->queueRun(flowId: 'flow-1', options: new FlowRunQueueOptions(trigger: 'case', user: null));

		$this->assertSame('carol', $run->getRunAs());
	}

	/**
	 * A manual node's identity answers only a case run: a scheduled run without a schedule identity is still refused.
	 *
	 * @return void
	 */
	public function testAManualTriggersIdentityDoesNotAnswerAScheduledRun(): void {
		$flow = $this->ownedFlow('alice', 'org-a');
		$flow->setNodes([
			['id' => 'start', 'type' => 'openregister.trigger-manual', 'config' => ['runAs' => 'dossierbeheer']],
			['id' => 'stop', 'type' => 'end'],
		]);

		$this->expectException(FlowUnattributed::class);
		$this->service($flow)->queueRun(flowId: 'flow-1', options: new FlowRunQueueOptions(trigger: 'schedule', user: null));
	}

	/**
	 * A case run for a flow that declares no identity is refused as unattributed, never run as the owner.
	 *
	 * @return void
	 */
	public function testACaseRunWithoutACallerOrADeclaredIdentityIsRefused(): void {
		$this->expectException(FlowUnattributed::class);

		$this->service($this->ownedFlow('alice', 'org-a'))->queueRun(flowId: 'flow-1', options: new FlowRunQueueOptions(trigger: 'case', user: null));
	}

	/**
	 * A trigger node still mid-cutover declares nothing, so the run is refused.
	 *
	 * Measured on the dev instance: all three flows carrying a schedule trigger
	 * store `config: []` and keep their cron in the legacy column. Such a node
	 * names nobody, and an empty config must not read as "no restriction".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function testAnEmptyTriggerConfigDeclaresNothing(): void {
		$flow = $this->ownedFlow('alice', 'org-a');
		$flow->setNodes([
			['id' => 'start', 'type' => 'openregister.trigger-schedule', 'config' => []],
			['id' => 'stop', 'type' => 'end'],
		]);

		$this->expectException(FlowUnattributed::class);

		$this->service($flow)->queueRun(flowId: 'flow-1', options: new FlowRunQueueOptions(trigger: 'schedule'));
	}

	/**
	 * The caller wins over anything the document declares.
	 *
	 * A manual run is the acting user's act; blaming the flow's author for
	 * somebody else's click would be a worse answer than none.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md#scenario-a-manual-run-acts-as-the-caller-not-the-flows-author
	 */
	public function testAnActingUserOutranksTheDocument(): void {
		$run = $this->service($this->ownedFlow('alice', 'org-a'), 'org-b')
			->queueRun(flowId: 'flow-1', options: new FlowRunQueueOptions(trigger: 'manual', user: 'bob'));

		$this->assertSame('bob', $run->getTriggeredBy());
		$this->assertSame('bob', $run->getRunAs());
		$this->assertSame('org-b', $run->getOrganisation());
	}

	/**
	 * A flow owned by A, run manually by B, runs as B and never as A.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md#scenario-a-manual-run-acts-as-the-caller-not-the-flows-author
	 */
	public function testAManualRunByAnotherUserIsNeverTheOwnersRun(): void {
		$run = $this->service($this->ownedFlow('alice', 'org-a'))
			->queueRun(flowId: 'flow-1', options: new FlowRunQueueOptions(trigger: 'manual', user: 'bob'));

		$this->assertSame('bob', $run->getRunAs());
		$this->assertNotSame('alice', $run->getRunAs(), "the flow's author must not answer for a click by someone else");
	}

	/**
	 * Every dispatch path that can be queued here records a non-empty runAs and triggeredBy.
	 *
	 * @param string      $trigger  The dispatch path.
	 * @param string|null $user     The caller, if the path has one.
	 * @param string|null $declared The runAs the trigger node declares, if any.
	 * @param string      $nodeType The first node's type.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md#scenario-a-run-records-both-values
	 */
	#[DataProvider('dispatchPaths')]
	public function testARunRecordsBothValuesOnEveryDispatchPath(string $trigger, ?string $user, ?string $declared, string $nodeType): void {
		$flow = $this->ownedFlow('alice', 'org-a');
		$flow->setNodes([
			['id' => 'start', 'type' => $nodeType, 'config' => ($declared === null) ? [] : ['runAs' => $declared]],
			['id' => 'stop', 'type' => 'end'],
		]);

		$run = $this->service($flow)->queueRun(flowId: 'flow-1', options: new FlowRunQueueOptions(trigger: $trigger, user: $user));

		$this->assertNotNull($run->getRunAs(), "a $trigger run must carry a runAs");
		$this->assertNotSame('', $run->getRunAs());
		$this->assertNotNull($run->getTriggeredBy(), "a $trigger run must carry a triggeredBy");
		$this->assertNotSame('', $run->getTriggeredBy());
	}

	/**
	 * The dispatch paths a run is queued from.
	 *
	 * @return array<string, array{string, string|null, string|null, string}>
	 */
	public static function dispatchPaths(): array {
		return [
			'manual'   => ['manual', 'bob', null, 'openregister.trigger-manual'],
			'event'    => ['event', 'dave', null, 'openregister.trigger-event'],
			'schedule' => ['schedule', null, 'carol', 'openregister.trigger-schedule'],
		];
	}

	/**
	 * A caller with no organisation still gets the tenant from the flow.
	 *
	 * Identity and tenancy resolve independently, and this is the mixed case
	 * that proves it: the caller answers for identity while the flow answers
	 * for tenancy, in one resolution.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function testTheTenantComesFromTheFlowWhenTheSessionHasNone(): void {
		$run = $this->service($this->ownedFlow('alice', 'org-a'))
			->queueRun(flowId: 'flow-1', options: new FlowRunQueueOptions(trigger: 'manual', user: 'bob'));

		$this->assertSame('bob', $run->getTriggeredBy());
		$this->assertSame('org-a', $run->getOrganisation());
	}

	/**
	 * An empty string is not an identity.
	 *
	 * A blank `runAs` must refuse exactly as a missing one does. Storing `''`
	 * would make the field look answered while naming nobody, which is harder to
	 * spot than a null and fails later, further from the cause.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegated-identity/spec.md
	 */
	public function testABlankDeclaredIdentityIsNotAnIdentity(): void {
		$flow = $this->ownedFlow('alice', 'org-a');
		$flow->setNodes([
			['id' => 'start', 'type' => 'openregister.trigger-schedule', 'config' => ['runAs' => '   ']],
			['id' => 'stop', 'type' => 'end'],
		]);

		$this->expectException(FlowUnattributed::class);

		$this->service($flow)->queueRun(flowId: 'flow-1', options: new FlowRunQueueOptions(trigger: 'schedule'));
	}

	/**
	 * A flow that cannot be loaded is refused, not silently attributed.
	 *
	 * `resolve()` still must not throw on a lookup failure — the downstream
	 * not-found handling is what should speak — but the resulting run has no
	 * identity, so the queue refuses it rather than writing an unattributed row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegated-identity/spec.md
	 */
	public function testAnUnloadableFlowIsRefusedRatherThanUnattributed(): void {
		$this->expectException(FlowUnattributed::class);

		$this->service(null)->queueRun(flowId: 'ghost', options: new FlowRunQueueOptions(trigger: 'schedule'));
	}

	/**
	 * A flow whose schedule trigger asserts a delegation.
	 *
	 * @return Flow The flow.
	 */
	private function delegatingFlow(): Flow {
		$flow = $this->ownedFlow('alice', 'org-a');
		$flow->setNodes([
			[
				'id' => 'start',
				'type' => 'openregister.trigger-schedule',
				'config' => [
					'runAs' => 'carol',
					FlowTriggerValidator::CONFIG_DECLARED_BY => 'alice',
				],
			],
			['id' => 'stop', 'type' => 'end'],
		]);

		return $flow;
	}

	/**
	 * POSITIVE CONTROL: a still-live delegation fires.
	 *
	 * Without this, the revocation test below is satisfied by a fire path that
	 * refuses every delegating schedule — which stops the wrong runs and would
	 * present as "cron broke".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function testALiveDelegationStillFires(): void {
		$grant = new DelegationGrant();
		$grant->setPrincipal('alice');
		$grant->setActingAs('carol');

		$run = $this->service($this->delegatingFlow(), null, DelegationVerdict::granted($grant))
			->queueRun(flowId: 'flow-1', options: new FlowRunQueueOptions(trigger: 'schedule'));

		$this->assertSame('carol', $run->getRunAs());
	}

	/**
	 * 🔴 A REVOKED delegation stops the next firing.
	 *
	 * The save-time check answered against the grants that existed then. If the
	 * stored trigger were treated as standing authorization, revoking a grant
	 * would be cosmetic for exactly the runs nobody is watching — the unattended
	 * ones — which is the opposite of what revoking is for.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function testARevokedDelegationStopsTheNextFiring(): void {
		$refused = DelegationVerdict::refused(
			DelegationVerdict::REASON_REVOKED,
			'carol withdrew the grant.'
		);

		try {
			$this->service($this->delegatingFlow(), null, $refused)
				->queueRun(flowId: 'flow-1', options: new FlowRunQueueOptions(trigger: 'schedule'));
			$this->fail('a revoked delegation must stop the run');
		} catch (DelegationRefused $e) {
			// The REASON, not just the refusal. "Revoked" and "no permission"
			// send an operator to different places, and reporting a revocation
			// as a permission error against the acted-as user sends them to the
			// RBAC configuration of somebody who did nothing wrong.
			$this->assertSame(DelegationVerdict::REASON_REVOKED, $e->getVerdict()->reason);
			$this->assertSame('alice', $e->getPrincipal());
			$this->assertSame('carol', $e->getActingAs());
		}
	}

	/**
	 * A trigger naming its own asserter is not re-checked as a delegation.
	 *
	 * Belt and braces against a stamp that agrees with `runAs`: there is no
	 * delegation to resolve, so the delegation service is never asked — which
	 * this proves by leaving it unresolvable and expecting the run to succeed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function testASelfNamedStampIsNotTreatedAsADelegation(): void {
		$flow = $this->ownedFlow('alice', 'org-a');
		$flow->setNodes([
			[
				'id' => 'start',
				'type' => 'openregister.trigger-schedule',
				'config' => [
					'runAs' => 'carol',
					FlowTriggerValidator::CONFIG_DECLARED_BY => 'carol',
				],
			],
			['id' => 'stop', 'type' => 'end'],
		]);

		$run = $this->service($flow)->queueRun(flowId: 'flow-1', options: new FlowRunQueueOptions(trigger: 'schedule'));

		$this->assertSame('carol', $run->getRunAs());
	}

	/**
	 * An unreachable delegation store stops a DELEGATING run, and only that.
	 *
	 * Fail-closed where it counts and nowhere else: the two tests above prove a
	 * non-delegating schedule still fires with the very same unresolvable
	 * container, so this refusal is bounded to the runs whose authorization
	 * genuinely cannot be established.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function testAnUnreachableDelegationStoreStopsADelegatingRun(): void {
		try {
			$this->service($this->delegatingFlow())->queueRun(flowId: 'flow-1', options: new FlowRunQueueOptions(trigger: 'schedule'));
			$this->fail('an unverifiable delegation must not run');
		} catch (DelegationRefused $e) {
			$this->assertSame(DelegationVerdict::REASON_UNREADABLE, $e->getVerdict()->reason);
		}
	}
}
