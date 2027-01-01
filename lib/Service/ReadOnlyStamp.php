<?php

/**
 * OpenRegister ReadOnlyStamp
 *
 * Lets an OpenRegister engine write the readOnly fields it owns on one object,
 * while the write still runs as the acting user.
 *
 * `readOnly: true` means a CLIENT may not write the field. Some engines are the
 * field's only legitimate author: the merge engine stamps the merge status on
 * both records of a merge (dossiq `case.mergeState`), and that status is
 * declared readOnly precisely so nobody else can. Until now the only way past
 * the readOnly rule was SystemOperationContext, which also lifts RBAC and may
 * not be entered while handling a request (ADR-099). A merge is a request, so
 * every merge on a schema with a readOnly status was refused.
 *
 * This scope is the narrow alternative: it names one object and the fields the
 * engine stamps on it, and only those fields on only that object skip the
 * readOnly comparison. RBAC, multitenancy, `immutable`, schema validation and
 * every other rule still apply, and every other field of the same write is
 * still checked. It is entered only from PHP code, never from request data,
 * and ends with the callable, including on exceptions.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-an-engine-may-stamp-the-readonly-fields-it-owns
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

/**
 * A scope naming one object and the readOnly fields an engine stamps on it.
 *
 * The frames are one request-wide static stack. openregister's own callers use
 * an instance (around()/permits()); the static run()/allows() pair stays as the
 * class-name entry the apps that call it use (pipelinq, dossiq).
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-an-engine-may-stamp-the-readonly-fields-it-owns
 */
final class ReadOnlyStamp {

	/**
	 * The open stamps, innermost last: each names one object uuid and its stamped fields.
	 *
	 * @var list<array{uuid: string, properties: array<string, true>}>
	 */
	private static array $frames = [];

	/**
	 * A stamp for one object's fields; with no arguments, an instance that only reads the frames.
	 *
	 * @param string       $uuid       The object the engine writes.
	 * @param list<string> $properties The top-level fields the engine owns on it.
	 */
	public function __construct(
		private readonly string $uuid='',
		private readonly array $properties=[],
	) {
	}//end __construct()

	/**
	 * Run a callable while this stamp's fields of its object may be written despite `readOnly`.
	 *
	 * @param callable $operation The write.
	 *
	 * @return mixed Whatever the callable returns.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-an-engine-may-stamp-the-readonly-fields-it-owns
	 */
	public function around(callable $operation) {
		return self::run(uuid: $this->uuid, properties: $this->properties, operation: $operation);
	}//end around()

	/**
	 * Whether an open stamp lets this field of this object skip the readOnly comparison.
	 *
	 * @param string|null $uuid     The object being written; null (a create) never matches.
	 * @param string      $property The top-level field.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-an-engine-may-stamp-the-readonly-fields-it-owns
	 */
	public function permits(?string $uuid, string $property): bool {
		return self::allows(uuid: $uuid, property: $property);
	}//end permits()

	/**
	 * Run a callable while the named fields of one object may be stamped despite `readOnly`.
	 *
	 * @param string       $uuid       The object the engine writes.
	 * @param list<string> $properties The top-level fields the engine owns on it.
	 * @param callable     $operation  The write.
	 *
	 * @return mixed Whatever the callable returns.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-an-engine-may-stamp-the-readonly-fields-it-owns
	 */
	public static function run(string $uuid, array $properties, callable $operation) {
		$names = [];
		foreach ($properties as $property) {
			if ($property !== '') {
				$names[$property] = true;
			}
		}

		self::$frames[] = ['uuid' => $uuid, 'properties' => $names];

		try {
			return $operation();
		} finally {
			array_pop(self::$frames);
		}
	}//end run()

	/**
	 * Whether an open stamp lets this field of this object skip the readOnly comparison.
	 *
	 * @param string|null $uuid     The object being written; null (a create) never matches.
	 * @param string      $property The top-level field.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-an-engine-may-stamp-the-readonly-fields-it-owns
	 */
	public static function allows(string|null $uuid, string $property): bool {
		if ($uuid === null || $uuid === '') {
			return false;
		}

		foreach (self::framesOf(uuid: $uuid) as $frame) {
			if (isset($frame['properties'][$property]) === true) {
				return true;
			}
		}

		return false;
	}//end allows()

	/**
	 * The open stamp frames of one object.
	 *
	 * @param string $uuid The object uuid.
	 *
	 * @return array The frames whose uuid is the given one.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-an-engine-may-stamp-the-readonly-fields-it-owns
	 */
	private static function framesOf(string $uuid): array {
		return array_filter(self::$frames, static fn (array $frame): bool => $frame['uuid'] === $uuid);
	}//end framesOf()
}//end class
