<?php

/**
 * Who a view's alert may name.
 *
 * The recipients a save may not add or leave on a view's alert, and whether a
 * recipient (a group, or `user:<uid>`) reads a view. Split out of
 * {@see ViewerReachResolver}, which keeps the caller's own reach.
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

use OCA\OpenRegister\Kernel\Contracts\Core\ReachedView;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReach;
use OCA\OpenRegister\Service\View\ViewAlert;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Who a view's alert may name, judged against the view's shares.
 */
final class AlertRecipientReach {

	/**
	 * Reads a view's shares and the access they grant, built on first use.
	 *
	 * @var ViewShareResolver|null
	 */
	private ?ViewShareResolver $shares = null;

	/**
	 * Constructor.
	 *
	 * @param CallerContext   $caller The group manager a recipient's groups and admin status are read from.
	 * @param LoggerInterface $logger Logs a recipient whose groups cannot be read.
	 */
	public function __construct(
		private readonly CallerContext $caller,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The share resolver, built on first use.
	 *
	 * @return ViewShareResolver
	 */
	private function shares(): ViewShareResolver {
		return $this->shares ??= new ViewShareResolver();
	}//end shares()

	/**
	 * The recipients a save may not leave on the view's alert.
	 *
	 * @param ReachedView          $reached The stored view and the caller's reach.
	 * @param array<string, mixed> $data    The request body.
	 *
	 * @return array<int, string> The refused recipients.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function refusedOnSave(ReachedView $reached, array $data): array {
		$view     = $reached->view;
		$previous = array_values(array_filter((array)($view['alert']['recipients'] ?? []), 'is_string'));
		$saved    = array_merge($view, array_intersect_key($data, ['isPublic' => true, 'sharedWith' => true]));
		$refused  = $this->refusedRecipients(
			reached: new ReachedView(view: $saved, reach: $reached->reach),
			change: new AlertRecipientChange(alert: ViewAlert::declaredIn(body: $data), previous: $previous)
		);

		$refused = array_merge($refused, $this->narrowedOut(stored: $view, saved: $saved));

		return array_values(array_unique($refused));
	}//end refusedOnSave()

	/**
	 * The stored recipients who read the view as stored but would not read it as saved.
	 *
	 * 🔴 A SAVE THAT NARROWS REACH RE-JUDGES THE RECIPIENTS ALREADY STORED.
	 * Stored recipients are exempt from the "may this caller add them" test,
	 * and an update with no `alert` key declares none, so un-publishing a
	 * view or removing a share left a recipient who could no longer read it.
	 * Such a recipient is refused, so the owner removes them in the same request
	 * rather than leaving them on an alert about a view they cannot open.
	 *
	 * @param array<string, mixed> $stored The view as stored.
	 * @param array<string, mixed> $saved  The view as it would be saved.
	 *
	 * @return array<int, string> The stored recipients the save drops out of reach.
	 */
	private function narrowedOut(array $stored, array $saved): array {
		$dropped = [];
		foreach (array_values(array_filter((array)($stored['alert']['recipients'] ?? []), 'is_string')) as $recipient) {
			if ($this->recipientReads(view: $stored, recipient: $recipient) === true
				&& $this->recipientReads(view: $saved, recipient: $recipient) === false
			) {
				$dropped[] = $recipient;
			}
		}

		return $dropped;
	}//end narrowedOut()

	/**
	 * The alert recipients this caller may not add to one view.
	 *
	 * An alert tells its recipients the view's name and count, so a recipient
	 * must be someone the view already reaches. The owner and an administrator
	 * may add any user or group the view reaches; a write member may add only
	 * themselves. Recipients already on the stored alert are not judged again,
	 * so a member can change the threshold of an alert the owner set up.
	 *
	 * @param ReachedView          $reached The view as it will be saved (owner, isPublic, sharedWith) and the caller's reach.
	 * @param AlertRecipientChange $change  The declared alert (null when the body carries none) and the recipients on the stored alert.
	 *
	 * @return array<int, string> The refused recipients, empty when the alert may be saved.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function refusedRecipients(ReachedView $reached, AlertRecipientChange $change): array {
		$declared = ($change->alert['recipients'] ?? []);
		if (is_array($declared) === false) {
			return [];
		}

		$refused = $this->refusedAmong(recipients: self::newRecipients(declared: $declared, previous: $change->previous), reached: $reached);

		return array_values(array_unique($refused));
	}//end refusedRecipients()

	/**
	 * The declared recipients that are strings and not already on the stored alert, in order.
	 *
	 * @param array<int, mixed>  $declared The declared recipients.
	 * @param array<int, string> $previous The recipients on the stored alert.
	 *
	 * @return array<int, string> The recipients to judge.
	 */
	private static function newRecipients(array $declared, array $previous): array {
		$new = [];
		foreach ($declared as $recipient) {
			if (is_string($recipient) === true && in_array($recipient, $previous, true) === false) {
				$new[] = $recipient;
			}
		}

		return $new;
	}//end newRecipients()

	/**
	 * The recipients this caller may not add: for the owner or an administrator those the view
	 * does not reach, for anyone else everybody but themselves.
	 *
	 * @param array<int, string> $recipients The recipients to judge.
	 * @param ReachedView        $reached    The view as it will be saved and the caller's reach.
	 *
	 * @return array<int, string> The refused recipients.
	 */
	private function refusedAmong(array $recipients, ReachedView $reached): array {
		if ($this->shares()->mayAdministerAs(view: $reached->view, reach: $reached->reach) === true) {
			return array_filter(
				$recipients,
				fn (string $recipient): bool => $this->recipientReads(view: $reached->view, recipient: $recipient) === false
			);
		}

		$self = ViewAlert::USER_PREFIX.$reached->reach->userId;

		return array_filter($recipients, static fn (string $recipient): bool => $recipient !== $self);
	}//end refusedAmong()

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
	public function recipientReads(array $view, string $recipient): bool {
		if (str_starts_with($recipient, ViewAlert::USER_PREFIX) === false) {
			// A group reads the view when the view is shared with it or public.
			return $this->shares()->accessOf(view: $view, reach: new ViewerReach(userId: '', groups: [$recipient], isAdmin: false)) !== null;
		}

		$uid = substr($recipient, strlen(ViewAlert::USER_PREFIX));
		if ($uid === '') {
			return false;
		}

		return $this->userReads(view: $view, uid: $uid);
	}//end recipientReads()

	/**
	 * Whether one user may read the view: an administrator always, anyone else through the view's shares.
	 *
	 * A membership that cannot be read refuses the user.
	 *
	 * @param array<string, mixed> $view The view.
	 * @param string               $uid  The user.
	 *
	 * @return bool True when the view reaches the user.
	 */
	private function userReads(array $view, string $uid): bool {
		try {
			if ($this->caller->groupManager->isAdmin($uid) === true) {
				return true;
			}

			$groups = $this->shareGroupsOf(view: $view, uid: $uid);
		} catch (Throwable $e) {
			$this->logger->warning(
				'[ViewerReachResolver] Could not read the groups of alert recipient {uid}; refusing it: {error}',
				['uid' => $uid, 'error' => $e->getMessage()]
			);

			return false;
		}

		return $this->shares()->accessOf(view: $view, reach: new ViewerReach(userId: $uid, groups: $groups, isAdmin: false)) !== null;
	}//end userReads()

	/**
	 * The view's share groups the user is a member of.
	 *
	 * @param array<string, mixed> $view The view.
	 * @param string               $uid  The user.
	 *
	 * @return array<int, string> The group ids.
	 *
	 * @throws Throwable When a membership cannot be read.
	 */
	private function shareGroupsOf(array $view, string $uid): array {
		return array_values(
			array_filter(
				$this->shares()->shareGroups(view: $view),
				fn (string $gid): bool => $this->caller->groupManager->isInGroup($uid, $gid) === true
			)
		);
	}//end shareGroupsOf()
}//end class
