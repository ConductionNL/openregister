<?php

/**
 * Who is asking, and what the views they can see grant them.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/saved-search-views/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Exception\ViewAlertRecipientException;
use OCA\OpenRegister\Kernel\Contracts\Core\ReachedView;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReach;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReachInterface;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the caller's reach over views, and answers what one view grants them.
 *
 * WHY THIS IS NOT IN THE CONTROLLER. `ViewsController` asked the same two
 * questions from eleven places: who is signed in, and how far do they reach.
 * The first was eight copies of the same five lines, and a copy is a place
 * the next reader has to check separately. The second needed an
 * `IGroupManager`, an `IUserSession` and a `ViewShareResolver` in a class
 * whose job is to render JSON.
 *
 * Keeping the authorization question in one object also means there is one
 * place to read when the answer is wrong, and one place a test can drive
 * without standing up a controller.
 *
 * @spec openspec/specs/saved-search-views/spec.md
 */
class ViewerReachResolver implements ViewerReachResolverInterface, ViewerReachCheckInterface, ViewerReachInterface {

	/**
	 * The stateless resolver that reads a view's own share block, made on first use.
	 *
	 * @var ViewShareResolver|null
	 */
	private ?ViewShareResolver $shares = null;

	/**
	 * Who an alert may name, built on first use.
	 *
	 * @var AlertRecipientReach|null
	 */
	private ?AlertRecipientReach $recipients = null;

	/**
	 * Constructor.
	 *
	 * @param CallerContext              $caller      Who is signed in, their groups, and whether they administer the instance.
	 * @param LoggerInterface            $logger      Where an unreadable membership is noted.
	 * @param IUserManager|null          $userManager Which users exist, for user shares; without it no user share is accepted.
	 * @param AnonymousEnvelopeInterface $envelope    Redacts an answer for a caller who is not signed in.
	 */
	public function __construct(
		private readonly CallerContext $caller,
		private readonly LoggerInterface $logger,
		private readonly ?IUserManager $userManager=null,
		private readonly AnonymousEnvelopeInterface $envelope=new AnonymousEnvelope(),
	) {
	}//end __construct()

	/**
	 * The resolver that reads a view's own share block.
	 *
	 * @return ViewShareResolver The resolver.
	 */
	private function shares(): ViewShareResolver {
		return $this->shares ??= new ViewShareResolver();
	}//end shares()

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
	public function shareFindings(mixed $sharedWith): array {
		return $this->shares()->validateShares(
			sharedWith: $sharedWith,
			lookup: new ShareTargetLookup(
				groupExists: fn (string $gid): bool => $this->caller->groupManager->groupExists($gid),
				userExists: fn (string $uid): bool => $this->userManager?->userExists($uid) === true
			)
		);
	}//end shareFindings()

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
	public function currentUid(): string {
		$user = $this->caller->userSession->getUser();
		if ($user === null) {
			return '';
		}

		return $user->getUID();
	}//end currentUid()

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
	public function reachOf(string $userId): ViewerReach {
		$groups = [];
		$isAdmin = false;

		try {
			$isAdmin = ($this->caller->groupManager->isAdmin($userId) === true);
			$user = $this->caller->userSession->getUser();
			if ($user !== null) {
				$groups = $this->caller->groupManager->getUserGroupIds($user);
			}
		} catch (Throwable $e) {
			$this->logger->warning(
				'[ViewerReachResolver] Could not read the caller\'s groups; treating them as holding none: '
				. $e->getMessage()
			);

			return new ViewerReach(userId: $userId, groups: [], isAdmin: false);
		}

		return new ViewerReach(userId: $userId, groups: $groups, isAdmin: $isAdmin);
	}//end reachOf()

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
	public function reaches(array $view, ViewerReach $reach): bool {
		if ($reach->isAdmin === true) {
			return true;
		}

		return $this->shares()->accessOf(view: $view, reach: $reach) !== null;
	}//end reaches()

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
	public function accessOf(array $view, ViewerReach $reach): ?string {
		return $this->shares()->accessOf(view: $view, reach: $reach);
	}//end accessOf()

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
	public function refusedFields(ReachedView $reached, array $update): array {
		// An owner or an administrator may change everything: no difference
		// to compute.
		if ($this->shares()->mayAdministerAs(view: $reached->view, reach: $reached->reach) === true) {
			return [];
		}

		$access = $this->shares()->accessOf(view: $reached->view, reach: $reached->reach);

		return $this->shares()->refusedFields(
			update: $this->shares()->changedFields(update: $update, view: $reached->view),
			access: ($access ?? '')
		);
	}//end refusedFields()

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
	public function assertMayNameRecipients(ReachedView $reached, array $data): void {
		$refused = $this->alertRecipients()->refusedOnSave(reached: $reached, data: $data);
		if ($refused !== []) {
			throw new ViewAlertRecipientException(recipients: $refused);
		}
	}//end assertMayNameRecipients()

	/**
	 * Whether a recipient reads a view.
	 *
	 * @param array<string, mixed> $view      The view as stored or as it would be saved.
	 * @param string               $recipient A group id, or `user:<uid>`.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	#[\Override]
	public function recipientReads(array $view, string $recipient): bool {
		return $this->alertRecipients()->recipientReads(view: $view, recipient: $recipient);
	}//end recipientReads()

	/**
	 * The rules on who an alert may name, for this resolver's caller context.
	 *
	 * @return AlertRecipientReach
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function alertRecipients(): AlertRecipientReach {
		return $this->recipients ??= new AlertRecipientReach(caller: $this->caller, logger: $this->logger);
	}//end alertRecipients()

	/**
	 * An object answer for an anonymous reader, as the envelope redacts it.
	 *
	 * @param mixed $data The answer.
	 *
	 * @return mixed The redacted answer.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	#[\Override]
	public function redact(mixed $data): mixed {
		return $this->envelope->redact(data: $data);
	}//end redact()

	/**
	 * A register or schema answer for an anonymous reader, as the envelope redacts it.
	 *
	 * @param mixed $data The answer.
	 *
	 * @return mixed The redacted answer.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	#[\Override]
	public function redactConfiguration(mixed $data): mixed {
		return $this->envelope->redactConfiguration(data: $data);
	}//end redactConfiguration()
}//end class
