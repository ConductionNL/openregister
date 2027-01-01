<?php

/**
 * OpenRegister Example Set Installed Event
 *
 * Dispatched once an install of an example set has finished.
 *
 * A set writes inside a system operation, so OpenRegister withholds the object
 * lifecycle events for every row it writes (MagicMapper::suppressLifecycleEvents()):
 * seeding is not a user action. An app that keeps derived state beside its objects
 * (per-object grants, audit anchors, projections) therefore never hears about a
 * set's rows. This one event tells it, after the whole set is written, which set
 * it was and which apps it brought fragments from, so the app can bring its own
 * derived state up to date once.
 *
 * @category Event
 * @package  OCA\OpenRegister\Event
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-app-hears-that-a-set-was-installed-req-exs-025
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

use OCP\EventDispatcher\Event;

/**
 * A set finished installing: its name, the apps that brought fragments and whether it arrived whole.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-app-hears-that-a-set-was-installed-req-exs-025
 */
class ExampleSetInstalledEvent extends Event {

	/**
	 * Constructor.
	 *
	 * @param string             $set  The set's name.
	 * @param array<int, string> $apps The apps whose fragments the install wrote.
	 * @param bool               $ok   Whether the install proved complete.
	 */
	public function __construct(
		private readonly string $set,
		private readonly array $apps,
		private readonly bool $ok,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * The set's name.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-app-hears-that-a-set-was-installed-req-exs-025
	 */
	public function getSet(): string {
		return $this->set;
	}//end getSet()

	/**
	 * The apps whose fragments the install wrote.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-app-hears-that-a-set-was-installed-req-exs-025
	 */
	public function getApps(): array {
		return $this->apps;
	}//end getApps()

	/**
	 * Whether the app brought a fragment to this set.
	 *
	 * @param string $app The app id.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-app-hears-that-a-set-was-installed-req-exs-025
	 */
	public function brought(string $app): bool {
		return in_array($app, $this->apps, true);
	}//end brought()

	/**
	 * Whether the install proved complete (nothing dropped, missing or lost).
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-app-hears-that-a-set-was-installed-req-exs-025
	 */
	public function isComplete(): bool {
		return $this->ok;
	}//end isComplete()
}//end class
