<?php
/**
 * SharePrincipalsInterface: what a caller outside Core asks of an object's share list.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Service\Sharing\ShareGrantee;
use OCA\OpenRegister\Service\Sharing\ShareListCheck;

/**
 * Validates an object's share list and derives the principal lists RBAC matches.
 *
 * Implemented by Core's Service/Sharing/SharePrincipalDeriver; its own
 * SharePrincipalDeriverInterface extends this port, so both resolve to the
 * same shared instance. The credential API (Integrations) reaches it only
 * through here.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface SharePrincipalsInterface {

	/**
	 * The rich share list property.
	 *
	 * @var string
	 */
	public const PROP_SHARED_WITH = 'sharedWith';

	/**
	 * The derived user-principal list property.
	 *
	 * @var string
	 */
	public const PROP_SHARED_USERS = 'sharedUsers';

	/**
	 * The derived group-principal list property.
	 *
	 * @var string
	 */
	public const PROP_SHARED_GROUPS = 'sharedGroups';

	/**
	 * Recompute the derived principal lists on an object body.
	 *
	 * Call this on EVERY write. Any `sharedUsers` / `sharedGroups` the caller
	 * supplied is discarded and replaced — they are derived, and accepting them
	 * would let a client grant itself access without appearing in `sharedWith`.
	 *
	 * An absent or malformed `sharedWith` yields two EMPTY lists rather than
	 * leaving whatever was there before, so a share list cleared by an update
	 * cannot leave stale principals behind still granting access.
	 *
	 * @param array<string, mixed> $object The object body being written.
	 *
	 * @return array<string, mixed> The body with the derived lists recomputed.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function apply(array $object): array;

	/**
	 * The entries of a share list that are well-formed enough to grant anything.
	 *
	 * Fails closed per entry: an unknown `type`, a missing/blank/non-string `id`,
	 * or a non-array entry is DROPPED rather than stored, so a malformed entry
	 * can never widen access. Dropping one entry does not invalidate the others.
	 *
	 * @param mixed $sharedWith The raw `sharedWith` value.
	 *
	 * @return array<int, array{type: string, id: string, permission: string|null}> Valid entries.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function validEntries(mixed $sharedWith): array;

	/**
	 * Whether a principal holds one of the given permissions on a share list.
	 *
	 * The RBAC predicate can only grant VISIBILITY — it matches the derived
	 * lists and knows nothing about the permission verb. Anything that enforces
	 * a verb (the flow trigger endpoint refusing a `read`-only recipient) has to
	 * read the rich list, which is what this answers.
	 *
	 * @param ShareGrantee   $grantee The acting user id and the acting user's group ids.
	 * @param ShareListCheck $check   The raw `sharedWith` value and the permissions that satisfy the check.
	 *        null is a MEANINGFUL permission, not sloppiness: a share entry that
	 *        carries no explicit permission has `permission => null`, and both
	 *        callers pass `['use', null]` to mean "an unqualified share counts
	 *        as 'use'". Narrowing the permissions to string[] would silently
	 *        stop matching those entries.
	 *
	 * @return bool True when a matching principal holds one of the permissions.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function grants(ShareGrantee $grantee, ShareListCheck $check): bool;
}//end interface
