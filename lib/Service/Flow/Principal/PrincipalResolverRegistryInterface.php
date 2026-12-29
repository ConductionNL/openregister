<?php

/**
 * PrincipalResolverRegistryInterface: what callers outside the component use of PrincipalResolverRegistry.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Principal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Principal;

/**
 * The principal types the flow principal endpoint lists, whether a type is understood, and what
 * one reference or a list of references resolves to.
 *
 * Declares only what callers outside the component use; the rest of the
 * class stays its own.
 */
interface PrincipalResolverRegistryInterface {

	/**
	 * Every type this instance understands, for an editor to offer.
	 *
	 * @return array<int, string> The types, sorted so the list is stable.
	 *
	 * @spec openspec/changes/flow-typed-principals/specs/flow-typed-principals/spec.md
	 */
	public function types(): array;

	/**
	 * The user ids one reference means, right now.
	 *
	 * An UNKNOWN type resolves to nothing and says so in the log; it is not an
	 * exception.
	 *
	 * @param PrincipalReference $reference The reference.
	 *
	 * @return array<int, string> The user ids, possibly empty.
	 *
	 * @spec openspec/changes/flow-typed-principals/specs/flow-typed-principals/spec.md
	 */
	public function resolve(PrincipalReference $reference): array;

	/**
	 * Whether this instance understands a type.
	 *
	 * The answer depends on what is installed: a flow naming a type is valid
	 * only where an app answers for that type.
	 *
	 * @param string $type The principal type.
	 *
	 * @return bool Whether a resolver answers for it.
	 *
	 * @spec openspec/changes/flow-typed-principals/specs/flow-typed-principals/spec.md
	 */
	public function has(string $type): bool;

	/**
	 * The union of what a list of references means.
	 *
	 * @param array<int, PrincipalReference> $references The references.
	 *
	 * @return array<int, string> The user ids.
	 *
	 * @spec openspec/changes/flow-typed-principals/specs/flow-typed-principals/spec.md
	 */
	public function resolveAll(array $references): array;

	/**
	 * Whether the principal a reference names exists, apart from who holds it.
	 *
	 * False for a type nothing on this instance resolves. Null when the type's
	 * resolver cannot say: the caller then reports the reference as resolving
	 * to nobody.
	 *
	 * @param PrincipalReference $reference The reference.
	 *
	 * @return bool|null Whether it exists, or null when unknown.
	 *
	 * @spec openspec/specs/flow-typed-principals/spec.md#requirement-a-reference-that-resolves-to-nobody-refuses-the-task
	 */
	public function exists(PrincipalReference $reference): ?bool;
}//end interface
