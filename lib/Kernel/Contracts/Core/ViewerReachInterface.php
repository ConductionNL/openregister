<?php

/**
 * Core port: whom a shared view reaches.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;


/**
 * What a caller outside Core asks about the reach of a view (core.md section 3.2).
 *
 * Implemented by Service/Rbac/ViewerReachResolver with its own methods.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ViewerReachInterface {

	/**
	 * The access of the owner of a view.
	 *
	 * @var string
	 */
	public const ACCESS_OWNER = 'owner';

	/**
	 * The access of a caller who may change a view.
	 *
	 * @var string
	 */
	public const ACCESS_WRITE = 'write';

	/**
	 * The access of a caller who may only read a view.
	 *
	 * @var string
	 */
	public const ACCESS_READ = 'read';

	/**
	 * The signed-in user's id, or an empty string.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function currentUid(): string;

	/**
	 * The groups and organisations a user reaches through.
	 *
	 * @param string $userId The user.
	 *
	 * @return ViewerReach
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function reachOf(string $userId): ViewerReach;

	/**
	 * Whether a view is shared with someone in this reach.
	 *
	 * @param array       $view  The view.
	 * @param ViewerReach $reach The viewer's reach.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function reaches(array $view, ViewerReach $reach): bool;

	/**
	 * The access a caller holds on one view: owner, edit or read, or null when it does not reach them.
	 *
	 * @param array       $view  The serialised view.
	 * @param ViewerReach $reach The caller's reach.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function accessOf(array $view, ViewerReach $reach): ?string;

	/**
	 * Whether a caller may change a view's sharing and delete it: its owner or an administrator.
	 *
	 * @param array       $view  The serialised view.
	 * @param ViewerReach $reach The caller's reach.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function mayAdministerAs(array $view, ViewerReach $reach): bool;

	/**
	 * Findings for a share list about to be written, against the users and groups that exist.
	 *
	 * @param mixed $sharedWith The declared share list.
	 *
	 * @return array<int, array{code: string, message: string}> The findings; empty when the list may be stored.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function shareFindings(mixed $sharedWith): array;

	/**
	 * The fields of an update a reached viewer may not change.
	 *
	 * @param ReachedView $reached The view and how it was reached.
	 * @param array       $update  The update.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function refusedFields(ReachedView $reached, array $update): array;

	/**
	 * Refuse naming recipients the viewer may not name.
	 *
	 * @param ReachedView $reached The view and how it was reached.
	 * @param array       $data    The data naming the recipients.
	 *
	 * @return void
	 *
	 * @throws \Exception When the viewer may not name them.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function assertMayNameRecipients(ReachedView $reached, array $data): void;

	/**
	 * Whether a recipient, a `user:<uid>` or a group id, may read the view.
	 *
	 * @param array<string, mixed> $view      The view.
	 * @param string               $recipient The recipient.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function recipientReads(array $view, string $recipient): bool;
}//end interface
