<?php

/**
 * Versions Controller: named drafts of an object.
 *
 * Create, list, read, update and discard the named drafts of one object under
 * `/api/objects/{register}/{schema}/{id}/versions` (records-draft-versions
 * task 2.2). A draft is a delta beside the published object; reading one
 * answers the object with the delta applied. Every decision about who may see
 * or change a draft is DraftService's.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\DraftPreviewLink;
use OCA\OpenRegister\Controller\Support\DraftPromotion;
use OCA\OpenRegister\Controller\Support\DraftTarget;
use OCA\OpenRegister\Controller\Support\VersionsControllerServices;
use OCA\OpenRegister\Controller\Support\VersionsObjectLookup;
use OCA\OpenRegister\Controller\Support\VersionsTarget;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Object\NewDraft;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The versions endpoints. A record the caller may not read, and a draft the
 * caller may not see, both answer 404, so the routes cannot be used to probe
 * which ids or keys exist.
 *
 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
 */
class VersionsController extends Controller {

	/**
	 * Promotes a draft and answers every way that can end.
	 *
	 * @var DraftPromotion
	 */
	private readonly DraftPromotion $promotion;

	/**
	 * Mints a draft's preview link.
	 *
	 * @var DraftPreviewLink
	 */
	private readonly DraftPreviewLink $previewLink;

	/**
	 * Constructor.
	 *
	 * @param IRequest                   $request  The request.
	 * @param VersionsObjectLookup       $lookup   Finds the caller and the object the route names.
	 * @param VersionsControllerServices $services Drafts, promotion and preview links.
	 */
	public function __construct(
		IRequest $request,
		private readonly VersionsObjectLookup $lookup,
		private readonly VersionsControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

		$this->promotion   = new DraftPromotion(promoter: $services->promoter, objects: $lookup->objects);
		$this->previewLink = new DraftPreviewLink(links: $services->links);
	}//end __construct()

	/**
	 * The drafts of an object the caller may see.
	 *
	 * @param string $register The register id or slug.
	 * @param string $schema   The schema id or slug.
	 * @param string $id       The object id.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
	 */
	#[NoAdminRequired]
	public function index(string $register, string $schema, string $id): JSONResponse {
		return $this->withObject(route: [$register, $schema, $id], action: $this->listDrafts(...));
	}//end index()

	/**
	 * Create a draft: `key`, optional `name`, and the changed fields in `object`.
	 *
	 * @param string $register The register id or slug.
	 * @param string $schema   The schema id or slug.
	 * @param string $id       The object id.
	 *
	 * @return JSONResponse 201 with the draft; 403 without the right to change the object; 422 for a bad or taken key.
	 *
	 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
	 */
	#[NoAdminRequired]
	public function create(string $register, string $schema, string $id): JSONResponse {
		return $this->withObject(route: [$register, $schema, $id], action: $this->createDraft(...));
	}//end create()

	/**
	 * The object as the draft would make it, marked with the draft key.
	 *
	 * @param string $register The register id or slug.
	 * @param string $schema   The schema id or slug.
	 * @param string $id       The object id.
	 * @param string $key      The draft key.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
	 */
	#[NoAdminRequired]
	public function show(string $register, string $schema, string $id, string $key): JSONResponse {
		return $this->withDraft(
			route: [$register, $schema, $id, $key],
			action: fn (DraftTarget $found): JSONResponse => $this->showDraft(found: $found, key: $key)
		);
	}//end show()

	/**
	 * Add changes to a draft; only the fields that differ from the published object are kept.
	 *
	 * @param string $register The register id or slug.
	 * @param string $schema   The schema id or slug.
	 * @param string $id       The object id.
	 * @param string $key      The draft key.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
	 */
	#[NoAdminRequired]
	public function update(string $register, string $schema, string $id, string $key): JSONResponse {
		return $this->withDraft(route: [$register, $schema, $id, $key], action: $this->updateDraft(...));
	}//end update()

	/**
	 * Discard a draft. The published object is not touched.
	 *
	 * @param string $register The register id or slug.
	 * @param string $schema   The schema id or slug.
	 * @param string $id       The object id.
	 * @param string $key      The draft key.
	 *
	 * @return JSONResponse 204.
	 *
	 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
	 */
	#[NoAdminRequired]
	public function destroy(string $register, string $schema, string $id, string $key): JSONResponse {
		return $this->withDraft(route: [$register, $schema, $id, $key], action: $this->discardDraft(...));
	}//end destroy()

	/**
	 * Promote a draft: it becomes the published object and is deleted.
	 *
	 * `force=true` promotes over conflicting changes and is for administrators only.
	 *
	 * @param string $register The register id or slug.
	 * @param string $schema   The schema id or slug.
	 * @param string $id       The object id.
	 * @param string $key      The draft key.
	 *
	 * @return JSONResponse 200 with the saved object; 403 without the right; 409 with the conflicting fields; 422 when the save refuses.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-must-be-promotable-to-published-version
	 */
	#[NoAdminRequired]
	public function promote(string $register, string $schema, string $id, string $key): JSONResponse {
		return $this->withDraft(route: [$register, $schema, $id, $key], action: $this->promoteDraft(...));
	}//end promote()

	/**
	 * Make a preview link for a draft: read-only, scoped to this draft, expiring (24 hours unless `expiresAt` says otherwise).
	 *
	 * The answer is the link, plus `previewUrl` filled from the schema's
	 * template when the schema declares one, else null.
	 *
	 * @param string $register The register id or slug.
	 * @param string $schema   The schema id or slug.
	 * @param string $id       The object id.
	 * @param string $key      The draft key.
	 *
	 * @return JSONResponse 201 with the link; 400 for an unusable expiry; 404 for a draft the caller may not see.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-a-draft-can-be-previewed-on-an-outside-site-through-an-expiring-link
	 */
	#[NoAdminRequired]
	public function preview(string $register, string $schema, string $id, string $key): JSONResponse {
		return $this->withDraft(route: [$register, $schema, $id, $key], action: $this->previewDraft(...));
	}//end preview()

	/**
	 * The drafts of the object the caller may see, as listed.
	 *
	 * @param VersionsTarget $target The object, schema and caller.
	 *
	 * @return JSONResponse
	 */
	private function listDrafts(VersionsTarget $target): JSONResponse {
		$results = [];
		foreach ($this->services->drafts->visibleDrafts(access: $target->access()) as $draft) {
			$results[] = $draft->summary();
		}

		return new JSONResponse(['results' => $results]);
	}//end listDrafts()

	/**
	 * Create a draft on the object from the request's key, name and changes.
	 *
	 * @param VersionsTarget $target The object, schema and caller.
	 *
	 * @return JSONResponse 201 with the draft; 403 without the right to change the object; 422 for a bad or taken key.
	 */
	private function createDraft(VersionsTarget $target): JSONResponse {
		if ($this->services->drafts->mayCreate(access: $target->access()) === false) {
			return self::error(message: 'Creating a draft needs the right to change this object.', status: Http::STATUS_FORBIDDEN);
		}

		try {
			$draft = $this->services->drafts->create(object: $target->object, new: $this->newDraft(actor: $target->caller));
		} catch (InvalidArgumentException $e) {
			return self::error(message: $e->getMessage(), status: Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		return new JSONResponse($draft->summary(), Http::STATUS_CREATED);
	}//end createDraft()

	/**
	 * The object with the draft applied, marked with the draft key the route names.
	 *
	 * @param DraftTarget $found The draft and its object.
	 * @param string      $key   The draft key from the route.
	 *
	 * @return JSONResponse
	 */
	private function showDraft(DraftTarget $found, string $key): JSONResponse {
		$object = $found->target->object;
		$self   = ['@self' => ['id' => (string)$object->getUuid(), '_version' => $key]];

		return new JSONResponse($this->services->drafts->merged(object: $object, draft: $found->draft) + $self);
	}//end showDraft()

	/**
	 * Save the request's changes into the draft.
	 *
	 * @param DraftTarget $found The draft and its object.
	 *
	 * @return JSONResponse
	 */
	private function updateDraft(DraftTarget $found): JSONResponse {
		$saved = $this->services->drafts->update(draft: $found->draft, access: $found->target->access(), changes: $this->changes());

		return new JSONResponse($saved->summary());
	}//end updateDraft()

	/**
	 * Discard the draft.
	 *
	 * @param DraftTarget $found The draft and its object.
	 *
	 * @return JSONResponse 204.
	 */
	private function discardDraft(DraftTarget $found): JSONResponse {
		$this->services->drafts->discard(draft: $found->draft, access: $found->target->access());

		return new JSONResponse(null, Http::STATUS_NO_CONTENT);
	}//end discardDraft()

	/**
	 * Promote the draft, `force` from the request.
	 *
	 * @param DraftTarget $found The draft and its object.
	 *
	 * @return JSONResponse 200 with the saved object; 403 without the right; 409 with the conflicting fields; 422 when the save refuses.
	 */
	private function promoteDraft(DraftTarget $found): JSONResponse {
		return $this->promotion->answer(found: $found, request: $this->request);
	}//end promoteDraft()

	/**
	 * Mint the draft's preview link and fill the schema's preview URL.
	 *
	 * @param DraftTarget $found The draft and its object.
	 *
	 * @return JSONResponse 201 with the link; 400 for an unusable expiry.
	 */
	private function previewDraft(DraftTarget $found): JSONResponse {
		return $this->previewLink->answer(found: $found, expiresAt: (string)$this->request->getParam('expiresAt', ''));
	}//end previewDraft()

	/**
	 * Run an action on a draft the caller may see; 404 otherwise.
	 *
	 * @param array{0: string, 1: string, 2: string, 3: string} $route  Register, schema, object id and draft key.
	 * @param callable(DraftTarget): JSONResponse                $action The action.
	 *
	 * @return JSONResponse
	 */
	private function withDraft(array $route, callable $action): JSONResponse {
		return $this->withObject(
			route: [$route[0], $route[1], $route[2]],
			action: function (VersionsTarget $target) use ($route, $action): JSONResponse {
				$draft = $this->services->drafts->find(access: $target->access(), key: $route[3]);
				if ($draft === null) {
					return self::error(message: 'This draft does not exist.', status: Http::STATUS_NOT_FOUND);
				}

				return $action(new DraftTarget(draft: $draft, target: $target));
			}
		);
	}//end withDraft()

	/**
	 * Run an action on an object the signed-in caller may read; 401 or 404 otherwise.
	 *
	 * @param array{0: string, 1: string, 2: string} $route  Register, schema and object id.
	 * @param callable(VersionsTarget): JSONResponse  $action The action.
	 *
	 * @return JSONResponse
	 */
	private function withObject(array $route, callable $action): JSONResponse {
		$user = $this->lookup->userSession->getUser();
		if ($user === null) {
			return self::error(message: 'Please sign in.', status: Http::STATUS_UNAUTHORIZED);
		}

		$target = $this->lookup->target(route: $route, caller: $user->getUID());
		if ($target === null) {
			return self::error(message: 'This object does not exist.', status: Http::STATUS_NOT_FOUND);
		}

		return $action($target);
	}//end withObject()

	/**
	 * The draft the request asks to create: its key, name and changed fields.
	 *
	 * @param string $actor The user making the draft.
	 *
	 * @return NewDraft
	 */
	private function newDraft(string $actor): NewDraft {
		return new NewDraft(
			key: (string)$this->request->getParam('key', ''),
			name: (string)$this->request->getParam('name', ''),
			changes: $this->changes(),
			actor: $actor
		);
	}//end newDraft()

	/**
	 * The changed fields the request carries in `object`.
	 *
	 * @return array<string, mixed>
	 */
	private function changes(): array {
		$changes = $this->request->getParam('object');
		if (is_array($changes) === false) {
			return [];
		}

		return $changes;
	}//end changes()

	/**
	 * An error answer.
	 *
	 * @param string $message The message.
	 * @param int    $status  The HTTP status.
	 *
	 * @return JSONResponse
	 */
	private static function error(string $message, int $status): JSONResponse {
		return new JSONResponse(['error' => $message], $status);
	}//end error()
}//end class
