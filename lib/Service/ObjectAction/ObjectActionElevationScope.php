<?php

/**
 * The scoped elevation of one action run, for the duration of that run.
 *
 * Opened by {@see ObjectActionRunner} around the body of an action that
 * declares `elevate`, after the person's right on the subject and the
 * precondition have passed. While it is open, a write the person's own
 * rights refuse is allowed as the system when, and only when, it hits a
 * listed `(register, schema, verb)`. Every other refused write stays refused.
 * Each write let through is remembered, so its audit row can name the action
 * (`elevatedBy`), the person (`triggeredBy`) and `runAs: system` (ADR-099).
 *
 * Request-scoped and stacked, like {@see \OCA\OpenRegister\Kernel\Context\WriteCause}:
 * the frame is popped in a `finally`, so a throwing run never leaves an
 * elevation open for whatever the request does next. The schema save refuses
 * `elevate` on an async action, because a queued run executes after this
 * frame is gone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectAction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/declared-actions/spec.md#requirement-elevation-is-declared-scoped-and-attributed
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectAction;

/**
 * Holds the elevation of the action run in progress.
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/declared-actions/spec.md#requirement-elevation-is-declared-scoped-and-attributed
 */
final class ObjectActionElevationScope {

	/**
	 * Open frames, innermost last.
	 *
	 * @var list<array{action: string, person: string|null, entries: list<array<string, mixed>>, used: array<string, true>}>
	 */
	private static array $frames = [];

	/**
	 * Run an action body with its elevation open.
	 *
	 * @param ActionElevation $elevation The action, the person running it and its entries.
	 * @param callable        $operation The body.
	 *
	 * @return mixed Whatever the body returned.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/declared-actions/spec.md#requirement-elevation-is-declared-scoped-and-attributed
	 */
	public static function run(ActionElevation $elevation, callable $operation): mixed {
		self::$frames[] = ['action' => $elevation->action, 'person' => $elevation->person, 'entries' => $elevation->entries, 'used' => []];

		try {
			return $operation();
		} finally {
			array_pop(self::$frames);
		}
	}//end run()

	/**
	 * Whether a write the person's rights refused may go ahead as the system; marks the entry used.
	 *
	 * @param ElevatedWrite $write The schema, register and verb of the write.
	 *
	 * @return bool True when the open elevation lists it.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/declared-actions/spec.md#requirement-elevation-is-declared-scoped-and-attributed
	 */
	public static function permits(ElevatedWrite $write): bool {
		$frame = array_key_last(self::$frames);
		if ($frame === null || self::isElevatable(write: $write) === false) {
			return false;
		}

		return self::permitsInFrame(frame: $frame, write: $write);
	}//end permits()

	/**
	 * Whether a write could be elevated at all: it names its schema and an elevatable verb.
	 *
	 * @param ElevatedWrite $write The write.
	 *
	 * @return bool True when it could.
	 */
	private static function isElevatable(ElevatedWrite $write): bool {
		return $write->schemaId !== null && in_array($write->verb, ObjectActionElevation::VERBS, true) === true;
	}//end isElevatable()

	/**
	 * Whether an entry of one open frame lists the write; marks the listing entry used.
	 *
	 * @param int           $frame The frame index.
	 * @param ElevatedWrite $write The write, its schema known.
	 *
	 * @return bool True when the frame lists it.
	 */
	private static function permitsInFrame(int $frame, ElevatedWrite $write): bool {
		foreach (self::$frames[$frame]['entries'] as $entry) {
			if (self::matches(entry: $entry, write: $write) === true) {
				self::$frames[$frame]['used'][self::usedKey(registerId: $write->registerId, schemaId: $write->schemaId, verb: $write->verb)] = true;
				return true;
			}
		}

		return false;
	}//end permitsInFrame()

	/**
	 * The attribution an audit row of an elevated write carries, or null.
	 *
	 * @param string|int|null $registerId The register of the audited object.
	 * @param string|int|null $schemaId   The schema of the audited object.
	 * @param string          $verb       The audited action.
	 *
	 * @return array{elevatedBy: string, triggeredBy: string|null, runAs: string}|null The attribution.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/declared-actions/spec.md#requirement-elevation-is-declared-scoped-and-attributed
	 */
	public static function attributionFor(string|int|null $registerId, string|int|null $schemaId, string $verb): ?array {
		$frame = array_key_last(self::$frames);
		if ($frame === null || isset(self::$frames[$frame]['used'][self::usedKey(registerId: $registerId, schemaId: $schemaId, verb: $verb)]) === false) {
			return null;
		}

		return [
			'elevatedBy' => self::$frames[$frame]['action'],
			'triggeredBy' => self::$frames[$frame]['person'],
			'runAs' => 'system',
		];
	}//end attributionFor()

	/**
	 * The key under which a frame records an elevated write it permitted.
	 *
	 * @param string|int|null $registerId The register written to.
	 * @param string|int|null $schemaId   The schema written to.
	 * @param string          $verb       The action.
	 *
	 * @return string The key.
	 */
	private static function usedKey(string|int|null $registerId, string|int|null $schemaId, string $verb): string {
		return $registerId . ':' . $schemaId . ':' . $verb;
	}//end usedKey()

	/**
	 * Whether an entry lists this write.
	 *
	 * The write must name the listed register, schema and verb; a write that
	 * names no register matches no entry.
	 *
	 * @param array{register: string, schema: string, verbs: list<string>} $entry The entry.
	 * @param ElevatedWrite                                                     $write The write, its schema known.
	 *
	 * @return bool True when it does.
	 */
	private static function matches(array $entry, ElevatedWrite $write): bool {
		if ($entry['schema'] !== (string)$write->schemaId || in_array($write->verb, $entry['verbs'], true) === false) {
			return false;
		}

		return ($write->registerId !== null && $entry['register'] === (string)$write->registerId);
	}//end matches()
}//end class
