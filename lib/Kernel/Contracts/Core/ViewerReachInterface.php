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

use OCA\OpenRegister\Service\Rbac\ReachedView;
use OCA\OpenRegister\Service\Rbac\ViewerReach;

/**
 * What a caller outside Core asks about the reach of a view (core.md section 3.2).
 *
 * Implemented by Service/Rbac/ViewerReachResolver with its own methods.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ViewerReachInterface {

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
	 * An object answer for a caller who is not signed in: rows lose their withheld `@self` fields.
	 *
	 * @param mixed $data The answer the controller produced.
	 *
	 * @return mixed The same answer, redacted for an anonymous reader.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function redact(mixed $data): mixed;

	/**
	 * A register or schema answer for a caller who is not signed in: rows lose owner and authorization.
	 *
	 * @param mixed $data The answer the controller produced.
	 *
	 * @return mixed The same answer, redacted for an anonymous reader.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function redactConfiguration(mixed $data): mixed;

	/**
	 * The access a caller holds on one view: owner, edit or read, or null when it does not reach them.
	 *
	 * @param array<string, mixed> $view  The serialised view.
	 * @param ViewerReach          $reach The caller's reach.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function accessOf(array $view, ViewerReach $reach): ?string;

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

	/**
	 * Findings for a share list about to be written, against the users and groups that exist.
	 *
	 * @param mixed $sharedWith The declared share list.
	 *
	 * @return array<int, array{code: string, message: string}> Empty when the list may be stored.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function shareFindings(mixed $sharedWith): array;
}//end interface
