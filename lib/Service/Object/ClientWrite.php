<?php

/**
 * OpenRegister client write frame
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

/**
 * Marks the one save an API client asked for, so a system-owned property can refuse it.
 *
 * The object API wraps its save in run(). The first save that claims the frame
 * is the client's own write; every save it causes (a cascade, a flow fired by
 * the save's event, a transition) finds the frame already claimed and is a
 * backend write, free to write system-owned properties. Code that never runs
 * inside the frame (a flow, a job, a command) is a backend write too (#2644,
 * #3596; Ruben's decision 8 Dec 2026).
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-system-owned-property-is-written-only-by-the-backend
 */
final class ClientWrite {

	/**
	 * Open frames, innermost last: true while the frame's save is still unclaimed.
	 *
	 * @var list<bool>
	 */
	private static array $frames = [];

	/**
	 * Run an API client's save inside a client write frame.
	 *
	 * @param callable $save The save.
	 *
	 * @return mixed What the save returns.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-system-owned-property-is-written-only-by-the-backend
	 */
	public static function run(callable $save): mixed {
		self::$frames[] = true;
		try {
			return $save();
		} finally {
			array_pop(self::$frames);
		}
	}//end run()

	/**
	 * Whether this save is the client's own; true once per frame, for the first save that asks.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-system-owned-property-is-written-only-by-the-backend
	 */
	public static function claim(): bool {
		$last = array_key_last(self::$frames);
		if ($last === null || self::$frames[$last] === false) {
			return false;
		}

		self::$frames[$last] = false;

		return true;
	}//end claim()
}//end class
