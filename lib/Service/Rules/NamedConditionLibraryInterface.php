<?php

/**
 * NamedConditionLibraryInterface: the named-condition vocabulary as callers use it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rules
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/rules-compose-read-transitions-and-time/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rules;

/**
 * How a named condition is declared, referenced and refused: the annotation key, the reference key, the depth
 * bound and the four reads. Callers type against this and read the constants from it.
 *
 * @spec openspec/changes/rules-compose-read-transitions-and-time/specs/flow-engine/spec.md
 */
interface NamedConditionLibraryInterface {

	/**
	 * The schema annotation the library is declared under.
	 *
	 * 🔴 IT MUST BE IN `Schema::ANNOTATION_VOCABULARY`, or `setConfiguration()`
	 * DROPS it on every save: the library would sit declared in the app's
	 * register JSON, visible in the repo, and never reach the running system,
	 * while every rule referencing it refused. The file records that trap five
	 * times over; this is the sixth.
	 *
	 * @var string
	 */
	public const ANNOTATION = 'x-openregister-conditions';

	/**
	 * The key a node uses to reference a named condition.
	 *
	 * A `$` prefix, like the dynamic variables, so a reference cannot collide
	 * with a JSONLogic or AST operator: neither dialect owns a key starting
	 * with a dollar.
	 *
	 * @var string
	 */
	public const REF = '$condition';

	/**
	 * How deep a chain of named conditions may go.
	 *
	 * Administered, in the sense that it is one number in one place rather
	 * than a belief spread over the code. Five is deeper than any composition
	 * anyone has asked for and shallow enough that a refusal arrives before a
	 * timeout does.
	 *
	 * @var int
	 */
	public const MAX_DEPTH = 5;

	/**
	 * The declared conditions, keyed by name; a declaration without an `expression` is dropped.
	 *
	 * @param array<string, mixed>|null $annotation The declaration.
	 *
	 * @return array<string, array{expression: mixed, description: string}> The library.
	 *
	 * @spec openspec/changes/rules-compose-read-transitions-and-time/specs/flow-engine/spec.md
	 */
	public function libraryFrom(?array $annotation): array;

	/**
	 * Every named condition a node references, directly.
	 *
	 * @param mixed $node The condition node.
	 *
	 * @return array<int, string> The names, in order of appearance.
	 *
	 * @spec openspec/changes/rules-compose-read-transitions-and-time/specs/flow-engine/spec.md
	 */
	public function referencesIn(mixed $node): array;

	/**
	 * Why a library and the nodes referencing it may not be saved, or null.
	 *
	 * @param array<string, mixed>|null $annotation The declared library.
	 * @param array<string, mixed>      $usingNodes Condition nodes by the name of what carries them.
	 *
	 * @return string|null The reason, naming the name.
	 *
	 * @spec openspec/changes/rules-compose-read-transitions-and-time/specs/flow-engine/spec.md
	 */
	public function refusalFor(?array $annotation, array $usingNodes = []): ?string;

	/**
	 * Which rules use each named condition, by direct reference.
	 *
	 * @param array<string, mixed> $usingNodes Condition nodes by the name of what carries them.
	 *
	 * @return array<string, array<int, string>> Condition name to the owners using it.
	 *
	 * @spec openspec/changes/rules-compose-read-transitions-and-time/specs/flow-engine/spec.md
	 */
	public function usage(array $usingNodes): array;
}//end interface
