<?php

/**
 * The object write listeners the full stack has, recorded so the lean entry point can tell whether it would
 * miss one (ADR-015 rule 5).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware\Support;

use Closure;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectWriteRequestEvent;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\ICache;
use ReflectionFunction;
use ReflectionObject;

/**
 * Listener counts per object write event. The full stack (every enabled app booted) records them; the lean
 * path, which boots OpenRegister only, compares its own. Equal counts mean no other app added a listener at
 * boot time that the lean path would skip. The cache key carries the enabled apps and their versions, so an
 * enable, disable or upgrade makes the old manifest unreachable and creates fall back until a full-stack
 * request records a new one.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */
final class LeanListenerManifest {

	/**
	 * The events a create dispatches.
	 */
	public const EVENTS = [
		ObjectWriteRequestEvent::class,
		ObjectCreatingEvent::class,
		ObjectCreatedEvent::class,
	];

	/**
	 * How long a recorded manifest lives, in seconds.
	 */
	private const TTL = 86400;

	/**
	 * The namespace of OpenRegister's own events and listeners.
	 */
	private const OWN_NAMESPACE = 'OCA\\OpenRegister\\';

	/**
	 * Build the manifest store.
	 *
	 * @param ICache $cache The distributed cache both entry points share.
	 */
	public function __construct(private readonly ICache $cache) {
	}//end __construct()

	/**
	 * The cache key for an instance state.
	 *
	 * @param array<string, string> $appVersions Enabled app id to installed version.
	 *
	 * @return string The key.
	 */
	public static function key(array $appVersions): string {
		ksort($appVersions);
		return 'lean.listeners.' . md5((string)json_encode($appVersions));
	}//end key()

	/**
	 * Count the listeners of each write event.
	 *
	 * @param IEventDispatcher $dispatcher The dispatcher.
	 *
	 * @return array<string, int>|null The counts, or null when the dispatcher cannot list its listeners.
	 */
	public static function snapshot(IEventDispatcher $dispatcher): ?array {
		if (method_exists($dispatcher, 'getSymfonyDispatcher') === false) {
			return null;
		}

		$symfony = $dispatcher->getSymfonyDispatcher();
		$counts  = [];
		foreach (self::EVENTS as $event) {
			$counts[$event] = count($symfony->getListeners($event));
		}

		return $counts;
	}//end snapshot()

	/**
	 * Record the full stack's counts unless this instance state already has them.
	 *
	 * @param string             $key    The key of {@see self::key()}.
	 * @param array<string, int> $counts The counts of {@see self::snapshot()}.
	 *
	 * @return void
	 */
	public function record(string $key, array $counts): void {
		if ($this->cache->get($key) === $counts) {
			return;
		}

		$this->cache->set($key, $counts, self::TTL);
	}//end record()

	/**
	 * Whether the lean path's counts equal the recorded ones.
	 *
	 * @param string                  $key    The key of {@see self::key()}.
	 * @param array<string, int>|null $counts The lean path's counts.
	 *
	 * @return bool False when nothing is recorded, the counts are unknown or they differ.
	 */
	public function matches(string $key, ?array $counts): bool {
		$recorded = $this->cache->get($key);
		if (is_array($recorded) === false || $counts === null) {
			return false;
		}

		return $recorded === $counts;
	}//end matches()
	/**
	 * The cache key of the foreign-listener record for the installed app versions.
	 *
	 * @param array<string, string> $appVersions App id to installed version.
	 *
	 * @return string The cache key.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function foreignKey(array $appVersions): string {
		ksort($appVersions);
		return 'lean.foreign.' . md5((string)json_encode($appVersions));
	}//end foreignKey()

	/**
	 * The OpenRegister events another app listens to, on a fully booted stack.
	 *
	 * The minimal boot (ADR-015 step 2) registers only core, OpenRegister and the authentication apps, so a
	 * listener another app adds to an OpenRegister event (an extension point such as the principal resolvers,
	 * or an object event) would be missing there. Recorded by the normal stack, read before the minimal boot.
	 *
	 * @param IEventDispatcher $dispatcher The event dispatcher of a fully booted request.
	 *
	 * @return list<string>|null The event names, sorted; null when the dispatcher cannot be inspected.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function foreignEvents(IEventDispatcher $dispatcher): ?array {
		if (method_exists($dispatcher, 'getSymfonyDispatcher') === false) {
			return null;
		}

		$foreign = [];
		foreach ($dispatcher->getSymfonyDispatcher()->getListeners() as $event => $listeners) {
			if (self::foreignListened(event: (string)$event, listeners: $listeners) === true) {
				$foreign[] = (string)$event;
			}
		}

		sort($foreign);
		return $foreign;
	}//end foreignEvents()

	/**
	 * Whether an OpenRegister event has a listener of a class outside OpenRegister.
	 *
	 * @param string            $event     The event name.
	 * @param array<int, mixed> $listeners The listeners of that event.
	 *
	 * @return bool True when another app (or an unknown owner) listens to an OpenRegister event.
	 */
	private static function foreignListened(string $event, array $listeners): bool {
		if (str_starts_with($event, self::OWN_NAMESPACE) === false) {
			return false;
		}

		foreach ($listeners as $listener) {
			if (str_starts_with(self::owner(listener: $listener), self::OWN_NAMESPACE) === false) {
				return true;
			}
		}

		return false;
	}//end foreignListened()

	/**
	 * The class a listener belongs to, empty when it cannot be told.
	 *
	 * @param mixed $listener A listener as the Symfony dispatcher holds it.
	 *
	 * @return string The class name, or empty.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function owner(mixed $listener): string {
		if (is_array($listener) === true) {
			$listener = ($listener[0] ?? null);
		}

		if (is_string($listener) === true) {
			return $listener;
		}

		if (is_object($listener) === false) {
			return '';
		}

		return self::objectOwner(listener: $listener);
	}//end owner()

	/**
	 * The class an object listener belongs to: a closure by its scope, Nextcloud's wrapped service listener by
	 * the class it names, anything else by its own class.
	 *
	 * @param object $listener The listener.
	 *
	 * @return string The class name, or empty.
	 */
	private static function objectOwner(object $listener): string {
		if ($listener instanceof Closure) {
			return ((new ReflectionFunction($listener))->getClosureScopeClass()?->getName() ?? '');
		}

		$reflection = new ReflectionObject($listener);
		if ($reflection->hasProperty('class') === false) {
			return $listener::class;
		}

		$class = $reflection->getProperty('class')->getValue($listener);
		if (is_string($class) === false) {
			return '';
		}

		return ltrim($class, '\\');
	}//end objectOwner()

	/**
	 * Store the foreign-listener record when it changed.
	 *
	 * @param string       $key    The cache key, {@see self::foreignKey()}.
	 * @param list<string> $events The events with foreign listeners.
	 *
	 * @return void
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public function recordForeign(string $key, array $events): void {
		if ($this->cache->get($key) === $events) {
			return;
		}

		$this->cache->set($key, $events, self::TTL);
	}//end recordForeign()

	/**
	 * Whether a normal request recorded that no other app listens to an OpenRegister event.
	 *
	 * @param string $key The cache key, {@see self::foreignKey()}.
	 *
	 * @return bool True only for a recorded empty list; false when nothing was recorded yet.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public function noForeignListeners(string $key): bool {
		return $this->cache->get($key) === [];
	}//end noForeignListeners()
}//end class
