<?php

/**
 * SchemaProvidersController — the schema providers users import from.
 *
 * Lists the providers (presets DON, GGM, schema.org plus custom ones) and
 * lets an administrator add, change and remove custom providers and turn a
 * preset on or off. The list is open to every signed-in user and shows them
 * enabled providers only; every write is admin-only by the Nextcloud
 * framework default. No response ever carries a credential, only hasSecret.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderStore;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * REST surface of the schema provider list.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
 */
class SchemaProvidersController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param string $appName The app name.
	 * @param IRequest $request The request.
	 * @param SchemaProviderStore $store The provider store.
	 * @param IUserSession $userSession The session (admin check on the open list).
	 * @param IGroupManager $groupManager The group manager (admin check on the open list).
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly SchemaProviderStore $store,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The providers: enabled ones for every user, disabled ones too for admins.
	 *
	 * @return JSONResponse `{results: [...]}`, never a credential.
	 *
	 * @auth any-user The list carries no credential; non-admins see enabled providers only, filtered in this body.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		$providers = $this->store->list(includeDisabled: $this->isAdmin());

		return new JSONResponse(
			data: ['results' => array_map(static fn (SchemaProvider $provider): array => $provider->toArray(), $providers)]
		);
	}//end index()

	/**
	 * Add a custom provider.
	 *
	 * @return JSONResponse The stored provider (201), or the error model (422).
	 *
	 * @auth admin-only Nextcloud's default posture: no NoAdminRequired attribute.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	public function create(): JSONResponse {
		$data = $this->body();
		if ($this->store->get((string)($data['id'] ?? '')) !== null) {
			return $this->failure(code: 'invalid_provider', message: 'id: a provider with this id exists', status: Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		return $this->write(data: $data, status: Http::STATUS_CREATED);
	}//end create()

	/**
	 * Change a provider; for a preset only its enabled state and credential.
	 *
	 * @param string $id The provider id.
	 *
	 * @return JSONResponse The stored provider, or the error model (404, 422).
	 *
	 * @auth admin-only Nextcloud's default posture: no NoAdminRequired attribute.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	public function update(string $id): JSONResponse {
		if ($this->store->get($id) === null) {
			return $this->failure(code: 'provider_not_found', message: 'There is no schema provider with this id.', status: Http::STATUS_NOT_FOUND);
		}

		$data = $this->body();
		$data['id'] = $id;

		return $this->write(data: $data, status: Http::STATUS_OK);
	}//end update()

	/**
	 * Remove a custom provider and its credential; a preset is refused.
	 *
	 * @param string $id The provider id.
	 *
	 * @return JSONResponse 204, or the error model (404, 422).
	 *
	 * @auth admin-only Nextcloud's default posture: no NoAdminRequired attribute.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	public function destroy(string $id): JSONResponse {
		try {
			$removed = $this->store->delete($id);
		} catch (InvalidArgumentException $e) {
			return $this->failure(code: 'invalid_provider', message: $e->getMessage(), status: Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		if ($removed === false) {
			return $this->failure(code: 'provider_not_found', message: 'There is no schema provider with this id.', status: Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(data: [], statusCode: Http::STATUS_NO_CONTENT);
	}//end destroy()

	/**
	 * Save through the store and answer with the record or the error model.
	 *
	 * @param array<string, mixed> $data The record.
	 * @param int $status The success status.
	 *
	 * @return JSONResponse The response.
	 */
	private function write(array $data, int $status): JSONResponse {
		$secret = null;
		if (array_key_exists('secret', $data) === true) {
			$secret = (string)($data['secret'] ?? '');
		}

		unset($data['secret']);

		try {
			$provider = $this->store->save(data: $data, secret: $secret);
		} catch (InvalidArgumentException $e) {
			return $this->failure(code: 'invalid_provider', message: $e->getMessage(), status: Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		return new JSONResponse(data: $provider->toArray(), statusCode: $status);
	}//end write()

	/**
	 * The request body as an array, without framework routing params.
	 *
	 * @return array<string, mixed> The body.
	 */
	private function body(): array {
		$params = $this->request->getParams();
		unset($params['_route']);

		return $params;
	}//end body()

	/**
	 * The error model of design.md section 3.4; the field named by the
	 * store's message goes in detail.field.
	 *
	 * @param string $code The error code.
	 * @param string $message A sentence a person can act on.
	 * @param int $status The HTTP status.
	 *
	 * @return JSONResponse The error response.
	 */
	private function failure(string $code, string $message, int $status): JSONResponse {
		$detail = [];
		if (preg_match('/^([A-Za-z0-9_.]+):/', $message, $match) === 1) {
			$detail['field'] = $match[1];
		}

		return new JSONResponse(data: ['error' => $code, 'message' => $message, 'detail' => $detail], statusCode: $status);
	}//end failure()

	/**
	 * Whether the signed-in user is an administrator.
	 *
	 * @return bool True for an admin.
	 */
	private function isAdmin(): bool {
		$user = $this->userSession->getUser();

		return $user !== null && $this->groupManager->isAdmin($user->getUID()) === true;
	}//end isAdmin()

}//end class
