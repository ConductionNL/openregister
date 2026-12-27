<?php

/**
 * OpenRegister AppHost — Generic Store Install Gate
 *
 * The gates an install request passes before anything is resolved or written:
 * the app declares a store, the declared install posture is one this engine
 * can enforce and admits the caller, and the requested target is one the app
 * declared. Split out of GenericStoreController so the controller keeps the
 * request flow and this class keeps the decision.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\AppHost\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Controller\Support;

use OCA\OpenRegister\AppHost\Store\StoreActionCheck;
use OCA\OpenRegister\AppHost\Store\StoreManifest;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUser;

/**
 * Decides whether one caller may install into one app's declared store.
 *
 * @spec openspec/specs/apphost-store-plane/spec.md#requirement-an-action-posture-must-resolve-against-the-declaring-app
 */
final class GenericStoreInstallGate {
	/**
	 * Constructor.
	 *
	 * @param string                         $appId    The calling leaf app id.
	 * @param GenericStoreControllerServices $services The discovery, install and platform services.
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md#requirement-an-action-posture-must-resolve-against-the-declaring-app
	 */
	public function __construct(
		private readonly string $appId,
		private readonly GenericStoreControllerServices $services,
	) {
	}//end __construct()

	/**
	 * The refusal for an install this caller may not run, or null when every gate passes.
	 *
	 * The posture runs before the target, so a caller who may not install
	 * learns nothing about which targets the app declares.
	 *
	 * @param StoreManifest $store  The declared store block.
	 * @param IUser|null    $user   The signed-in user, or null.
	 * @param string        $target The requested target, '' for none.
	 *
	 * @return JSONResponse|null 404 no store; 403 unenforceable posture or not permitted; 400 bad target; null when allowed.
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md#requirement-an-action-posture-must-resolve-against-the-declaring-app
	 */
	public function refusal(StoreManifest $store, ?IUser $user, string $target): ?JSONResponse {
		if ($store->enabled === false) {
			return self::answer(message: 'This app declares no store.', status: Http::STATUS_NOT_FOUND);
		}

		return ($this->postureRefusal(store: $store, user: $user) ?? self::targetRefusal(store: $store, target: $target));
	}//end refusal()

	/**
	 * The refusal for an install target this store cannot take, or null when it can.
	 *
	 * @param StoreManifest $store  The declared store block.
	 * @param string        $target The requested target, '' for none.
	 *
	 * @return JSONResponse|null 400 for an undeclared or malformed target; null otherwise.
	 *
	 * @spec openspec/changes/store-install-target/specs/apphost-store-plane/spec.md#requirement-an-install-can-go-into-a-target-the-app-declares
	 */
	private static function targetRefusal(StoreManifest $store, string $target): ?JSONResponse {
		if ($target === '') {
			return null;
		}

		if ($store->installTarget->isDeclared() === false) {
			return self::answer(message: 'This store does not install into a target.', status: Http::STATUS_BAD_REQUEST);
		}

		if ($store->installTarget->isWellFormed(target: $target) === false) {
			return self::answer(message: 'Malformed install target.', status: Http::STATUS_BAD_REQUEST);
		}

		return null;
	}//end targetRefusal()

	/**
	 * The refusal when the declared install posture is unenforceable or does not admit this caller.
	 *
	 * @param StoreManifest $store The declared store block.
	 * @param IUser|null    $user  The signed-in user, or null.
	 *
	 * @return JSONResponse|null 403 when refused; null when the caller may install.
	 */
	private function postureRefusal(StoreManifest $store, ?IUser $user): ?JSONResponse {
		// A posture this engine cannot yet enforce is REFUSED, never
		// downgraded. `action:<name>` needs an ADR-023 resolver that lives in
		// the leaf apps; until that lands, treating it as `authenticated`
		// would quietly install on a weaker gate than the app asked for.
		if ($store->isInstallAuthEnforceable() === false) {
			$this->logUnenforceablePosture(store: $store);
			return self::answer(message: 'This store declares an install posture this server cannot enforce.', status: Http::STATUS_FORBIDDEN);
		}

		if ($this->mayInstall(store: $store, user: $user) === false) {
			return self::answer(message: 'Installing a store item requires an administrator.', status: Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end postureRefusal()

	/**
	 * Log that the declared install posture is one this engine cannot enforce.
	 *
	 * @param StoreManifest $store The declared store block.
	 *
	 * @return void
	 */
	private function logUnenforceablePosture(StoreManifest $store): void {
		$this->services->platform->logger->error(
			message: sprintf(
				'[AppHost\\Store] %s declares an installAuth this engine cannot enforce: %s',
				$this->appId,
				$store->installAuth
			),
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end logUnenforceablePosture()

	/**
	 * Whether this caller may install, per the posture the app declared.
	 *
	 * WHO may install is the app's declaration; WHAT may be written stays the
	 * `installable` allowlist, which the installer enforces regardless.
	 * Anonymous is refused whatever the posture: `authenticated` is the weakest
	 * the vocabulary offers and it still means signed in.
	 *
	 * An action posture is resolved against the LEAF app's own ADR-023 matrix.
	 * StoreManifest deliberately answers false for it, because that matrix is
	 * not visible from there and assuming `admin` would turn "the operators who
	 * hold this action" into "instance administrators" — the capability loss
	 * this key exists to prevent.
	 *
	 * @param StoreManifest $store The declared store block.
	 * @param IUser|null    $user  The signed-in user, or null.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md#requirement-an-action-posture-must-resolve-against-the-declaring-app
	 */
	private function mayInstall(StoreManifest $store, ?IUser $user): bool {
		$action = $store->installAction();
		if ($action !== null) {
			// StoreManifest answers false for an action posture by design, so
			// this is the only arm that can grant one.
			return ($user !== null
				&& $this->services->install->actionAuthorizer->permits(check: new StoreActionCheck(appId: $this->appId, action: $action, user: $user)));
		}

		return $store->permitsInstall(
			isSignedIn: ($user !== null),
			isAdmin: ($user !== null && $this->services->platform->groupManager->isAdmin($user->getUID()))
		);
	}//end mayInstall()

	/**
	 * An install refusal carrying one message.
	 *
	 * @param string $message The message.
	 * @param int    $status  The HTTP status.
	 *
	 * @return JSONResponse `{success: false, message}`.
	 */
	private static function answer(string $message, int $status): JSONResponse {
		return new JSONResponse(data: ['success' => false, 'message' => $message], statusCode: $status);
	}//end answer()
}//end class
