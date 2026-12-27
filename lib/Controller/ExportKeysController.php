<?php

/**
 * ExportKeysController — administrators list, create, rotate and delete export keys.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-export-keys-are-kept-in-the-credential-broker
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\ExportKeysAccessServices;
use OCA\OpenRegister\Controller\Support\ExportKeysServices;
use OCA\OpenRegister\Service\Exchange\ExportKeyCreated;
use OCA\OpenRegister\Service\Exchange\ExportKeyException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * The "Export keys" section of the Open Register admin settings (task 4.1).
 *
 * Every route is admin-only: the routes carry no `NoAdminRequired`, and the
 * body checks the administrator again so nothing is read or written for
 * anyone else. The organisation is the caller's active organisation. A key
 * is rotated or deleted only when it is in that organisation's own list, so
 * another organisation's key answers the same 404 as a key that does not
 * exist; the broker's organisation guard still runs on every key read behind
 * {@see ExportKeyService}. The recovery string is in the answer to create and
 * rotate only, with `Cache-Control: no-store`, and never in the list.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-export-keys-are-kept-in-the-credential-broker
 */
class ExportKeysController extends Controller {

	/**
	 * The 403 message for a caller who is not an administrator.
	 *
	 * @var string
	 */
	private const ADMIN_ONLY = 'Only administrators may manage export keys.';

	/**
	 * The 409 message when the caller has no active organisation.
	 *
	 * @var string
	 */
	private const NO_ORGANISATION = 'Choose an active organisation first: export keys belong to an organisation.';

	/**
	 * Constructor.
	 *
	 * @param string                   $appName  The app name.
	 * @param IRequest                 $request  The request.
	 * @param ExportKeysAccessServices $access   The caller, whether they administer, and their organisation.
	 * @param ExportKeysServices       $services Creates, rotates, deletes and lists keys; logs a failure.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly ExportKeysAccessServices $access,
		private readonly ExportKeysServices $services,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The active organisation's export keys, by fingerprint and creation date.
	 *
	 * @return JSONResponse `{results: [{id, fingerprint, createdAt}], organisation}`
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-export-keys-are-kept-in-the-credential-broker
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The guard passes the uid to every action; listing keys needs only the organisation.
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function index(): JSONResponse {
		return $this->guarded(
			action: fn (string $uid, string $organisation): JSONResponse => new JSONResponse(
				['results' => $this->services->directory->list(organisation: $organisation), 'organisation' => $organisation]
			)
		);
	}//end index()

	/**
	 * Create an export key; the answer carries its recovery string, once.
	 *
	 * @return JSONResponse 201 `{id, fingerprint, recovery}`
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-export-keys-are-kept-in-the-credential-broker
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function create(): JSONResponse {
		return $this->guarded(
			action: fn (string $uid, string $organisation): JSONResponse => $this->shownOnce(
				created: $this->services->exportKeys->create(organisation: $organisation, owner: $uid),
				previousId: null
			)
		);
	}//end create()

	/**
	 * Rotate an export key: a new key for new sets, the old one kept for old sets.
	 *
	 * @param string $id The key being rotated out.
	 *
	 * @return JSONResponse 201 `{id, fingerprint, recovery, previousId}`
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-export-keys-are-kept-in-the-credential-broker
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function rotate(string $id): JSONResponse {
		return $this->guarded(
			action: fn (string $uid, string $organisation): JSONResponse => $this->shownOnce(
				created: $this->services->exportKeys->rotate(previousKeyId: $id, organisation: $organisation, owner: $uid),
				previousId: $id
			),
			keyId: $id
		);
	}//end rotate()

	/**
	 * Delete an export key; a set encrypted with it can no longer be opened here.
	 *
	 * @param string $id The key's credential UUID.
	 *
	 * @return JSONResponse `{id, removed}`, or 500 when the key could only be partly removed.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-export-keys-are-kept-in-the-credential-broker
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function destroy(string $id): JSONResponse {
		return $this->guarded(
			action: function (string $uid, string $organisation) use ($id): JSONResponse {
				$removed = $this->services->exportKeys->delete(keyId: $id, organisation: $organisation, owner: $uid);
				$status  = Http::STATUS_OK;
				if ($removed === false) {
					$status = Http::STATUS_INTERNAL_SERVER_ERROR;
				}

				return new JSONResponse(['id' => $id, 'removed' => $removed], $status);
			},
			keyId: $id
		);
	}//end destroy()

	/**
	 * Run an action for an administrator with an active organisation, mapping refusals to status codes.
	 *
	 * @param callable(string, string): JSONResponse $action Receives the user id and the organisation UUID.
	 * @param string|null                            $keyId  The key the action works on, which must be the organisation's own.
	 *
	 * @return JSONResponse The action's answer, or 401/403/404/409/500.
	 */
	private function guarded(callable $action, ?string $keyId=null): JSONResponse {
		$caller = $this->callerOrRefusal();
		if ($caller instanceof JSONResponse) {
			return $caller;
		}

		[$uid, $organisation] = $caller;

		try {
			return $this->foreignKeyRefusal(keyId: $keyId, organisation: $organisation) ?? $action($uid, $organisation);
		} catch (ExportKeyException $e) {
			return $this->noSuchKey();
		} catch (Throwable $e) {
			return $this->failed(failure: $e);
		}
	}//end guarded()

	/**
	 * The 404 for a key that is not the organisation's own, or null when there is no key or it is.
	 *
	 * @param string|null $keyId        The key the action works on.
	 * @param string      $organisation The caller's organisation UUID.
	 *
	 * @return JSONResponse|null
	 */
	private function foreignKeyRefusal(?string $keyId, string $organisation): ?JSONResponse {
		if ($keyId !== null && $this->isOwnKey(keyId: $keyId, organisation: $organisation) === false) {
			return $this->noSuchKey();
		}

		return null;
	}//end foreignKeyRefusal()

	/**
	 * Log a failed export key action by its class only, and answer 500 without the detail.
	 *
	 * @param Throwable $failure What the action threw.
	 *
	 * @return JSONResponse
	 */
	private function failed(Throwable $failure): JSONResponse {
		$this->services->logger->error('[ExportKeysController] an export key action failed', ['reason' => $failure::class]);

		return new JSONResponse(['message' => 'The export key action failed.'], Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end failed()

	/**
	 * The signed-in admin's user id and active organisation, or the refusal.
	 *
	 * @return JSONResponse|array{0: string, 1: string} The refusal (401, 403 or 409), or [user id, organisation].
	 */
	private function callerOrRefusal(): JSONResponse|array {
		$uid = $this->access->userSession->getUser()?->getUID();
		if ($uid === null) {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->access->groups->isAdmin($uid) !== true) {
			return new JSONResponse(['message' => self::ADMIN_ONLY], Http::STATUS_FORBIDDEN);
		}

		$organisation = (string) ($this->access->organisation->activeOrganisationUuid() ?? '');
		if ($organisation === '') {
			return new JSONResponse(['message' => self::NO_ORGANISATION], Http::STATUS_CONFLICT);
		}

		return [$uid, $organisation];
	}//end callerOrRefusal()

	/**
	 * Whether a key is in the organisation's own list of export keys.
	 *
	 * @param string $keyId        The key's credential UUID.
	 * @param string $organisation The organisation UUID.
	 *
	 * @return bool True when the organisation holds the key.
	 */
	private function isOwnKey(string $keyId, string $organisation): bool {
		return in_array($keyId, array_column($this->services->directory->list(organisation: $organisation), 'id'), true);
	}//end isOwnKey()

	/**
	 * The answer for a key that does not exist or is not the organisation's.
	 *
	 * @return JSONResponse 404.
	 */
	private function noSuchKey(): JSONResponse {
		return new JSONResponse(['message' => 'No such export key.'], Http::STATUS_NOT_FOUND);
	}//end noSuchKey()

	/**
	 * The answer that shows a new key's recovery string, and must not be cached.
	 *
	 * @param ExportKeyCreated $created    The new key.
	 * @param string|null      $previousId The rotated-out key, for a rotation.
	 *
	 * @return JSONResponse 201 with the recovery string.
	 */
	private function shownOnce(ExportKeyCreated $created, ?string $previousId): JSONResponse {
		$body = ['id' => $created->keyId, 'fingerprint' => $created->fingerprint, 'recovery' => $created->recovery];
		if ($previousId !== null) {
			$body['previousId'] = $previousId;
		}

		$response = new JSONResponse($body, Http::STATUS_CREATED);
		$response->addHeader('Cache-Control', 'no-store');

		return $response;
	}//end shownOnce()
}//end class
