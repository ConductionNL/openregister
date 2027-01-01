<?php

/**
 * What the minimal boot of the lean entry point has to register so that every listener of an OpenRegister
 * event the full stack has is there too (ADR-015 Rule 2a, step 3).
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

use OCP\EventDispatcher\IEventDispatcher;
use OCP\ICache;

/**
 * A plan is the list of other apps that listen to an OpenRegister event, plus the listener count of every
 * OpenRegister event as the full stack has it. The full stack records the plan; the minimal boot registers
 * core, OpenRegister, the authentication apps and the plan's apps, and serves the request only when its own
 * counts equal the recorded ones. Anything else (no plan yet, an owner that is no app, a listener another app
 * only adds in boot()) shows up as a difference, and the request goes to the full stack.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */
final class LeanMinimalPlan {

	/**
	 * The namespace of OpenRegister's own events and listeners.
	 */
	private const OWN_NAMESPACE = 'OCA\\OpenRegister\\';

	/**
	 * How long a recorded plan lives, in seconds.
	 */
	private const TTL = 86400;

	/**
	 * Build the plan store.
	 *
	 * @param ICache $cache The distributed cache both entry points share.
	 */
	public function __construct(private readonly ICache $cache) {
	}//end __construct()

	/**
	 * The cache key for an instance state: an enable, disable or upgrade makes the old plan unreachable.
	 *
	 * @param array<string, string> $appVersions Enabled app id to installed version.
	 *
	 * @return string The key.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function key(array $appVersions): string {
		ksort($appVersions);
		return 'lean.plan.' . md5((string)json_encode($appVersions));
	}//end key()

	/**
	 * The listener count of every OpenRegister event that has a listener.
	 *
	 * @param IEventDispatcher $dispatcher The dispatcher.
	 *
	 * @return array<string, int>|null Event class to count, sorted; null when the dispatcher cannot be read.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function counts(IEventDispatcher $dispatcher): ?array {
		$listeners = self::listeners(dispatcher: $dispatcher);
		if ($listeners === null) {
			return null;
		}

		$counts = array_map('count', $listeners);
		ksort($counts);
		return $counts;
	}//end counts()

	/**
	 * The plan for the listeners a full-stack request has.
	 *
	 * @param IEventDispatcher      $dispatcher    The dispatcher.
	 * @param array<string, string> $namespaceApps App namespace (the part after OCA\) to app id.
	 *
	 * @return array{apps: list<string>, counts: array<string, int>}|null Null when an owner is no known app.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function capture(IEventDispatcher $dispatcher, array $namespaceApps): ?array {
		$listeners = self::listeners(dispatcher: $dispatcher);
		if ($listeners === null) {
			return null;
		}

		$apps = self::ownerApps(owners: self::foreignOwners(listeners: $listeners), namespaceApps: $namespaceApps);
		if ($apps === null) {
			return null;
		}

		return ['apps' => $apps, 'counts' => (array)self::counts(dispatcher: $dispatcher)];
	}//end capture()

	/**
	 * The listeners of each OpenRegister event that has one.
	 *
	 * @param IEventDispatcher $dispatcher The dispatcher.
	 *
	 * @return array<string, list<mixed>>|null Event class to listeners; null when the dispatcher cannot be read.
	 */
	private static function listeners(IEventDispatcher $dispatcher): ?array {
		if (method_exists($dispatcher, 'getSymfonyDispatcher') === false) {
			return null;
		}

		$own = [];
		foreach ($dispatcher->getSymfonyDispatcher()->getListeners() as $event => $listeners) {
			if (self::ownListened(event: (string)$event, listeners: $listeners) === true) {
				$own[(string)$event] = array_values($listeners);
			}
		}

		return $own;
	}//end listeners()

	/**
	 * Whether an event is OpenRegister's and has a listener.
	 *
	 * @param string $event     The event name.
	 * @param array  $listeners Its listeners.
	 *
	 * @return bool True for an OpenRegister event with at least one listener.
	 */
	private static function ownListened(string $event, array $listeners): bool {
		return str_starts_with($event, self::OWN_NAMESPACE) === true && $listeners !== [];
	}//end ownListened()

	/**
	 * The owner classes of the listeners that are not OpenRegister's own.
	 *
	 * @param array<string, list<mixed>> $listeners Event class to listeners.
	 *
	 * @return list<string> Owner class names, one entry per listener.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) LeanListenerManifest::owner() is a pure helper.
	 */
	private static function foreignOwners(array $listeners): array {
		$owners = [];
		foreach (array_merge(...array_values($listeners)) as $listener) {
			$owner = LeanListenerManifest::owner(listener: $listener);
			if (str_starts_with($owner, self::OWN_NAMESPACE) === false) {
				$owners[] = $owner;
			}
		}

		return $owners;
	}//end foreignOwners()

	/**
	 * The app ids behind owner classes.
	 *
	 * @param list<string>          $owners        Owner class names.
	 * @param array<string, string> $namespaceApps App namespace to app id.
	 *
	 * @return list<string>|null Sorted app ids; null when an owner is not an enabled app's class.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function ownerApps(array $owners, array $namespaceApps): ?array {
		$apps = [];
		foreach ($owners as $owner) {
			$app = self::appOf(owner: $owner, namespaceApps: $namespaceApps);
			if ($app === null) {
				return null;
			}

			$apps[$app] = true;
		}

		$apps = array_keys($apps);
		sort($apps);
		return $apps;
	}//end ownerApps()

	/**
	 * The app id of one owner class: core for Nextcloud's own classes, null for anything unknown.
	 *
	 * @param string                $owner         The owner class name.
	 * @param array<string, string> $namespaceApps App namespace to app id.
	 *
	 * @return string|null The app id.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function appOf(string $owner, array $namespaceApps): ?string {
		$owner = ltrim($owner, '\\');
		if (self::isCore(owner: $owner) === true) {
			return 'core';
		}

		$parts = explode('\\', $owner);
		if (count($parts) < 3 || $parts[0] !== 'OCA') {
			return null;
		}

		return ($namespaceApps[$parts[1]] ?? null);
	}//end appOf()

	/**
	 * Whether a class is Nextcloud's own.
	 *
	 * @param string $owner The class name, without a leading backslash.
	 *
	 * @return bool True for OC\ and OCP\ classes.
	 */
	private static function isCore(string $owner): bool {
		return str_starts_with($owner, 'OC\\') === true || str_starts_with($owner, 'OCP\\') === true;
	}//end isCore()

	/**
	 * Keep a plan, unless the same one is there already.
	 *
	 * @param string                                                  $key  The instance-state key.
	 * @param array{apps: list<string>, counts: array<string, int>} $plan The plan.
	 *
	 * @return void
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public function record(string $key, array $plan): void {
		if ($this->cache->get($key) === $plan) {
			return;
		}

		$this->cache->set($key, $plan, self::TTL);
	}//end record()

	/**
	 * The recorded plan, when one is there and well-formed.
	 *
	 * @param string $key The instance-state key.
	 *
	 * @return array{apps: list<string>, counts: array<string, int>}|null The plan.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public function plan(string $key): ?array {
		$plan = $this->cache->get($key);
		if (self::wellFormed(plan: $plan) === false) {
			return null;
		}

		return ['apps' => array_values(array_map('strval', $plan['apps'])), 'counts' => $plan['counts']];
	}//end plan()

	/**
	 * Whether a cached value has the shape of a plan.
	 *
	 * @param mixed $plan The cached value.
	 *
	 * @return bool True for an array with an apps list and a counts map.
	 */
	private static function wellFormed(mixed $plan): bool {
		return is_array($plan) === true && is_array($plan['apps'] ?? null) === true && is_array($plan['counts'] ?? null) === true;
	}//end wellFormed()

	/**
	 * Whether a recorded plan still holds: its counts are the same and nothing in it changed since.
	 *
	 * @param string $key    The instance-state key.
	 * @param array  $counts The counts a request has now.
	 *
	 * @return bool True when a plan with these counts is recorded.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public function holds(string $key, array $counts): bool {
		return ($this->plan(key: $key)['counts'] ?? null) === $counts;
	}//end holds()
}//end class
