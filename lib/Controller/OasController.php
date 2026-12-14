<?php

/**
 * Class OasController
 *
 * Controller for generating OpenAPI Specifications (OAS) for registers in the OpenRegister app.
 * Provides endpoints to generate OAS for a single register or all registers.
 *
 * Supports `?validate=true` (attaches an `x-validation-summary` extension to the
 * response) and `?strict=true` (returns HTTP 422 with the validation report when
 * any validation error is detected, instead of auto-correcting).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\AppInfo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/oas-generation/spec.md
 * @spec openspec/specs/oas-generation/spec.md
 * @spec openspec/specs/oas-generation/spec.md
 */

namespace OCA\OpenRegister\Controller;

use Exception;
use OCA\OpenRegister\Controller\Support\OasControllerServices;
use OCA\OpenRegister\Exception\OasValidationException;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Oas\NlGovConformanceService;
use OCA\OpenRegister\Service\Oas\OasETagComputerInterface;
use OCA\OpenRegister\Service\OasServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * OasController class.
 *
 * Controller for generating OpenAPI Specifications (OAS) for registers.
 *
 * @psalm-suppress UnusedClass - This controller is registered via routes.php and used by Nextcloud's routing system
 */
class OasController extends Controller {

	/**
	 * OAS service instance
	 *
	 * @var OasServiceInterface
	 */
	private readonly OasServiceInterface $oasService;

	/**
	 * Optional ETag computer for If-None-Match short-circuit
	 *
	 * @var ?OasETagComputerInterface
	 */
	private readonly ?OasETagComputerInterface $etagComputer;

	/**
	 * The NLGov conformance report and response probe, when wired
	 *
	 * @var ?NlGovConformanceService
	 */
	private readonly ?NlGovConformanceService $conformance;

	/**
	 * Constructor.
	 *
	 * @param IRequest              $request  Request object
	 * @param OasControllerServices $services The controller's collaborators.
	 */
	public function __construct(
		IRequest $request,
		OasControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->oasService = $services->oasService;
		$this->etagComputer = $services->etagComputer;
		$this->conformance = $services->conformance;
	}//end __construct()

	/**
	 * Generate OAS for all registers
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @PublicPage
	 *
	 * @return JSONResponse
	 *
	 * @psalm-return JSONResponse<200|404|422|500, array<string, mixed>, array<never, never>>
	 *
	 * @spec openspec/specs/oas-generation/spec.md
	 */
	#[AnonRateLimit(limit: 30, period: 60)]
	#[UserRateLimit(limit: 120, period: 60)]
	public function generateAll(): JSONResponse {
		return $this->generateInternal(registerId: null);
	}//end generateAll()

	/**
	 * The Dutch API design rules conformance of every register's combined document
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @PublicPage
	 *
	 * @return JSONResponse The report.
	 *
	 * @psalm-return JSONResponse<200|404|500|503, array<string, mixed>, array<never, never>>
	 *
	 * @spec openspec/specs/oas-validation/spec.md
	 */
	#[AnonRateLimit(limit: 30, period: 60)]
	#[UserRateLimit(limit: 120, period: 60)]
	public function conformanceAll(): JSONResponse {
		return $this->conformanceResponse(registerId: null, probe: false);
	}//end conformanceAll()

	/**
	 * The Dutch API design rules conformance of one register's document
	 *
	 * @param string $id The register slug or identifier.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @PublicPage
	 *
	 * @return JSONResponse The report.
	 *
	 * @psalm-return JSONResponse<200|404|500|503, array<string, mixed>, array<never, never>>
	 *
	 * @spec openspec/specs/oas-validation/spec.md
	 */
	#[AnonRateLimit(limit: 30, period: 60)]
	#[UserRateLimit(limit: 120, period: 60)]
	public function conformance(string $id): JSONResponse {
		return $this->conformanceResponse(registerId: $id, probe: false);
	}//end conformance()

	/**
	 * Probe one register's responses and return the report that includes them.
	 *
	 * Administrators only: the method carries no NoAdminRequired, so the
	 * security middleware refuses anyone else before it runs.
	 *
	 * @param string $id The register slug or identifier.
	 *
	 * @return JSONResponse The report.
	 *
	 * @psalm-return JSONResponse<200|404|500|503, array<string, mixed>, array<never, never>>
	 *
	 * @spec openspec/specs/oas-validation/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function probe(string $id): JSONResponse {
		return $this->conformanceResponse(registerId: $id, probe: true);
	}//end probe()

	/**
	 * The conformance report as a response.
	 *
	 * @param string|null $registerId The register, or null for all.
	 * @param bool        $probe      Whether to probe the responses first.
	 *
	 * @return JSONResponse
	 */
	private function conformanceResponse(?string $registerId, bool $probe): JSONResponse {
		if ($this->conformance === null) {
			return new JSONResponse(data: ['error' => 'The conformance report is not available'], statusCode: 503);
		}

		$probed = self::probedRegister(registerId: $registerId, probe: $probe);

		try {
			if ($probed !== null) {
				return new JSONResponse(data: $this->conformance->probe(registerId: $probed));
			}

			return new JSONResponse(data: $this->conformance->report(registerId: $registerId));
		} catch (Exception $e) {
			return $this->failureResponse(e: $e);
		}
	}//end conformanceResponse()

	/**
	 * The register to probe: only a probe of one named register probes.
	 *
	 * @param string|null $registerId The register, or null for all registers.
	 * @param bool        $probe      Whether a probe was asked for.
	 *
	 * @return string|null The register to probe, or null for the report.
	 */
	private static function probedRegister(?string $registerId, bool $probe): ?string {
		if ($probe === true) {
			return $registerId;
		}

		return null;
	}//end probedRegister()

	/**
	 * The response for a failed register lookup: 404 for an unknown register, 500 otherwise.
	 *
	 * @param Exception $e The failure.
	 *
	 * @return JSONResponse The error response.
	 */
	private function failureResponse(Exception $e): JSONResponse {
		if ($e instanceof DoesNotExistException) {
			return new JSONResponse(data: ['error' => 'Register not found'], statusCode: 404);
		}

		return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 500);
	}//end failureResponse()

	/**
	 * Generate OAS for a specific register
	 *
	 * @param string $id The register slug or identifier.
	 *
	 * @return JSONResponse OAS specification JSON response.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @PublicPage
	 *
	 * @psalm-return JSONResponse<200|404|422|500, array<string, mixed>, array<never, never>>
	 *
	 * @spec openspec/specs/oas-generation/spec.md
	 */
	#[AnonRateLimit(limit: 30, period: 60)]
	#[UserRateLimit(limit: 120, period: 60)]
	public function generate(string $id): JSONResponse {
		return $this->generateInternal(registerId: $id);
	}//end generate()

	/**
	 * Shared generation path for both single-register and all-registers routes.
	 *
	 * Honours the `?strict=true` and `?validate=true` query parameters from
	 * `$this->request`.
	 *
	 * @param string|null $registerId Register slug/identifier or null for all registers.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/oas-generation/spec.md
	 */
	private function generateInternal(?string $registerId): JSONResponse {
		$strict = $this->boolQueryParam(name: 'strict');
		$emitSummary = $this->boolQueryParam(name: 'validate');

		try {
			$oasData = $this->createOas(registerId: $registerId, strict: $strict);
		} catch (OasValidationException $e) {
			return $this->strictRejection(e: $e);
		} catch (Exception $e) {
			return $this->failureResponse(e: $e);
		}

		if ($emitSummary === true) {
			return $this->withValidationSummary(oasData: $oasData);
		}

		return $this->withETag(oasData: $oasData);
	}//end generateInternal()

	/**
	 * The OAS document, strict or lenient.
	 *
	 * @param string|null $registerId The register, or null for all registers.
	 * @param bool        $strict     Whether to refuse an invalid document.
	 *
	 * @return array<string, mixed> The OAS document.
	 *
	 * @throws Exception When the register cannot be read, or as an OasValidationException when strict and the document is invalid.
	 */
	private function createOas(?string $registerId, bool $strict): array {
		return match ($strict) {
			true => $this->oasService->createStrictOas($registerId),
			false => $this->oasService->createOas($registerId),
		};
	}//end createOas()

	/**
	 * Strict mode rejected the document: return the report so the caller can
	 * see exactly which checks failed.
	 *
	 * @param OasValidationException $e The strict-mode rejection.
	 *
	 * @return JSONResponse The 422 with the validation summary.
	 */
	private function strictRejection(OasValidationException $e): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => $e->getMessage(),
				'summary' => $e->getReport()->toSummary(),
			],
			statusCode: 422,
		);
	}//end strictRejection()

	/**
	 * The spec with the last validation summary attached, never cached by ETag
	 * so the summary is always fresh.
	 *
	 * @param array<string, mixed> $oasData The generated spec.
	 *
	 * @return JSONResponse The spec with `x-validation-summary`.
	 */
	private function withValidationSummary(array $oasData): JSONResponse {
		$oasData['x-validation-summary'] = $this->oasService->getLastValidationReport()->toSummary();

		return new JSONResponse(data: $oasData);
	}//end withValidationSummary()

	/**
	 * ETag short-circuit (RFC 7232): when the client sends an If-None-Match
	 * that matches the current spec hash, return 304 without the (large) body.
	 *
	 * @param array<string, mixed> $oasData The generated spec.
	 *
	 * @return JSONResponse The spec, or a 304, with an ETag when one can be computed.
	 */
	private function withETag(array $oasData): JSONResponse {
		if ($this->etagComputer === null) {
			return new JSONResponse(data: $oasData);
		}

		$etag = $this->etagComputer->computeETag(oas: $oasData);
		$response = new JSONResponse(data: $oasData);
		if ($this->ifNoneMatchHits(etag: $etag) === true) {
			$response = new JSONResponse(data: null, statusCode: 304);
		}

		$response->addHeader('ETag', $etag);
		return $response;
	}//end withETag()

	/**
	 * Whether the request's If-None-Match matches the current ETag.
	 *
	 * @param string $etag The current ETag.
	 *
	 * @return bool True when the client already holds this spec.
	 */
	private function ifNoneMatchHits(string $etag): bool {
		$ifNoneMatch = (string)$this->request->getHeader('IF_NONE_MATCH');

		return $ifNoneMatch !== ''
			&& $this->etagComputer?->matches(ifNoneMatch: $ifNoneMatch, currentETag: $etag) === true;
	}//end ifNoneMatchHits()

	/**
	 * Read a boolean query parameter. Accepts "true", "1", "yes" (case-insensitive)
	 * as truthy; everything else is false. Missing parameters are false.
	 *
	 * @param string $name Query parameter name.
	 *
	 * @return bool
	 */
	private function boolQueryParam(string $name): bool {
		$raw = $this->request->getParam($name);
		if ($raw === null || $raw === '') {
			return false;
		}

		$normalized = strtolower((string)$raw);
		return in_array($normalized, ['true', '1', 'yes', 'on'], true);
	}//end boolQueryParam()
}//end class
