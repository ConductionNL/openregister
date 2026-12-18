<?php

/**
 * ViewerReachCheckInterface: who may read, share and be alerted on a view.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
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

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Exception\ViewAlertRecipientException;
use OCA\OpenRegister\Kernel\Contracts\Core\ReachedView;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReach;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReachInterface;

/**
 * The caller's reach over a saved view, and the checks the view endpoints and alert listeners run with it.
 *
 * Bound to ViewerReachResolver in ContractBindings.
 */
interface ViewerReachCheckInterface extends ViewerReachInterface {

	/**
	 * The signed-in caller's uid, or an empty string when nobody is signed in.
	 *
	 * An empty string rather than null because every call site turned null
	 * into exactly that, and eight copies of the same conversion is eight
	 * places for one of them to convert it differently.
	 *
	 * @return string The uid, or ''.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	#[\Override]
	public function currentUid(): string;

	/**
	 * How far one caller reaches: their groups, and whether they administer.
	 *
	 * An unreadable membership is NOT an authorization. It answers no groups
	 * and no administration, so the caller sees their own views and the public
	 * ones and nothing else, which is the fail-closed direction.
	 *
	 * @param string $userId The caller.
	 *
	 * @return ViewerReach The caller's reach.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	#[\Override]
	public function reachOf(string $userId): ViewerReach;

	/**
	 * Whether a view reaches this caller at all: owned, shared with one of their groups, public, or an administrator.
	 *
	 * @param array<string, mixed> $view  The serialised view.
	 * @param ViewerReach          $reach The caller's reach.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	#[\Override]
	public function reaches(array $view, ViewerReach $reach): bool;

	/**
	 * The access a caller holds on one view: owner, edit or read, or null when
	 * the view does not reach them through ownership, a share or being public.
	 *
	 * @param array<string, mixed> $view  The serialised view.
	 * @param ViewerReach          $reach The caller's reach.
	 *
	 * @return string|null The access.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	#[\Override]
	public function accessOf(array $view, ViewerReach $reach): ?string;

	/**
	 * The fields of an update this caller may NOT make to one view.
	 *
	 * The three questions the endpoint used to ask separately, answered
	 * together: what the view grants this caller, whether they may administer
	 * it, and which of the fields they sent that combination refuses. Asking
	 * them one at a time from the controller left the third free to be called
	 * with the wrong answer to the first two.
	 *
	 * @param ReachedView          $reached The serialised view and the caller's reach.
	 * @param array<string, mixed> $update  The fields the caller sent; only those whose value changes are judged.
	 *
	 * @return array<int, string> The refused field names, empty when the update may proceed.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	#[\Override]
	public function refusedFields(ReachedView $reached, array $update): array;

	/**
	 * Refuse a save whose alert names recipients this caller may not add.
	 *
	 * The view is judged as it will be saved: the stored view (or, on create,
	 * just its owner) with the body's `isPublic` and `sharedWith` laid over it;
	 * a caller replacing the whole view (PUT) lays over the `isPublic` the save
	 * will write. The stored alert's recipients are not judged as additions, but
	 * one the save itself stops reaching is refused.
	 *
	 * @param ReachedView          $reached The stored view (or `['owner' => <uid>]` on create) and the caller's reach.
	 * @param array<string, mixed> $data    The request body.
	 *
	 * @return void
	 *
	 * @throws ViewAlertRecipientException When a recipient may not be added.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	#[\Override]
	public function assertMayNameRecipients(ReachedView $reached, array $data): void;

	/**
	 * Whether a recipient, a `user:<uid>` or a group id, may read the view.
	 *
	 * @param array<string, mixed> $view      The view.
	 * @param string               $recipient The recipient.
	 *
	 * @return bool True when the view reaches every person the recipient names.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	#[\Override]
	public function recipientReads(array $view, string $recipient): bool;

	/**
	 * Findings for a share list about to be written, against the users and groups that exist.
	 *
	 * @param mixed $sharedWith The declared share list.
	 *
	 * @return array<int, array{code: string, message: string}> The findings; empty when the list may be stored.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	#[\Override]
	public function shareFindings(mixed $sharedWith): array;
}//end interface
