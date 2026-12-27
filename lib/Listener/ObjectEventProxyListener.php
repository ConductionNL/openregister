<?php

/**
 * Shared proxy for filtered object-event subscriptions.
 *
 * One instance of this listener stands in for every subscription declared via
 * {@see \OCA\OpenRegister\Event\ObjectEventSubscription::subscribe()}. On
 * dispatch it resolves the written object's register and schema once and then
 * invokes only the subscriptions that declared an interest in them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Event\ObjectEventSubscription;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Invokes only the subscriptions that declared an interest in the written
 * object's register and schema.
 *
 * Dispatcher-compatibility notes, because a proxy that quietly changes
 * dispatch semantics is worse than the cost it saves:
 *
 * - **Resolution.** Listeners are resolved from the server container, which is
 *   byte-for-byte what Nextcloud already does: every listener registered via
 *   `IRegistrationContext` ends up in `ServiceEventListener` holding the
 *   dispatcher's own container, never the registering app's.
 * - **Caching.** A resolved listener is memoised for the process, matching
 *   `ServiceEventListener::__invoke()`, so construction happens once.
 * - **Unresolvable listener.** Logged and skipped, matching
 *   `ServiceEventListener`'s `QueryException` branch.
 * - **Thrown handler.** Propagates. Symfony's dispatcher does not catch
 *   listener exceptions either, so a throwing listener already aborted the
 *   remaining ones; routing through the proxy does not change that.
 * - **Order.** Subscriptions run in declaration order among themselves, but as
 *   a group they occupy the proxy's slot in the dispatcher rather than their
 *   original ones. This is a real, deliberate change. It is safe for the `*ed`
 *   post-events this mechanism targets, which expose neither mutation nor a
 *   veto, so nothing downstream can observe the reordering.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class ObjectEventProxyListener implements IEventListener {

	/**
	 * App config key for the runtime kill switch.
	 *
	 * @var string
	 */
	private const KILL_SWITCH = 'objectEventFilter';

	/**
	 * Memoised listener instances, keyed by class name.
	 *
	 * Deliberately an INSTANCE property, not a static. Nextcloud builds a fresh
	 * `ServiceEventListener` — and therefore a fresh proxy — for every request,
	 * but a `static` survives the whole php-fpm worker. Caching a resolved
	 * service statically would hand request N+1 a listener wired to request N's
	 * container. Everything memoised here is per-request for that reason.
	 *
	 * @var array<string, IEventListener|null>
	 */
	private array $resolved = [];

	/**
	 * Whether the filter is on; null until read once per request.
	 *
	 * @var boolean|null
	 */
	private ?bool $filterOn = null;

	/**
	 * The overhead trace of this request.
	 *
	 * @var ObjectEventTrace
	 */
	private readonly ObjectEventTrace $tracer;

	/**
	 * Declared slugs resolved to ids.
	 *
	 * @var ObjectEventSlugMaps
	 */
	private readonly ObjectEventSlugMaps $maps;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The server container.
	 * @param IAppConfig $appConfig App config, for the kill switch.
	 * @param ICacheFactory $cacheFactory Cache factory for the slug map.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppConfig $appConfig,
		ICacheFactory $cacheFactory,
		private readonly LoggerInterface $logger,
	) {
		$this->tracer = new ObjectEventTrace();
		$this->maps   = new ObjectEventSlugMaps(container: $container, cacheFactory: $cacheFactory);
	}//end __construct()

	/**
	 * Route one dispatched event to the subscriptions that want it.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ObjectEventSubscription is the request-wide subscription table every listener shares by design.
	 */
	#[\Override]
	public function handle(Event $event): void {
		$this->route(event: $event, subscriptions: ObjectEventSubscription::subscriptionsFor($event::class));

	}//end handle()

	/**
	 * Route one dispatched event to the subscriptions of one priority slot.
	 *
	 * Called by the slot listener ObjectEventSubscription::subscribe() registers
	 * for a subscription declared with a priority; the default slot is handle().
	 *
	 * @param Event $event    The dispatched event.
	 * @param int   $priority The slot's dispatcher priority.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ObjectEventSubscription is the request-wide subscription table every listener shares by design.
	 */
	public function handleAt(Event $event, int $priority): void {
		$this->route(event: $event, subscriptions: ObjectEventSubscription::subscriptionsFor($event::class, $priority));

	}//end handleAt()

	/**
	 * Invoke the subscriptions of one slot that want the written object.
	 *
	 * Stops at the first listener that stops the event's propagation, the way
	 * the dispatcher itself does between listeners.
	 *
	 * @param Event $event The dispatched event.
	 * @param array<int, array{listener: string, registers: array<int,string>|null, schemas: array<int,string>|null}> $subscriptions Slot's.
	 *
	 * @return void
	 */
	private function route(Event $event, array $subscriptions): void {
		if ($subscriptions === []) {
			return;
		}

		$start      = $this->tracer->dispatch();
		$listenerNs = $this->invokeWanted(event: $event, subscriptions: $subscriptions);
		$this->tracer->totals(start: $start, listenerNs: $listenerNs);
	}//end route()

	/**
	 * Invoke each subscription that wants the written object, until one stops propagation.
	 *
	 * @param Event $event The dispatched event.
	 * @param array<int, array{listener: string, registers: array<int,string>|null, schemas: array<int,string>|null}> $subscriptions Slot's.
	 *
	 * @return float The nanoseconds spent in the invoked listeners.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ObjectEventFilterRun::targetOf reads the written object off the event.
	 */
	private function invokeWanted(Event $event, array $subscriptions): float {
		$target     = ObjectEventFilterRun::targetOf(event: $event);
		$listenerNs = 0.0;
		foreach ($subscriptions as $subscription) {
			if ($this->wants(subscription: $subscription, target: $target) === false) {
				$this->tracer->skipped();
				continue;
			}

			$listenerNs += $this->invoke(class: $subscription['listener'], event: $event);
			if ($event->isPropagationStopped() === true) {
				// Parity with Nextcloud's dispatcher: a listener that stops
				// propagation (a refusing pre-save guard) ends the slot too.
				break;
			}
		}

		return $listenerNs;
	}//end invokeWanted()

	/**
	 * Invoke one subscription that wants the written object.
	 *
	 * @param string $class The subscribed listener's class name.
	 * @param Event  $event The dispatched event.
	 *
	 * @return float Nanoseconds spent inside the listener while tracing, else 0.
	 */
	private function invoke(string $class, Event $event): float {
		$listener = $this->resolve(class: $class);
		if ($listener === null) {
			return 0.0;
		}

		if ($this->tracer->isOn() === false) {
			$listener->handle($event);
			return 0.0;
		}

		return $this->tracer->timedHandle(listener: $listener, event: $event);
	}//end invoke()

	/**
	 * Decide whether one subscription wants this object.
	 *
	 * No object on the event (a merge): a filter cannot be applied, and
	 * skipping would leave every filtered listener on it silently dead.
	 *
	 * @param array{listener: string, registers: array<int,string>|null, schemas: array<int,string>|null} $subscription The declaration.
	 * @param array{0: string|null, 1: string|null, 2: bool} $target Register id, schema id, and whether the event carries an object.
	 *
	 * @return boolean
	 */
	private function wants(array $subscription, array $target): bool {
		if ($this->filterEnabled() === false || $target[2] === false) {
			return true;
		}

		return $this->filterAccepts(tokens: $subscription['registers'], run: $this->filterRun(id: $target[0], isSchema: false))
			&& $this->filterAccepts(tokens: $subscription['schemas'], run: $this->filterRun(id: $target[1], isSchema: true));
	}//end wants()

	/**
	 * One declared filter's comparison against the written object.
	 *
	 * @param string|null $id       The written object's register/schema id.
	 * @param boolean     $isSchema True for schemas, false for registers.
	 *
	 * @return ObjectEventFilterRun
	 */
	private function filterRun(?string $id, bool $isSchema): ObjectEventFilterRun {
		$run = new ObjectEventFilterRun();
		$run->id = $id;
		$run->isSchema = $isSchema;
		return $run;
	}//end filterRun()

	/**
	 * Whether one declared filter (registers or schemas) accepts the object.
	 *
	 * An object without a register or schema is not in the declared one:
	 * fail closed. Invoking here is how a listener filtered to one schema
	 * once ran on every update instance-wide (live defect H1).
	 *
	 * @param array<int,string>|null $tokens Declared tokens, or null for no filter.
	 * @param ObjectEventFilterRun   $run    The written object's id and which filter this is.
	 *
	 * @return boolean
	 */
	private function filterAccepts(?array $tokens, ObjectEventFilterRun $run): bool {
		if ($tokens === null) {
			return true;
		}

		if ($run->id === null) {
			return false;
		}

		return $this->tokensMatch(tokens: $tokens, run: $run);
	}//end filterAccepts()

	/**
	 * Whether any declared token resolves to the given id.
	 *
	 * Tokens are classified, not tried both ways. An all-digit token is an
	 * **id**: it is compared directly and never resolved as a slug. Anything
	 * else is a **slug**: it is answered from the per-request map and never
	 * compared as an id.
	 *
	 * The classification is the load-bearing half of the numeric-declaration
	 * fix. Keeping ids out of the slug path is not an optimisation — a numeric
	 * token resolved as a slug matches no row, so the subscription would never
	 * fire and the listener would be silently dead. That failure is strictly
	 * worse than the `TypeError` it replaced, because a 500 is at least loud.
	 *
	 * @param array<int,string>    $tokens Declared slugs and/or ids.
	 * @param ObjectEventFilterRun $run    The written object's (non-null) id and which filter this is.
	 *
	 * @return boolean
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ObjectEventSubscription is the request-wide subscription table every listener shares by design.
	 */
	private function tokensMatch(array $tokens, ObjectEventFilterRun $run): bool {
		$slugs = [];
		foreach ($tokens as $token) {
			$token = (string)$token;
			if (ObjectEventSubscription::isIdToken($token) === false) {
				$slugs[] = $token;
				continue;
			}

			if ($token === $run->id) {
				return true;
			}
		}

		return $slugs !== [] && $this->slugsMatch(slugs: $slugs, run: $run);
	}//end tokensMatch()

	/**
	 * Whether any declared slug resolves to the given id.
	 *
	 * @param array<int,string>    $slugs Declared slugs.
	 * @param ObjectEventFilterRun $run   The written object's id and which filter this is.
	 *
	 * @return boolean
	 */
	private function slugsMatch(array $slugs, ObjectEventFilterRun $run): bool {
		$map     = $this->maps->tokenMap(isSchema: $run->isSchema, tracer: $this->tracer);
		$failure = $this->maps->takeFailure();
		if ($failure !== null) {
			$this->logger->warning('Filtered object-event subscription could not resolve slugs: ' . $failure->getMessage(), ['exception' => $failure]);
		}

		foreach ($slugs as $slug) {
			if (in_array($run->id, ($map[strtolower($slug)] ?? []), true) === true) {
				return true;
			}
		}

		return false;
	}//end slugsMatch()

	/**
	 * Resolve and memoise a subscribed listener.
	 *
	 * @param string $class Listener class name.
	 *
	 * @return IEventListener|null Null when the class cannot be resolved.
	 */
	private function resolve(string $class): ?IEventListener {
		if (array_key_exists($class, $this->resolved) === false) {
			$this->resolved[$class] = $this->load(class: $class);
		}

		return $this->resolved[$class];
	}//end resolve()

	/**
	 * Load a subscribed listener from the container.
	 *
	 * @param string $class Listener class name.
	 *
	 * @return IEventListener|null Null, logged, when it cannot be loaded or is no listener.
	 */
	private function load(string $class): ?IEventListener {
		try {
			$listener = $this->container->get($class);
		} catch (\Throwable $e) {
			$this->logger->error('Could not load filtered event listener service ' . $class . ': ' . $e->getMessage(), ['exception' => $e]);
			return null;
		}

		if (($listener instanceof IEventListener) === false) {
			$this->logger->error('Filtered event listener ' . $class . ' does not implement IEventListener');
			return null;
		}

		return $listener;
	}//end load()

	/**
	 * Whether filtering is active.
	 *
	 * `occ config:app:set openregister objectEventFilter --value off` restores
	 * the pre-change behaviour instance-wide: every subscription is invoked on
	 * every dispatch, exactly as a global registration would. That is also the
	 * A/B knob, so both arms of a measurement run the same code at the same
	 * host load rather than being separate deploys minutes apart.
	 *
	 * @return boolean
	 */
	private function filterEnabled(): bool {
		if ($this->filterOn === null) {
			$this->filterOn = ($this->appConfig->getValueString('openregister', self::KILL_SWITCH, 'on') !== 'off');
		}

		return $this->filterOn;
	}//end filterEnabled()
}//end class
