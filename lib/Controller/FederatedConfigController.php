<?php

/**
 * The federated configuration sharing API.
 *
 * The surface a client (or the builder UI) uses to share configuration over
 * GitHub: list the shareable types every app has contributed, package a
 * selection into a portable bundle, and install a bundle — the last governed by
 * the organisation's source allowlist.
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
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\FederatedConfigControllerServices;
use OCA\OpenRegister\Controller\Support\FederatedConfigInstall;
use OCA\OpenRegister\Controller\Support\FederatedConfigPublish;
use OCA\OpenRegister\Controller\Support\FederatedTrustUpdate;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Config\BrokerIdentity;
use OCA\OpenRegister\Service\Config\GitHubReadAccess;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;
use UnexpectedValueException;

/**
 * REST surface for sharing, bundling and installing configuration.
 */
class FederatedConfigController extends Controller {

	/**
	 * The app its user preferences live under.
	 */
	private const APP_ID = 'openregister';

	/**
	 * Constructor.
	 *
	 * @param IRequest                        $request The request.
	 * @param FederatedConfigControllerServices $services The controller's collaborators.
	 */
	public function __construct(
		IRequest $request,
		private readonly FederatedConfigControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The shareable configuration types every app has contributed.
	 *
	 * @return JSONResponse `{types: [{id, name, topic}]}`.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api{action}/federated-config/types', requirements: ['action' => '(?:/v1)?'], defaults: ['action' => ''])]
	public function types(): JSONResponse {
		return new JSONResponse(['types' => $this->services->service->types()]);
	}//end types()

	/**
	 * Package a selection of a type's configuration into a portable bundle.
	 *
	 * Gated on `canPublish`, exactly like `publish()`. A bundle IS the payload
	 * `publish()` pushes out — the same `serialise()` call, the same bytes,
	 * minus the GitHub round-trip. Gating one and not the other made the
	 * publish gate decorative: anyone refused by `canPublish` could call
	 * `bundle` and receive the identical export to do what they liked with.
	 *
	 * @return JSONResponse The bundle, 403 when the caller may not publish, or a 4xx.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	#[FrontpageRoute(verb: 'POST', url: '/api{action}/federated-config/bundle', requirements: ['action' => '(?:/v1)?'], defaults: ['action' => ''])]
	public function bundle(): JSONResponse {
		if ($this->services->access->canPublish(user: $this->services->session->userSession->getUser()) === false) {
			return new JSONResponse(['error' => 'You are not allowed to package configuration for sharing.'], Http::STATUS_FORBIDDEN);
		}

		$type = trim((string)$this->request->getParam('type', ''));
		if ($type === '') {
			return new JSONResponse(['error' => 'A bundle needs a type.'], Http::STATUS_BAD_REQUEST);
		}

		return $this->bundleOf(type: $type);
	}//end bundle()

	/**
	 * The bundle of one type over the requested selection.
	 *
	 * @param string $type The bundle type.
	 *
	 * @return JSONResponse The bundle, 404 for an unknown type, or 500.
	 */
	private function bundleOf(string $type): JSONResponse {
		try {
			$bundle = $this->services->service->bundle(typeId: $type, selection: (array)$this->request->getParam('selection', []));
		} catch (UnexpectedValueException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		} catch (Throwable $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse($bundle);
	}//end bundleOf()

	/**
	 * Install a bundle, subject to the organisation's source allowlist.
	 *
	 * The bundle is fetched here from the requested `repo` and `path`, and that
	 * repo is the source the allowlist judges. A bundle or a source sent in the
	 * request body is never trusted.
	 *
	 * @return JSONResponse The install result, 400 without a type, repo or path or
	 *                      with a repo that is not one owner/name pair or a path
	 *                      with an empty, `.` or `..` segment,
	 *                      404 unknown type or unreadable bundle, or 403 when the
	 *                      source is not allowlisted.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	#[FrontpageRoute(verb: 'POST', url: '/api{action}/federated-config/install', requirements: ['action' => '(?:/v1)?'], defaults: ['action' => ''])]
	public function install(): JSONResponse {
		if ($this->services->access->canInstall(user: $this->services->session->userSession->getUser()) === false) {
			return $this->refusedInstall();
		}

		$type = trim((string)$this->request->getParam('type', ''));
		$repo = trim((string)$this->request->getParam('repo', ''));
		$path = trim((string)$this->request->getParam('path', ''));
		$install = new FederatedConfigInstall(services: $this->services);
		$invalid = $install->inputError(type: $type, repo: $repo, path: $path);
		if ($invalid !== null) {
			return $invalid;
		}

		return $install->installFrom(type: $type, repo: $repo, path: $path, credentialId: $this->optionalStoredCredential());
	}//end install()

	/**
	 * Log and refuse an install by a caller outside the install groups.
	 *
	 * @return JSONResponse 403.
	 */
	private function refusedInstall(): JSONResponse {
		$this->services->session->logger->warning(
			'[FederatedConfig] Refused a bundle install: caller is not in the install groups',
			['actor' => $this->actor(), 'type' => (string)$this->request->getParam('type', '')]
		);
		return new JSONResponse(['error' => 'You are not allowed to install shared configuration.'], Http::STATUS_FORBIDDEN);
	}//end refusedInstall()

	/**
	 * Publish a selection to a GitHub repository, using the user's chosen store
	 * credential and signing the bundle.
	 *
	 * The credential is NOT taken from the request — it is the one the user
	 * selected in the Configuration store settings pane — so a caller can never
	 * publish with a credential they did not choose.
	 *
	 * @return JSONResponse `{published, path, status}`, or a 4xx.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	#[FrontpageRoute(verb: 'POST', url: '/api{action}/federated-config/publish', requirements: ['action' => '(?:/v1)?'], defaults: ['action' => ''])]
	public function publish(): JSONResponse {
		$user = $this->services->session->userSession->getUser();
		if ($this->services->access->canPublish(user: $user) === false) {
			return new JSONResponse(['error' => 'You are not allowed to publish configuration.'], Http::STATUS_FORBIDDEN);
		}

		return (new FederatedConfigPublish(services: $this->services, request: $this->request))->publishAs(user: $user);
	}//end publish()

	/**
	 * The organisation's trust configuration (admin only).
	 *
	 * @return JSONResponse `{sourceAllowlist, trustedKeys, publishGroups, installGroups}` or 403.
	 *
	 * @auth admin-only Returns the instance's federation trust configuration — the source
	 *       allowlist and the trusted publisher keys. The body rejects non-admins, and #2342
	 *       removed the #[NoAdminRequired] that used to contradict it; this states the posture so
	 *       "admin-only by Nextcloud default" stays distinguishable from a forgotten attribute.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api{action}/federated-config/trust', requirements: ['action' => '(?:/v1)?'], defaults: ['action' => ''])]
	public function trust(): JSONResponse {
		if ($this->isAdmin() === false) {
			return new JSONResponse(['error' => 'Only an administrator may read the trust configuration.'], Http::STATUS_FORBIDDEN);
		}

		return new JSONResponse($this->services->service->getTrustConfig());
	}//end trust()

	/**
	 * Set one trust-configuration value, or trust a publisher key (admin only).
	 *
	 * Accepts either `{field, value}` (field ∈ sourceAllowlist|trustedKeys|
	 * publishGroups|installGroups) or `{trustKey}` to append a public key to the
	 * trusted-keys list.
	 *
	 * @return JSONResponse The updated trust configuration, or a 4xx.
	 *
	 * @auth admin-only Writes the federation trust configuration: it can append a public key to the
	 *       trusted-keys list, which decides whose published configuration this instance will
	 *       accept. The body rejects non-admins, and #2342 removed the #[NoAdminRequired] that used
	 *       to contradict it; this states the posture rather than leaving it to a default.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	#[FrontpageRoute(verb: 'PUT', url: '/api{action}/federated-config/trust', requirements: ['action' => '(?:/v1)?'], defaults: ['action' => ''])]
	public function setTrust(): JSONResponse {
		if ($this->isAdmin() === false) {
			return $this->trustChangeRefused();
		}

		$update = new FederatedTrustUpdate(services: $this->services, request: $this->request);
		$before = $this->services->service->getTrustConfig();
		$error  = $update->apply();
		if ($error !== null) {
			return $error;
		}

		return new JSONResponse($update->record(before: $before, actor: $this->actor()));
	}//end setTrust()

	/**
	 * Refuse a trust-configuration change by someone who is not an administrator, and log who tried.
	 *
	 * @return JSONResponse 403 with the reason.
	 */
	private function trustChangeRefused(): JSONResponse {
		$this->services->session->logger->warning(
			'[FederatedConfig] Refused a trust-configuration change: not an administrator',
			['actor' => $this->actor()]
		);

		return new JSONResponse(['error' => 'Only an administrator may change the trust configuration.'], Http::STATUS_FORBIDDEN);
	}//end trustChangeRefused()

	/**
	 * The signed-in user's id for a log line.
	 *
	 * @return string The uid, or "(no user)".
	 */
	private function actor(): string {
		return ($this->services->session->userSession->getUser()?->getUID() ?? '(no user)');
	}//end actor()

	/**
	 * Whether the current user is a Nextcloud administrator.
	 *
	 * @return boolean Whether the caller is an admin.
	 */
	private function isAdmin(): bool {
		return $this->services->session->isAdmin();
	}//end isAdmin()

	/**
	 * Discover published bundles across GitHub by a type's discovery topic.
	 *
	 * Gated on `canInstall`, exactly like `install()` — for the reason `bundle()`
	 * is gated like `publish()`. Discovery and fetch are the two steps that
	 * PRECEDE an install, and both drive this server's GitHub client with the
	 * caller's chosen store credential. That credential is held by reference: the
	 * broker signs the request and the caller never sees the secret. Leaving
	 * these two ungated therefore handed anyone who may NOT install a
	 * credentialed GitHub proxy, which is more than the install they were
	 * refused. With no `federated_config_install_groups` set, only admins pass.
	 *
	 * @return JSONResponse `{results: [...]}`, or 403 when the caller may not install.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api{action}/federated-config/discover', requirements: ['action' => '(?:/v1)?'], defaults: ['action' => ''])]
	public function discover(): JSONResponse {
		if ($this->services->access->canInstall(user: $this->services->session->userSession->getUser()) === false) {
			return new JSONResponse(['error' => 'You are not allowed to browse shared configuration.'], Http::STATUS_FORBIDDEN);
		}

		$topic = trim((string)$this->request->getParam('topic', ''));
		if ($topic === '') {
			return new JSONResponse(['error' => 'Discovery needs a topic.'], Http::STATUS_BAD_REQUEST);
		}

		// An authenticated search (higher rate limit) uses the user's chosen
		// store credential when they have one; otherwise it is anonymous.
		$credentialId = $this->optionalStoredCredential();

		$access = new GitHubReadAccess(credentialId: $credentialId, identity: BrokerIdentity::of());

		return new JSONResponse(['results' => $this->services->service->discover(topic: $topic, access: $access)]);
	}//end discover()

	/**
	 * Fetch a published bundle file from a GitHub repo (the bridge from discover
	 * to install).
	 *
	 * Gated on `canInstall` for the reason given on `discover()`: this method
	 * takes a caller-supplied `repo` and `path` and has the broker sign the
	 * request with the caller's store credential, so ungated it is an arbitrary
	 * credentialed GitHub read for anyone the install gate would have refused.
	 *
	 * @return JSONResponse The decoded bundle, 403 when the caller may not install, or a 4xx.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api{action}/federated-config/fetch', requirements: ['action' => '(?:/v1)?'], defaults: ['action' => ''])]
	public function fetch(): JSONResponse {
		if ($this->services->access->canInstall(user: $this->services->session->userSession->getUser()) === false) {
			return new JSONResponse(['error' => 'You are not allowed to fetch shared configuration.'], Http::STATUS_FORBIDDEN);
		}

		$repo = trim((string)$this->request->getParam('repo', ''));
		$path = trim((string)$this->request->getParam('path', ''));
		if ($repo === '' || $path === '') {
			return new JSONResponse(['error' => 'A fetch needs a repo and a path.'], Http::STATUS_BAD_REQUEST);
		}

		return $this->fetchBundleResponse(repo: $repo, path: $path);
	}//end fetch()

	/**
	 * Fetch the bundle at a repo path, with the user's stored credential when there is one.
	 *
	 * @param string $repo The GitHub repository.
	 * @param string $path The bundle's path in it.
	 *
	 * @return JSONResponse `{bundle}`, or 404 when it cannot be fetched.
	 */
	private function fetchBundleResponse(string $repo, string $path): JSONResponse {
		$credentialId = $this->optionalStoredCredential();

		try {
			$bundle = $this->services->service->fetchBundle(repo: $repo, path: $path, credentialId: $credentialId);
		} catch (Throwable $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(['bundle' => $bundle]);
	}//end fetchBundleResponse()

	/**
	 * The signed-in user's chosen store credential, or null when anonymous or none is chosen.
	 *
	 * @return string|null The credential id, or null.
	 */
	private function optionalStoredCredential(): ?string {
		$user = $this->services->session->userSession->getUser();
		if ($user === null) {
			return null;
		}

		$stored = $this->services->config->getUserValue($user->getUID(), self::APP_ID, FederatedConfigPublish::CREDENTIAL_PREF, '');
		if ($stored === '') {
			return null;
		}

		return $stored;
	}//end optionalStoredCredential()

	/**
	 * This instance's signing public key, for other orgs to add to their trust list.
	 *
	 * @return JSONResponse `{publicKey}`.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(
		verb: 'GET',
		url: '/api{action}/federated-config/public-key',
		requirements: ['action' => '(?:/v1)?'],
		defaults: ['action' => ''],
	)]
	public function publicKey(): JSONResponse {
		return new JSONResponse(['publicKey' => $this->services->service->publicKey()]);
	}//end publicKey()
}//end class
