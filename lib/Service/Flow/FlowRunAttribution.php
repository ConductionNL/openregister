<?php

/**
 * Who a flow run executes as, and which tenant owns it.
 *
 * Split out of {@see FlowRunService} because it is a self-contained question
 * with its own precedence rule, and because folding it in pushed that class
 * past the complexity ceiling — the same reason the other Flow* collaborators
 * in this directory exist.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCP\IUser;
use OCP\IUserManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resolves the identity a queued run executes as, and the tenant that owns it.
 *
 * A run is only runnable if it names WHOSE RIGHTS it uses, and only listable if
 * it names WHICH tenant it belongs to. Only the manual path has a session; a
 * scheduled, event-fired, MCP, workflow-engine or sub-flow dispatch does not.
 *
 * Every one of those except a SCHEDULE is still handed its identity by its
 * caller — an object event carries the user whose action raised it, a sub-flow
 * carries its parent run's. A schedule has nobody by construction, which is why
 * it is the one entry point that must name a user on the trigger node itself.
 *
 * 🔴 The flow's own `owner` is NOT a fallback, and this class used to treat it
 * as one. ADR-099 removed that: `flow.owner` says who may EDIT the definition,
 * and reading it as an acting identity silently converts authorship into
 * standing consent to unattended execution as the author. An unresolvable
 * identity now returns null, and `FlowRunService::queue()` refuses.
 *
 * This is the general form of a defect the codebase had patched five times one
 * call site at a time (or#2158). FlowScheduleService::fire() spells out the
 * consequence of the OTHER failure mode — no identity at all: an ownerless run
 * makes every attribution-requiring node refuse, with ObjectWriteNode answering
 * "this flow run has no owner", so a natively scheduled flow was silently
 * incapable of writing anything. Refusing at the queue replaces both.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/delegated-identity/spec.md
 */
class FlowRunAttribution {

	/**
	 * The trigger kind that has no caller and must therefore declare an identity.
	 *
	 * @var string
	 */
	private const TRIGGER_SCHEDULE = 'schedule';

	/**
	 * The trigger kind of a run a case plan queues for a stage or process task.
	 *
	 * Queued without a caller whenever the plan was realised by a system or cascade actor, so it answers from
	 * the identity its trigger node declares: a schedule node's `runAs`, else a manual node's (#4691).
	 *
	 * @var string
	 */
	private const TRIGGER_CASE = 'case';

	/**
	 * The node type a schedule trigger uses.
	 *
	 * @var string
	 */
	private const NODE_TRIGGER_SCHEDULE = 'openregister.trigger-schedule';

	/**
	 * The node type a manual trigger uses; a case flow without a schedule declares its identity here.
	 *
	 * @var string
	 */
	private const NODE_TRIGGER_MANUAL = 'openregister.trigger-manual';

	/**
	 * The trigger nodes whose `runAs` a run of each unattended trigger acts as, in order.
	 * A calendar or webhook run reads its own node (flow-calendar-and-webhook-triggers); a case
	 * run reads the schedule node first, as before, then the manual node (#4691).
	 *
	 * @var array<string, array<int, string>>
	 */
	private const DECLARING_NODE = [
		self::TRIGGER_SCHEDULE => [self::NODE_TRIGGER_SCHEDULE],
		self::TRIGGER_CASE => [self::NODE_TRIGGER_SCHEDULE, self::NODE_TRIGGER_MANUAL],
		'calendar' => ['openregister.trigger-calendar'],
		'webhook' => ['openregister.trigger-webhook'],
	];

	/**
	 * The node-config key naming the identity a scheduled run executes as.
	 *
	 * @var string
	 */
	private const CONFIG_RUN_AS = 'runAs';

	/**
	 * Why a compiled schedule whose identity left its tenant is stopped.
	 *
	 * @var string
	 */
	private const OUTSIDE_TENANT = 'Its acting identity "%s" is not a member of the flow\'s organisation. '
		. 'Publishing the application again sets a new one.';

	/**
	 * Why a schedule whose declared identity is no user account is stopped.
	 *
	 * @var string
	 */
	private const IDENTITY_GONE = 'Its acting identity "%s" (runAs) is no longer a user account, so the schedule '
		. 'is disabled. Name another identity on the schedule trigger and enable the flow again.';

	/**
	 * Why a schedule whose declared identity is a disabled account is stopped.
	 *
	 * @var string
	 */
	private const IDENTITY_DISABLED = 'Its acting identity "%s" (runAs) is a disabled account, so the schedule '
		. 'is disabled. Name another identity on the schedule trigger and enable the flow again.';

	/**
	 * Why a schedule is stopped when its declared identity cannot be checked at all.
	 *
	 * @var string
	 */
	private const IDENTITY_UNVERIFIABLE = 'Its acting identity "%s" (runAs) could not be checked against the '
		. 'user accounts, so the schedule is disabled rather than fired unchecked.';

	/**
	 * Constructor.
	 *
	 * Both collaborators are resolved lazily through the container, matching
	 * FlowRunService: this runs on paths that need neither, and several tests
	 * build the surrounding service by hand.
	 *
	 * @param ContainerInterface $container The app container.
	 * @param LoggerInterface    $logger    The logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Resolve the run's acting identity and organisation.
	 *
	 * IDENTITY and TENANCY resolve independently, and by different rules. The
	 * mixed case is real — a signed-in caller whose organisation does not
	 * resolve still yields a run that must be scoped to the flow's tenant rather
	 * than to none — so they are not collapsed into one precedence chain.
	 *
	 * **Identity: caller, then the trigger. Never the flow.**
	 *
	 * The caller wins when there is one: a manual run is the acting user's act,
	 * and blaming the flow's author for somebody else's click would be a worse
	 * answer than none. Absent a caller, the TRIGGER answers — because a trigger
	 * is where a run begins, and a flow may carry several, each an independent
	 * entry point with its own identity.
	 *
	 * 🔴 The flow's `owner` is deliberately NOT a fallback here, and removing it
	 * is the point of ADR-099. `flow.owner` says who may EDIT this definition and
	 * which tenant it belongs to. Reading it as an acting identity turns "this
	 * person wrote a flow" into "this person consented to unattended execution as
	 * themselves, forever, under whatever triggers anyone later adds" — which
	 * they did not. An unresolvable identity therefore returns null and the
	 * caller refuses, rather than quietly borrowing the author's rights.
	 *
	 * **Tenancy: active organisation, then the flow.** Unchanged, and the flow
	 * IS the right fallback here: an organisation is a property of the definition
	 * in a way an acting identity is not.
	 *
	 * **`declaredBy`: who ASSERTED a delegation, when one was asserted.**
	 *
	 * Only ever non-null when the identity came from a schedule trigger that
	 * names someone other than the person who saved it. It is the principal whose
	 * grant the fire path must re-resolve, and it exists because a schedule fires
	 * unattended: at 03:00 there is nobody present to check a grant against, so
	 * without this the only candidate left would be `flow.owner` — the fallback
	 * this class exists to remove.
	 *
	 * @param string      $flowId  The flow being queued.
	 * @param string|null $user    The caller's uid, when there is a session.
	 * @param string      $trigger What started the run — `manual`, `schedule`, an
	 *                             event id, `sub-flow`, `nc-flow`.
	 *
	 * @return array{user: string|null, organisation: string|null, declaredBy: string|null, refusal?: string}
	 *         The attribution. A null `user` means REFUSE; `refusal` says why when
	 *         someone was named.
	 *
	 * @spec openspec/specs/delegated-identity/spec.md
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function resolve(string $flowId, ?string $user, string $trigger = 'manual'): array {
		return $this->attribute(query: new RunAttributionQuery(flowId: $flowId, user: $user, trigger: $trigger));
	}//end resolve()

	/**
	 * Resolve the run's acting identity and organisation, as {@see resolve()} documents.
	 *
	 * @param RunAttributionQuery $query The flow, the caller's uid and what started the run.
	 *
	 * @return array{user: string|null, organisation: string|null, declaredBy: string|null, refusal?: string}
	 *         The attribution. A null `user` means REFUSE.
	 *
	 * @spec openspec/specs/delegated-identity/spec.md
	 */
	private function attribute(RunAttributionQuery $query): array {
		$caller = $this->orNull(value: $query->user);
		$organisation = $this->activeOrganisation();

		if ($caller !== null && $organisation !== null) {
			// A caller acts as themselves, so nothing was delegated and there is
			// no grant to re-check.
			return ['user' => $caller, 'organisation' => $organisation, 'declaredBy' => null];
		}

		return $this->fromFlow(query: $query, organisation: $organisation);
	}//end attribute()

	/**
	 * Fill what the caller and the active organisation left open from the flow and its trigger.
	 *
	 * @param RunAttributionQuery $query        The flow, the caller's uid and what started the run.
	 * @param string|null         $organisation The active organisation, when one resolved.
	 *
	 * @return array{user: string|null, organisation: string|null, declaredBy: string|null, refusal?: string}
	 *         The attribution. A null `user` means REFUSE; `refusal` says why when
	 *         someone was named.
	 *
	 * @spec openspec/specs/delegated-identity/spec.md
	 */
	private function fromFlow(RunAttributionQuery $query, ?string $organisation): array {
		$caller = $this->orNull(value: $query->user);
		$flow = $this->loadFlow(flowId: $query->flowId);
		$organisation = ($organisation ?? $this->flowOrganisation(flow: $flow));

		if ($caller !== null) {
			// A caller acts as themselves: the trigger's declaration is not asked.
			return ['user' => $caller, 'organisation' => $organisation, 'declaredBy' => null];
		}

		$declared = $this->declaredByTrigger(flow: $flow, trigger: $query->trigger);
		$attribution = [
			'user' => $declared['user'],
			'organisation' => $organisation,
			'declaredBy' => $declared['declaredBy'],
		];

		if ($this->leftItsTenant(flow: $flow, runAs: $declared['user']) === true) {
			return ['user' => null, 'refusal' => sprintf(self::OUTSIDE_TENANT, (string)$declared['user'])] + $attribution;
		}

		$gone = $this->scheduleIdentityGone(query: $query, runAs: $declared['user']);
		if ($gone !== null) {
			return ['user' => null, 'refusal' => $gone] + $attribution;
		}

		return $attribution;
	}//end fromFlow()

	/**
	 * The organisation the flow itself belongs to.
	 *
	 * @param object|null $flow The flow entity, or null when unreadable.
	 *
	 * @return string|null The organisation uuid, or null when the flow names none.
	 */
	private function flowOrganisation(?object $flow): ?string {
		return $this->orNull(value: $flow?->getOrganisation());
	}//end flowOrganisation()

	/**
	 * Why a SCHEDULE run may not fire as its declared identity; other triggers are not checked here.
	 *
	 * @param RunAttributionQuery $query The flow, the caller's uid and what started the run.
	 * @param string|null         $runAs The declared identity, null when none was declared.
	 *
	 * @return string|null The refusal, or null when the run may act as that identity.
	 */
	private function scheduleIdentityGone(RunAttributionQuery $query, ?string $runAs): ?string {
		if ($query->trigger !== self::TRIGGER_SCHEDULE) {
			return null;
		}

		return $this->identityGone(runAs: $runAs);
	}//end scheduleIdentityGone()

	/**
	 * Why a schedule may not fire as its declared identity, or null when that identity is a live account.
	 *
	 * A schedule fires with nobody present, so a `runAs` whose account was removed or disabled
	 * after the schedule was saved would otherwise keep firing runs that every step refuses.
	 * Refusing here lets the queue disable the schedule and record why on the flow. Fails
	 * closed: an identity that cannot be checked is not fired as.
	 *
	 * @param string|null $runAs The declared identity, null when none was declared.
	 *
	 * @return string|null The refusal, or null when the run may act as that identity.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function identityGone(?string $runAs): ?string {
		if ($runAs === null) {
			return null;
		}

		try {
			$user = $this->container->get(IUserManager::class)->get($runAs);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[FlowRunAttribution] Could not check a schedule\'s acting identity: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'runAs' => $runAs]
			);
			return sprintf(self::IDENTITY_UNVERIFIABLE, $runAs);
		}

		return $this->accountRefusal(user: $user, runAs: $runAs);
	}//end identityGone()

	/**
	 * Why an account may not be acted as: it no longer exists, or it is disabled.
	 *
	 * @param IUser|null $user  The account, or null when the user manager knows none.
	 * @param string     $runAs The declared identity.
	 *
	 * @return string|null The refusal, or null when the account is live.
	 */
	private function accountRefusal(?IUser $user, string $runAs): ?string {
		if ($user === null) {
			return sprintf(self::IDENTITY_GONE, $runAs);
		}

		if ($user->isEnabled() === false) {
			return sprintf(self::IDENTITY_DISABLED, $runAs);
		}

		return null;
	}//end accountRefusal()

	/**
	 * Whether a flow compiled from a manifest declares an identity outside its tenant.
	 *
	 * A flow an author drew is not asked: this rule is the compiled flow's.
	 *
	 * @param object|null $flow  The flow entity, or null when unreadable.
	 * @param string|null $runAs The declared identity.
	 *
	 * @return boolean True when the run may not act as that identity.
	 *
	 * @spec openspec/specs/apphost-scheduling/spec.md
	 */
	private function leftItsTenant(?object $flow, ?string $runAs): bool {
		if ($runAs === null || $this->isManifestSchedule(flow: $flow) === false) {
			return false;
		}

		return $this->container->get(FlowTenantMembership::class)->isMember(
			uid: $runAs,
			organisation: (string)$flow->getOrganisation()
		) === false;
	}//end leftItsTenant()

	/**
	 * Whether the flow was compiled from an application manifest's schedule.
	 *
	 * @param object|null $flow The flow entity, or null when unreadable.
	 *
	 * @return boolean True for a manifest-compiled schedule flow.
	 */
	private function isManifestSchedule(?object $flow): bool {
		return $flow instanceof Flow && $flow->getApp() === Flow::APP_MANIFEST_SCHEDULE;
	}//end isManifestSchedule()

	/**
	 * The identity declared by the trigger that started this run.
	 *
	 * Only a SCHEDULE trigger node declares one, for a schedule run and for a `case` run (a plan item realised
	 * by a system actor, which has no caller either). Every other entry point already
	 * carries its identity in the caller argument: a manual run has the session
	 * user, an object event has the user whose action raised it, and a sub-flow
	 * is dispatched with its parent run's acting identity. A schedule has no
	 * caller by construction — nobody is there — which is exactly why it is the
	 * one trigger that must name a user on the node itself.
	 *
	 * Returns null when the flow cannot be read, when it carries no trigger node
	 * of a declaring type, or when none of them declares an identity. Every one of those is
	 * a refusal at the caller, not a reason to substitute someone.
	 *
	 * @param object|null $flow    The flow entity, or null when unreadable.
	 * @param string      $trigger What started the run.
	 *
	 * @return array{user: string|null, declaredBy: string|null} The declared
	 *         identity and, when the declaration was a delegation, who asserted it.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function declaredByTrigger(?object $flow, string $trigger): array {
		$nodes = $this->nodesDeclaringFor(flow: $flow, trigger: $trigger);
		foreach ((self::DECLARING_NODE[$trigger] ?? []) as $type) {
			foreach ($nodes as $node) {
				$declared = $this->declaredByNode(node: $node, type: $type);
				if ($declared !== null) {
					return $declared;
				}
			}
		}

		return ['user' => null, 'declaredBy' => null];
	}//end declaredByTrigger()

	/**
	 * The flow's nodes when this trigger is one that declares its identity on a node, else none.
	 *
	 * @param object|null $flow    The flow entity, or null when unreadable.
	 * @param string      $trigger What started the run.
	 *
	 * @return array<array-key, array> The nodes to look for a declaration in.
	 */
	private function nodesDeclaringFor(?object $flow, string $trigger): array {
		if ($flow === null || array_key_exists($trigger, self::DECLARING_NODE) === false) {
			return [];
		}

		$nodes = $flow->getNodes();
		if (is_array($nodes) === false) {
			return [];
		}

		// A node that is not an array declares nothing.
		return array_filter($nodes, 'is_array');
	}//end nodesDeclaringFor()

	/**
	 * The identity one flow node declares, or null when it is no schedule trigger or declares none.
	 *
	 * @param array  $node One entry of the flow's nodes.
	 * @param string $type The trigger node type that declares the identity for this run's trigger.
	 *
	 * @return array{user: string, declaredBy: string|null}|null The declaration, or null.
	 */
	private function declaredByNode(array $node, string $type): ?array {
		if (($node['type'] ?? null) !== $type) {
			return null;
		}

		// `config` is `[]` on a flow still mid-cutover from the trigger
		// COLUMNS to trigger NODES — measured on 3 of this instance's flows,
		// all of which keep their cron in the legacy column. Such a node
		// declares no identity, so it yields null and the run is refused
		// rather than fired ownerless.
		$config = ($node['config'] ?? []);
		if (is_array($config) === false) {
			return null;
		}

		return $this->declaredByConfig(config: $config);
	}//end declaredByNode()

	/**
	 * The identity a schedule trigger's config declares, and who asserted it.
	 *
	 * @param array $config The schedule trigger node's config.
	 *
	 * @return array{user: string, declaredBy: string|null}|null The declaration, or null when it names nobody.
	 */
	private function declaredByConfig(array $config): ?array {
		$declared = $this->orNull(value: ($config[self::CONFIG_RUN_AS] ?? null));
		if ($declared === null) {
			return null;
		}

		return [
			'user' => $declared,
			// Server-written at save time by FlowTriggerValidator, and
			// absent whenever the trigger names its own saver. Its
			// presence is what tells the fire path there is a grant to
			// re-resolve; its absence means the identity was nobody's to
			// delegate.
			'declaredBy' => $this->orNull(
				value: ($config[FlowTriggerValidator::CONFIG_DECLARED_BY] ?? null)
			),
		];
	}//end declaredByConfig()

	/**
	 * Load the flow, or null when it cannot be read.
	 *
	 * A lookup failure must not be reported as an attribution failure — the
	 * same rule FlowRunService::refuseDeadEnd() follows, so the downstream
	 * not-found handling is what speaks.
	 *
	 * @param string $flowId The flow uuid.
	 *
	 * @return object|null The flow entity, or null.
	 */
	private function loadFlow(string $flowId): ?object {
		try {
			return $this->container->get(FlowMapperInterface::class)->findByUuid($flowId);
		} catch (Throwable $e) {
			$this->logger->debug(
				message: '[FlowRunAttribution] Could not load the flow to attribute its run: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'flow' => $flowId]
			);

			return null;
		}
	}//end loadFlow()

	/**
	 * The caller's active organisation uuid, or null when none resolves.
	 *
	 * @return string|null The organisation uuid.
	 */
	private function activeOrganisation(): ?string {
		try {
			$tenancy = $this->container->get(TenancyInterface::class);
			$uuid = $tenancy->getActiveOrganisation()?->getUuid();
		} catch (Throwable $e) {
			$this->logger->debug(
				message: '[FlowRunAttribution] Could not resolve the active organisation: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);

			return null;
		}

		return $this->orNull(value: $uuid);
	}//end activeOrganisation()

	/**
	 * Normalise a blank value to null.
	 *
	 * Both ownership columns are nullable strings, and an empty string is not an
	 * identity — storing one would make `triggeredBy` look answered while
	 * naming nobody, which is harder to notice than a null.
	 *
	 * @param string|null $value The stored value.
	 *
	 * @return string|null The value, or null when it is blank.
	 */
	private function orNull(?string $value): ?string {
		if ($value === null || trim($value) === '') {
			return null;
		}

		return $value;
	}//end orNull()
}//end class
