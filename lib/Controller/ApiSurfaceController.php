<?php

/**
 * The published contract: what this instance serves, and what each served
 * version looks like.
 *
 * Three reads, and every one of them is a read an integrator currently makes
 * by guessing:
 *
 *  - `GET /api/capabilities` — the versions, the limits, the links. Public,
 *    because a client that must authenticate to learn the upload limit will
 *    not learn the upload limit. With a session it also carries the
 *    operational switches (design D-5).
 *  - `GET /api/versions` — just the version list, for a consumer that polls
 *    for a status change and does not want the rest.
 *  - `GET /api/versions/{version}/oas` — that version's own OpenAPI
 *    description, narrowed to the paths it declares and stamped with its
 *    status and end date.
 *
 * 🔴 THE VERSION IN THE PATH HERE NAMES THE DOCUMENT, NOT THE CONTRACT THIS
 * CALL SPEAKS. Asking for the description of version 1 is not the same as
 * speaking version 1, and a caller may legitimately read the description of a
 * version it has not moved to yet. The middleware still negotiates this call's
 * own version from the header as it does for every other route.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/api-surface-governance/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use JsonSerializable;
use OCA\OpenRegister\Controller\Support\ApiSurfaceControllerServices;
use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\ApiVersion\ApiCapabilitiesServiceInterface;
use OCA\OpenRegister\Service\ApiVersion\ApiContractServiceInterface;
use OCA\OpenRegister\Service\ApiVersion\ApiVersionCatalogueInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Throwable;

/**
 * Publishes the instance's capabilities, its version list and each version's
 * own description.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @psalm-suppress UnusedClass Registered through appinfo/routes.php.
 */
class ApiSurfaceController extends Controller {

	/**
	 * The user session.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Builds the capabilities answer.
	 *
	 * @var ApiCapabilitiesServiceInterface
	 */
	private readonly ApiCapabilitiesServiceInterface $capabilities;

	/**
	 * The declared contract versions.
	 *
	 * @var ApiVersionCatalogueInterface
	 */
	private readonly ApiVersionCatalogueInterface $catalogue;

	/**
	 * Builds one description per version.
	 *
	 * @var ApiContractServiceInterface
	 */
	private readonly ApiContractServiceInterface $contracts;

	/**
	 * The session bundle; the user session and the logger come from it.
	 *
	 * @var ControllerSession
	 */
	private readonly ControllerSession $session;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The incoming request.
	 * @param ApiSurfaceControllerServices $services The controller's collaborators.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		ApiSurfaceControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->capabilities = $services->capabilities;
		$this->catalogue = $services->catalogue;
		$this->contracts = $services->contracts;

		$this->session = $services->session;
		$this->userSession = $services->session->userSession;
	}//end __construct()

	/**
	 * What this instance supports and what it will not let you do.
	 *
	 * Anonymous callers get the versions and the limits. A caller with a
	 * session also gets the operational switches, which describe the posture
	 * of a specific installation and are nobody else's business.
	 *
	 * @return JSONResponse The capabilities.
	 *
	 * @psalm-return JSONResponse<200, array<string, mixed>, array{}>
	 *
	 * @spec openspec/specs/api-surface-governance/spec.md#requirement-the-instance-publishes-its-capabilities-and-its-limits-req-avs-002
	 *
	 * @contract tests/Unit/Controller/ApiSurfaceControllerTest.php
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[UserRateLimit(limit: 600, period: 60)]
	#[AnonRateLimit(limit: 120, period: 60)]
	public function capabilities(): JSONResponse {
		if ($this->userSession->isLoggedIn() === true) {
			return new JSONResponse(data: $this->capabilities->sessionCapabilities());
		}

		return new JSONResponse(data: $this->capabilities->publicCapabilities());

	}//end capabilities()

	/**
	 * The declared contract versions and their statuses.
	 *
	 * Every declared version, withdrawn ones included: a consumer that still
	 * calls a withdrawn version needs to see it named here rather than find
	 * it missing and conclude the instance is broken.
	 *
	 * @return JSONResponse The version list.
	 *
	 * @psalm-return JSONResponse<200, array<string, mixed>, array{}>
	 *
	 * @spec openspec/specs/openapi-generation/spec.md#requirement-two-contract-versions-are-served-at-once-with-a-declared-lifecycle-req-avs-005
	 *
	 * @contract tests/Unit/Controller/ApiSurfaceControllerTest.php
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[UserRateLimit(limit: 600, period: 60)]
	#[AnonRateLimit(limit: 120, period: 60)]
	public function versions(): JSONResponse {
		return new JSONResponse(
			data: [
				'currentVersion' => $this->catalogue->current()->id,
				'versions' => array_values(array_map(
					static fn (JsonSerializable $version): array => $version->jsonSerialize(),
					$this->catalogue->all()
				)),
			]
		);

	}//end versions()

	/**
	 * One version's own OpenAPI description.
	 *
	 * An unknown version is a 404 here rather than the middleware's 400,
	 * because this path names a document: asking for a description that does
	 * not exist is a missing resource, while speaking a contract that does not
	 * exist is a bad request. A withdrawn version has no description at all,
	 * and says so with 410 and its successor.
	 *
	 * @param string $version The version identifier.
	 *
	 * @return JSONResponse The description, or the refusal.
	 *
	 * @psalm-return JSONResponse<200|404|410|500, array<string, mixed>, array{}>
	 *
	 * @spec openspec/specs/openapi-generation/spec.md#requirement-two-contract-versions-are-served-at-once-with-a-declared-lifecycle-req-avs-005
	 *
	 * @contract tests/Unit/Controller/ApiSurfaceControllerTest.php
	 *
	 * @no-admin-idor-exempt The {version} segment names an instance-wide contract
	 * declaration, not an object anybody owns. Every caller receives the same
	 * document for the same version, the catalogue holds no per-user and no
	 * per-tenant rows, and the route constrains the value to one to three digits.
	 * There is nothing here to scope to the caller: the underlying description is
	 * generated by OasService from the registers and schemas, and the two routes
	 * that already publish exactly that document (`oas#generate` and
	 * `oas#generateAll`) are `@PublicPage`. This one keeps a session requirement
	 * as the narrower posture of the two, not because an object needs scoping.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 30, period: 60)]
	#[UserRateLimit(limit: 240, period: 60)]
	public function contract(string $version): JSONResponse {
		$declared = $this->catalogue->get(identifier: $version);
		if ($declared === null) {
			return $this->undeclared(version: $version);
		}

		if ($declared->isServed() === false) {
			return $this->withdrawn(versionId: $declared->id, successor: $declared->successor);
		}

		return $this->documentOrFailure(
			versionId: $declared->id,
			build: fn (): array => $this->contracts->documentFor(version: $declared, registerId: $this->registerFilter())
		);

	}//end contract()

	/**
	 * The contract document a builder returns, or 500 when it cannot be generated.
	 *
	 * @param string                            $versionId The served version.
	 * @param \Closure(): array<string, mixed> $build     Generates the document.
	 *
	 * @return JSONResponse
	 */
	private function documentOrFailure(string $versionId, \Closure $build): JSONResponse {
		try {
			$document = $build();
		} catch (Throwable $e) {
			return $this->generationFailed(versionId: $versionId, exception: $e);
		}

		return new JSONResponse(data: $document);
	}//end documentOrFailure()

	/**
	 * The answer for a version this instance does not declare.
	 *
	 * @param string $version The version asked for
	 *
	 * @return JSONResponse 404 naming the versions that are served
	 */
	private function undeclared(string $version): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'No API version "' . $version . '" is declared on this instance.',
				'servedVersions' => $this->catalogue->servedIdentifiers(),
			],
			statusCode: Http::STATUS_NOT_FOUND,
		);
	}//end undeclared()

	/**
	 * The answer for a declared version that is no longer served: gone, naming its successor.
	 *
	 * @param string      $versionId The withdrawn version
	 * @param string|null $successor The version to use instead
	 *
	 * @return JSONResponse 410 with the successor and the versions still served
	 */
	private function withdrawn(string $versionId, ?string $successor): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'API version ' . $versionId . ' has been withdrawn. Use version ' . (string)$successor . '.',
				'successorVersion' => $successor,
				'servedVersions' => $this->catalogue->servedIdentifiers(),
			],
			statusCode: Http::STATUS_GONE,
		);
	}//end withdrawn()

	/**
	 * The answer when a served version's description could not be generated; the failure is logged.
	 *
	 * @param string    $versionId The version
	 * @param Throwable $exception Why generation failed
	 *
	 * @return JSONResponse 500
	 */
	private function generationFailed(string $versionId, Throwable $exception): JSONResponse {
		$this->session->logger->error(
			'OpenRegister: could not generate the description for API version ' . $versionId . '.',
			['exception' => $exception]
		);

		return new JSONResponse(
			data: ['error' => 'The description for API version ' . $versionId . ' could not be generated.'],
			statusCode: Http::STATUS_INTERNAL_SERVER_ERROR,
		);
	}//end generationFailed()

	/**
	 * The optional `register` query parameter, narrowing the description.
	 *
	 * @return string|null The register identifier, or null for all registers.
	 */
	private function registerFilter(): ?string {
		$value = trim((string)$this->request->getParam('register', ''));
		if ($value === '') {
			return null;
		}

		return $value;

	}//end registerFilter()
}//end class
