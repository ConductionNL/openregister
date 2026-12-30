<?php

/**
 * Decides whether a caller may publish a subject at a link.
 *
 * THIS IS THE WHOLE ACCESS DECISION, AND IT IS TAKEN ONCE. Every read through
 * a link afterwards runs with the group rules off, because a holder with no
 * account gives the rules nothing to judge. So minting is the only moment
 * anybody asks whether this subject may leave the building, and a mint that
 * skipped the question would let any signed-in user publish any record by
 * naming its uuid. The link would then keep serving that record correctly, for
 * as long as it lived, and nothing downstream would look wrong.
 *
 * That is why this is its own class and not a method on the reader. The reader
 * serves with the rules OFF; this decides with the rules ON, as the person
 * minting. Putting both in one place invites one flag to be copied from the
 * wrong neighbour.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sharing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/public-access-links/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sharing;

use Closure;
use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\AccessLinkMintGuardInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\ViewInterface;
use Throwable;

/**
 * The mint-time authorization check.
 *
 * @spec openspec/specs/public-access-links/spec.md#requirement-a-publication-link-opens-one-object-view-or-file-as-its-own-principal-req-abl-001
 */
class AccessLinkMintGuard implements AccessLinkMintGuardInterface {

	/**
	 * Reads which object a subject names; stateless, so it is built in place.
	 *
	 * @var AccessLinkSubject
	 */
	private readonly AccessLinkSubject $subjects;

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects The object read path, asked with the rules on.
	 * @param AccessLinkViewReaders $viewReaders Resolves a view, and the registers and schemas it names, under the caller's own rules.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly AccessLinkViewReaders $viewReaders,
	) {
		$this->subjects = new AccessLinkSubject();
	}//end __construct()

	/**
	 * Whether the calling principal may publish this subject at a link.
	 *
	 * The flags are `true` on purpose and are the point of the method: the
	 * subject is fetched exactly as the caller would fetch it themselves, so a
	 * record they cannot read is a record they cannot publish.
	 *
	 * @param string $subjectType `object`, `view` or `file`.
	 * @param string $subjectId The subject the caller wants to publish.
	 *
	 * @return bool True when the caller may mint a link over it.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-publication-link-opens-one-object-view-or-file-as-its-own-principal-req-abl-001
	 */
	#[\Override]
	public function mayMint(string $subjectType, string $subjectId): bool {
		if (trim($subjectId) === '') {
			return false;
		}

		// A draft preview link is minted only through the draft's own preview
		// route, which asks who may see the draft; this general route refuses it.
		if ($subjectType === AccessLink::SUBJECT_OBJECT_DRAFT) {
			return false;
		}

		if ($subjectType === AccessLink::SUBJECT_VIEW) {
			return $this->mayPublishView(viewId: trim($subjectId));
		}

		$uuid = $this->subjects->objectUuid(subjectType: $subjectType, subjectId: $subjectId);
		if ($uuid === null) {
			return false;
		}

		return $this->mayReadObject(uuid: $uuid);
	}//end mayMint()

	/**
	 * Whether the caller may read one object under the ordinary rules.
	 *
	 * @param string $uuid The object uuid.
	 *
	 * @return bool True when the object answers this caller and is not in the trash.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-publication-link-opens-one-object-view-or-file-as-its-own-principal-req-abl-001
	 */
	private function mayReadObject(string $uuid): bool {
		try {
			$object = $this->objects->find(
				id: $uuid,
				options: new ObjectFindOptions(render: false, audit: false),
				_rbac: true,
				_multitenancy: true
			);
		} catch (Throwable $denied) {
			unset($denied);
			return false;
		}

		return ($object instanceof ObjectEntity === true && $object->isSoftDeleted() === false);
	}//end mayReadObject()

	/**
	 * Whether the caller may publish one saved view.
	 *
	 * A view that refuses to list for this caller is a view this caller may not
	 * publish.
	 *
	 * @param string $viewId The view uuid.
	 *
	 * @return bool True when the view answers this caller.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-publication-link-opens-one-object-view-or-file-as-its-own-principal-req-abl-001
	 */
	private function mayPublishView(string $viewId): bool {
		// ASK THE VIEW, NOT A SEARCH THAT MENTIONS IT.
		//
		// This used to run `searchObjects(..., _rbac: true, _multitenancy: true,
		// views: [$viewId])` and accept any array as proof. It proved nothing:
		// `applyViewsToQuery()` SKIPS a view it cannot resolve — logging a
		// warning and leaving the query unfiltered — so a view belonging to
		// another organisation produced a perfectly ordinary, still-RBAC'd
		// search, an array came back, and the guard said yes. A caller in one
		// organisation could mint a publication link over another's view.
		//
		// That tolerance is deliberate elsewhere and stays, which is exactly
		// why this guard must not lean on it. Resolving the view directly under
		// the caller's OWN rules — RBAC and multitenancy both left at their
		// defaults — asks the question this method's name claims to ask, and a
		// refusal is a refusal rather than a quietly widened search.
		try {
			// Flags stated rather than defaulted. They ARE the property this guard
			// exists to hold - resolving the view exempt is precisely what it must
			// not do - and a test cannot pin an argument that was never passed.
			$view = $this->viewReaders->views->find($viewId, _rbac: true, _multitenancy: true);
		} catch (Throwable $denied) {
			unset($denied);
			return false;
		}

		// THE VIEW MUST REACH THE CALLER, AS IT MUST TO BE READ. Resolving it
		// under RBAC and multitenancy keeps other organisations out, but inside
		// one organisation a private view of somebody else still resolved, so a
		// caller who is answered 404 on the view itself could publish it and
		// list its links. The views endpoint's own rule decides: owned, shared
		// with one of the caller's groups, public, or an administrator.
		if ($this->viewReaches(view: $view) === false) {
			return false;
		}

		return $this->mayReadEverythingTheViewNames(viewQuery: $view->getQuery());
	}//end mayPublishView()

	/**
	 * Whether the view reaches the caller under the views endpoint's read rule.
	 *
	 * A failed check is a refusal. Without a reach check (a construction that
	 * does not pass one) the resolved view stands, as before.
	 *
	 * @param ViewInterface $view The resolved view.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-whoever-may-publish-a-subject-sees-and-revokes-every-link-on-it-req-abl-005
	 */
	private function viewReaches(ViewInterface $view): bool {
		$reach = $this->viewReaders->reach;
		if ($reach === null) {
			return true;
		}

		try {
			$uid = $reach->currentUid();

			return $uid !== '' && $reach->reaches(view: $view->jsonSerialize(), reach: $reach->reachOf(userId: $uid));
		} catch (Throwable $failed) {
			unset($failed);
			return false;
		}
	}//end viewReaches()

	/**
	 * Whether the caller may read every register and schema the view's query names.
	 *
	 * Resolving the view row proves the caller may see the VIEW. It says nothing
	 * about what the view points at, and a view's stored query is caller-supplied:
	 * `POST /api/views` is `#[NoAdminRequired]` and copies `configuration.registers`
	 * and `configuration.schemas` into the stored query verbatim, with no check
	 * against the caller's organisation. So a view you legitimately own, in your
	 * own organisation, may name another organisation's register ids.
	 *
	 * That is harmless only for as long as those ids fail to reach the query. They
	 * now do - the array bound no longer collapses in MagicMapper - and a link mints
	 * a reader that runs with RBAC and multitenancy OFF. Register and schema ids are
	 * auto-increment integers, so an unchecked view is an enumerable cross-tenant
	 * read from an ordinary account. The two fixes belong in the same change.
	 *
	 * Resolved at the caller's own defaults: `_rbac` and `_multitenancy` both true.
	 *
	 * @param array<string, mixed>|null $viewQuery The view's stored query.
	 *
	 * @return bool True when every register and schema it names answers this caller.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-publication-link-opens-one-object-view-or-file-as-its-own-principal-req-abl-001
	 */
	private function mayReadEverythingTheViewNames(?array $viewQuery): bool {
		if ($viewQuery === null) {
			return true;
		}

		$catalog = $this->viewReaders->catalog;
		return $this->readsEach(ids: ($viewQuery['registers'] ?? []), find: static fn (mixed $id): mixed => $catalog->registers()->find($id)) === true
			&& $this->readsEach(ids: ($viewQuery['schemas'] ?? []), find: static fn (mixed $id): mixed => $catalog->schemas()->find($id)) === true;
	}//end mayReadEverythingTheViewNames()

	/**
	 * Whether every id in a list can be looked up by this caller.
	 *
	 * @param mixed   $ids  The ids, ignored when not a list.
	 * @param Closure $find Looks one id up; throws when this caller may not read it.
	 *
	 * @return bool True when every lookup succeeds.
	 */
	private function readsEach(mixed $ids, Closure $find): bool {
		if (is_array($ids) === false) {
			return true;
		}

		foreach ($ids as $id) {
			try {
				$find($id);
			} catch (Throwable $denied) {
				unset($denied);
				return false;
			}
		}

		return true;
	}//end readsEach()
}//end class
