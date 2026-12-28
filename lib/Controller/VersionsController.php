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

use OCA\OpenRegister\Controller\Support\DraftTarget;
use OCA\OpenRegister\Controller\Support\VersionsActions;
use OCA\OpenRegister\Controller\Support\VersionsControllerServices;
use OCA\OpenRegister\Controller\Support\VersionsObjectLookup;
use OCA\OpenRegister\Controller\Support\VersionsPromotion;
use OCA\OpenRegister\Controller\Support\VersionsTarget;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Object\VersionPair;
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
	 * The draft and preview actions.
	 *
	 * @var VersionsActions
	 */
	private readonly VersionsActions $actions;

	/**
	 * Promotion of a draft to the published object.
	 *
	 * @var VersionsPromotion
	 */
	private readonly VersionsPromotion $promotion;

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
		$this->actions   = new VersionsActions(request: $request, services: $services);
		$this->promotion = new VersionsPromotion(services: $services, lookup: $lookup);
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
		return $this->withObject(route: [$register, $schema, $id], action: $this->actions->drafts->visible(...));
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
		return $this->withObject(route: [$register, $schema, $id], action: $this->actions->drafts->create(...));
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
			action: fn (DraftTarget $found): JSONResponse => $this->actions->drafts->show(found: $found, key: $key)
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
		return $this->withDraft(route: [$register, $schema, $id, $key], action: $this->actions->drafts->update(...));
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
		return $this->withDraft(route: [$register, $schema, $id, $key], action: $this->actions->drafts->discard(...));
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
		return $this->withDraft(
			route: [$register, $schema, $id, $key],
			action: fn (DraftTarget $found): JSONResponse => $this->promoteDraft(found: $found)
		);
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
		return $this->withDraft(route: [$register, $schema, $id, $key], action: $this->actions->preview->preview(...));
	}//end preview()

	/**
	 * The field-level diff between two versions: `from` and `to` name each as `main`, a
	 * semantic version, an audit trail id or a draft key; `includeUnchanged=true` adds
	 * the unchanged fields marked `changed: false`.
	 *
	 * The register, schema and object id come from the route through the request.
	 *
	 * @return JSONResponse 200 with the fields by name; 404 for a version the caller does not have.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-the-system-must-support-version-comparison-with-visual-diffs
	 */
	#[NoAdminRequired]
	public function diff(): JSONResponse {
		$route = [(string) $this->request->getParam('register'), (string) $this->request->getParam('schema'), (string) $this->request->getParam('id')];

		return $this->withObject(route: $route, action: $this->compared(...));
	}//end diff()

	/**
	 * The diff the request asks for on a readable object.
	 *
	 * @param VersionsTarget $target The object and the caller.
	 *
	 * @return JSONResponse
	 */
	private function compared(VersionsTarget $target): JSONResponse {
		$pair = new VersionPair(from: (string) $this->request->getParam('from', 'main'), to: (string) $this->request->getParam('to', 'main'));
		if (filter_var($this->request->getParam('includeUnchanged', false), FILTER_VALIDATE_BOOLEAN) === true) {
			return self::diffAnswer(diff: $this->services->reads->comparison->allFields(access: $target->access(), pair: $pair));
		}

		return self::diffAnswer(diff: $this->services->reads->comparison->changes(access: $target->access(), pair: $pair));
	}//end compared()

	/**
	 * A diff as the answer, or 404 when either version is missing.
	 *
	 * @param array<string, array<string, mixed>>|null $diff The fields by name, or null.
	 *
	 * @return JSONResponse
	 */
	private static function diffAnswer(?array $diff): JSONResponse {
		if ($diff === null) {
			return self::error(message: 'This version does not exist.', status: Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse($diff);
	}//end diffAnswer()

	/**
	 * Promote the draft, `force` from the request.
	 *
	 * @param DraftTarget $found The draft and its object.
	 *
	 * @return JSONResponse
	 */
	private function promoteDraft(DraftTarget $found): JSONResponse {
		$force = filter_var($this->request->getParam('force', false), FILTER_VALIDATE_BOOLEAN);

		return $this->promotion->promote(found: $found, force: $force);
	}//end promoteDraft()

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
		$caller = $this->lookup->callerUid();
		if ($caller === null) {
			return self::error(message: 'Please sign in.', status: Http::STATUS_UNAUTHORIZED);
		}

		$target = $this->lookup->target(route: $route, caller: $caller);
		if ($target === null) {
			return self::error(message: 'This object does not exist.', status: Http::STATUS_NOT_FOUND);
		}

		return $action($target);
	}//end withObject()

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
