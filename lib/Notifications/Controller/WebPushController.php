<?php

/**
 * WebPushController — REST surface for the Web Push channel.
 *
 * Endpoints:
 *   - GET    /webpush/vapid-public-key       — the VAPID public key (browser subscribe key)
 *   - POST   /webpush/subscription           — store the CURRENT user's push subscription
 *   - DELETE /webpush/subscription           — delete the current user's subscription (by endpoint)
 *   - GET    /webpush/icon/{app}             — cached cobalt-hex notification icon PNG
 *   - GET    /webpush/badge/{app}            — cached monochrome notification badge PNG
 *
 * IDOR-safe: the subscription endpoints bind every read/write/delete to the
 * current session uid (`$this->userSession->getUser()->getUID()`) and never
 * accept a target uid from the request — a user can only manage their own
 * subscriptions.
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
 *
 * @spec openspec/specs/web-push-delivery/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Controller;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Notifications\Db\PushSubscription;
use OCA\OpenRegister\Notifications\Db\PushSubscriptionMapper;
use OCA\OpenRegister\Notifications\Controller\Support\WebPushControllerServices;
use OCA\OpenRegister\Notifications\Service\WebPush\HexIconService;
use OCA\OpenRegister\Notifications\Service\WebPush\WebPushService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Web Push subscription + VAPID key + hex-icon REST controller.
 *
 * @spec openspec/specs/web-push-delivery/spec.md
 */
class WebPushController extends Controller {
	/**
	 * VAPID key and delivery service.
	 *
	 * @var WebPushService
	 */
	private readonly WebPushService $webPushService;

	/**
	 * Subscription store.
	 *
	 * @var PushSubscriptionMapper
	 */
	private readonly PushSubscriptionMapper $subscriptionMapper;

	/**
	 * Hex-icon raster service.
	 *
	 * @var HexIconService
	 */
	private readonly HexIconService $hexIconService;

	/**
	 * Current session (owner binding).
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request Request.
	 * @param WebPushControllerServices $services The controller's services.
	 */
	public function __construct(
		IRequest $request,
		WebPushControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

		$this->webPushService = $services->webPushService;
		$this->subscriptionMapper = $services->subscriptionMapper;
		$this->hexIconService = $services->hexIconService;
		$this->userSession = $services->userSession;
	}//end __construct()

	/**
	 * Return the configured VAPID public key (never the private key).
	 *
	 * @return JSONResponse `{ publicKey: <string>, configured: <bool> }`.
	 *
	 * @no-admin-idor-exempt No per-object resource: returns the public VAPID key and configured flag only; the private key is never exposed.
	 *
	 * @spec openspec/specs/web-push-delivery/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function vapidPublicKey(): JSONResponse {
		return new JSONResponse(
			[
				'publicKey' => $this->webPushService->getPublicKey(),
				'configured' => $this->webPushService->isConfigured(),
			]
		);
	}//end vapidPublicKey()

	/**
	 * Store a push subscription for the CURRENT user.
	 *
	 * Body: `{ endpoint, keys: { p256dh, auth } }` (the browser PushSubscription
	 * JSON). The owner is ALWAYS the session user — no uid is read from the body.
	 *
	 * @param string $endpoint The push endpoint URL.
	 * @param array<string,mixed> $keys The client keys (p256dh + auth).
	 *
	 * @return JSONResponse The stored subscription summary, or an error.
	 *
	 * @spec openspec/specs/web-push-delivery/spec.md
	 */
	#[NoAdminRequired]
	public function subscribe(string $endpoint = '', array $keys = []): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'No active user session'], Http::STATUS_UNAUTHORIZED);
		}

		$p256dh = (string)($keys['p256dh'] ?? '');
		$auth = (string)($keys['auth'] ?? '');
		if ($endpoint === '' || $p256dh === '' || $auth === '') {
			return new JSONResponse(['error' => 'endpoint, keys.p256dh and keys.auth are required'], Http::STATUS_BAD_REQUEST);
		}

		$subscription = $this->newSubscription(userId: $user->getUID(), fields: ['endpoint' => $endpoint, 'p256dh' => $p256dh, 'auth' => $auth]);
		$subscription = $this->subscriptionMapper->store(subscription: $subscription);

		return new JSONResponse($subscription->jsonSerialize(), Http::STATUS_CREATED);
	}//end subscribe()

	/**
	 * A subscription for this user from the browser's push fields and this request's user agent.
	 *
	 * @param string                                             $userId The subscribing user.
	 * @param array{endpoint: string, p256dh: string, auth: string} $fields The push endpoint and its keys.
	 *
	 * @return PushSubscription The subscription, not yet stored.
	 */
	private function newSubscription(string $userId, array $fields): PushSubscription {
		$subscription = new PushSubscription();
		$subscription->setUserId($userId);
		$subscription->setEndpoint($fields['endpoint']);
		$subscription->setP256dh($fields['p256dh']);
		$subscription->setAuth($fields['auth']);
		$subscription->setUserAgent($this->request->getHeader('User-Agent'));

		return $subscription;
	}//end newSubscription()

	/**
	 * Delete the CURRENT user's subscription for the given endpoint.
	 *
	 * @param string $endpoint The push endpoint URL to remove.
	 *
	 * @return JSONResponse `{ deleted: <int> }`, or an error.
	 *
	 * @spec openspec/specs/web-push-delivery/spec.md
	 */
	#[NoAdminRequired]
	public function unsubscribe(string $endpoint = ''): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'No active user session'], Http::STATUS_UNAUTHORIZED);
		}

		if ($endpoint === '') {
			return new JSONResponse(['error' => 'endpoint is required'], Http::STATUS_BAD_REQUEST);
		}

		// Owner-scoped delete: keyed by the session uid, never a wire uid.
		$deleted = $this->subscriptionMapper->deleteByUserAndEndpoint(
			userId: $user->getUID(),
			endpoint: $endpoint
		);

		return new JSONResponse(['deleted' => $deleted]);
	}//end unsubscribe()

	/**
	 * Serve the cached cobalt-hex notification icon PNG for an app.
	 *
	 * Public: the icon is referenced by the Service Worker / OS notification
	 * surface which has no Nextcloud session; it leaks no user data (just an
	 * app glyph on a hexagon).
	 *
	 * Notification icons are fetched per-notification by the browser, so the
	 * rate-limit ceiling below is deliberately high.
	 *
	 * @param string $app The originApp id.
	 *
	 * @return DataDisplayResponse The image bytes.
	 *
	 * @no-admin-idor-exempt $app is a Nextcloud APP ID, not an object reference —
	 *   HexIconService sanitises it to `[a-z0-9_-]` and renders (or serves from
	 *   cache) a generated cobalt-hex glyph for that app. No mapper, no register,
	 *   no schema and no user data is reached, so there is no object to scope to a
	 *   caller. The endpoint is deliberately anonymous because the Service Worker /
	 *   OS notification surface fetches it without a Nextcloud session; the
	 *   #[AnonRateLimit] above bounds the anonymous render cost.
	 *
	 * @spec openspec/specs/web-push-delivery/spec.md
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 240, period: 60)]
	public function hexIcon(string $app): DataDisplayResponse {
		$icon = $this->hexIconService->getIcon($app);
		$response = new DataDisplayResponse($icon['body'], Http::STATUS_OK, ['Content-Type' => $icon['mime']]);
		$response->cacheFor(86400);
		return $response;
	}//end hexIcon()

	/**
	 * Serve the cached monochrome notification badge PNG for an app.
	 *
	 * @param string $app The originApp id.
	 *
	 * @return DataDisplayResponse The image bytes.
	 *
	 * @no-admin-idor-exempt Same subject as hexIcon(): $app is a sanitised Nextcloud
	 *   app id and the response is a generated monochrome badge glyph. No mapper,
	 *   no register/schema and no user data is reached, so there is no object to
	 *   scope to the caller. Anonymous by design (the OS notification surface has
	 *   no session) and bounded by the #[AnonRateLimit] below.
	 *
	 * @spec openspec/specs/web-push-delivery/spec.md
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 240, period: 60)]
	public function hexBadge(string $app): DataDisplayResponse {
		$badge = $this->hexIconService->getBadge($app);
		$response = new DataDisplayResponse($badge['body'], Http::STATUS_OK, ['Content-Type' => $badge['mime']]);
		$response->cacheFor(86400);
		return $response;
	}//end hexBadge()
}//end class
