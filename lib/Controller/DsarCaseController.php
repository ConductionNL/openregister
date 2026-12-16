<?php

/**
 * OpenRegister DSAR case-management controller.
 *
 * HTTP surface for the imperative DSAR case engine (dsar-case-engine): create a
 * case, run a lifecycle transition (including `draftDenial` / `finaliseDenial`,
 * the latter through the {@see DenialFinaliseGuard}), trigger evidence harvest,
 * apply a field-level redaction, generate the signed export bundle, download it
 * once via a one-time token, and assemble the regulator dossier.
 *
 * All endpoints are authenticated steward endpoints (`@NoAdminRequired`), never
 * `@PublicPage`; `@NoCSRFRequired` is added ONLY to the download route (a
 * browser navigation that cannot supply a CSRF token). Every method that acts on
 * an existing case loads it through {@see CaseObjectAccessorInterface} (ObjectService,
 * RBAC + multitenancy) and gates it with {@see CaseAccessControlInterface} (handler-
 * scopes-own + officer-override, fail closed) BEFORE any effect — avoiding IDOR
 * (ADR-023 / OWASP A01).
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

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\Compliance\LifecycleTransitionInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Controller\Support\DsarCaseControllerServices;
use OCA\OpenRegister\Service\Gdpr\Case\CaseAccessControlInterface;
use OCA\OpenRegister\Service\Gdpr\Case\CaseObjectAccessorInterface;
use OCA\OpenRegister\Service\Gdpr\DataSubjectDeadline;
use OCA\OpenRegister\Service\Gdpr\Evidence\EvidenceHarvestServiceInterface;
use OCA\OpenRegister\Service\Gdpr\Export\ExportBundleServiceInterface;
use OCA\OpenRegister\Service\Gdpr\Export\SignedBundle;
use OCA\OpenRegister\Service\Gdpr\Identity\IdentityVerifyRegistryInterface;
use OCA\OpenRegister\Service\Gdpr\Identity\IdentityVerifyResult;
use OCA\OpenRegister\Service\Gdpr\Policy\DsarPolicyPackResolverInterface;
use OCA\OpenRegister\Service\Gdpr\Redaction\FieldRedaction;
use OCA\OpenRegister\Service\Gdpr\Regulator\RegulatorEscalateResult;
use OCA\OpenRegister\Service\Gdpr\Redaction\RedactionWriteServiceInterface;
use OCA\OpenRegister\Service\Gdpr\Regulator\RegulatorEscalateRegistryInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use DateTimeImmutable;
use Throwable;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;

/**
 * RBAC + case-level access controlled DSAR case-management endpoints.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Transport controller wiring the case-engine services + object store.
 * @SuppressWarnings(PHPMD.ExcessiveParameterList) Constructor-injected case-engine collaborators + framework request.
 */
class DsarCaseController extends Controller {
	/**
	 * RBAC + tenant scoped object store (case creation).
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objectService;

	/**
	 * RBAC-scoped case load helper.
	 *
	 * @var CaseObjectAccessorInterface
	 */
	private readonly CaseObjectAccessorInterface $accessor;

	/**
	 * Case-level access-control check (fail closed).
	 *
	 * @var CaseAccessControlInterface
	 */
	private readonly CaseAccessControlInterface $accessControl;

	/**
	 * Lifecycle transition driver (runs the guard on save).
	 *
	 * @var LifecycleTransitionInterface
	 */
	private readonly LifecycleTransitionInterface $transitionEngine;

	/**
	 * Evidence-collection service.
	 *
	 * @var EvidenceHarvestServiceInterface
	 */
	private readonly EvidenceHarvestServiceInterface $harvestService;

	/**
	 * Field-level redaction write path.
	 *
	 * @var RedactionWriteServiceInterface
	 */
	private readonly RedactionWriteServiceInterface $redactionService;

	/**
	 * Export-bundle + dossier service.
	 *
	 * @var ExportBundleServiceInterface
	 */
	private readonly ExportBundleServiceInterface $bundleService;

	/**
	 * Current caller (anonymous rejection).
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Resolves the case's active pack seam selectors.
	 *
	 * @var DsarPolicyPackResolverInterface
	 */
	private readonly DsarPolicyPackResolverInterface $packResolver;

	/**
	 * Identity-verify seam registry (pack-selector-driven, fail-closed).
	 *
	 * @var IdentityVerifyRegistryInterface
	 */
	private readonly IdentityVerifyRegistryInterface $identityRegistry;

	/**
	 * Regulator-escalate seam registry (pack-selector-driven, fail-closed).
	 *
	 * @var RegulatorEscalateRegistryInterface
	 */
	private readonly RegulatorEscalateRegistryInterface $regulatorRegistry;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param DsarCaseControllerServices $services The dsar case controller services.
	 */
	public function __construct(
		IRequest $request,
		DsarCaseControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->objectService = $services->cases->objectService;
		$this->accessor = $services->cases->accessor;
		$this->accessControl = $services->cases->accessControl;
		$this->transitionEngine = $services->cases->transitionEngine;
		$this->userSession = $services->platform->userSession;
		$this->identityRegistry = $services->registries->identityRegistry;
		$this->regulatorRegistry = $services->registries->regulatorRegistry;
		$this->wireDisclosure(services: $services);

	}//end __construct()

	/**
	 * Take the disclosure services: evidence harvest, redaction, the export bundle and the policy packs.
	 *
	 * @param DsarCaseControllerServices $services The dsar case controller services.
	 *
	 * @return void
	 */
	private function wireDisclosure(DsarCaseControllerServices $services): void {
		$this->harvestService = $services->disclosure->harvestService;
		$this->redactionService = $services->disclosure->redactionService;
		$this->bundleService = $services->disclosure->bundleService;
		$this->packResolver = $services->disclosure->packResolver;
	}//end wireDisclosure()

	/**
	 * POST /api/gdpr/cases — create a data-subject-request case.
	 *
	 * The body is persisted through ObjectService (RBAC + multitenancy) under
	 * the case register/schema. There is no pre-existing object to case-scope
	 * here; object RBAC on the write governs creation.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/dsar-case-api/spec.md
	 */
	public function create(): JSONResponse {
		$denied = $this->requireAuthenticated();
		if ($denied !== null) {
			return $denied;
		}

		return $this->savedCase(body: $this->withLegalDeadline(body: self::withoutIdentity(body: (array)$this->request->getParams())));
	}//end create()

	/**
	 * Save a new case under the case register and schema; a refusal answers 400.
	 *
	 * @param array<string, mixed> $body The case payload.
	 *
	 * @return JSONResponse The saved case with 201, or the 400.
	 */
	private function savedCase(array $body): JSONResponse {
		try {
			$saved = $this->objectService->saveObject(
				object: $body,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: CaseObjectAccessorInterface::REGISTER_SLUG, schema: CaseObjectAccessorInterface::SCHEMA_SLUG)
				),
				_rbac: true,
				_multitenancy: true
			);
		} catch (Throwable $e) {
			return $this->badRequest(message: $e->getMessage());
		}

		return new JSONResponse(data: $saved->jsonSerialize(), statusCode: Http::STATUS_CREATED);
	}//end savedCase()

	/**
	 * The case payload without framework-injected keys and without the caller's identity.
	 *
	 * `saveObject()` resolves its target from the payload (`@self.id` first,
	 * then `id`) and the write is PUT-semantic, so a create carrying either
	 * would overwrite an existing case and null every field it omitted. This
	 * endpoint creates.
	 *
	 * @param array<string, mixed> $body The request parameters.
	 *
	 * @return array<string, mixed> The case payload.
	 */
	private static function withoutIdentity(array $body): array {
		$self = (array)($body['@self'] ?? []);
		unset($self['id'], $self['uuid']);
		unset($body['_route'], $body['id'], $body['uuid'], $body['@self']);
		if ($self !== []) {
			$body['@self'] = $self;
		}

		return $body;
	}//end withoutIdentity()

	/**
	 * Stamp the art-12(3) base deadline on a new case that carries none.
	 *
	 * A case created with a `receivedAt` and no `dueAt` gets `dueAt` =
	 * receivedAt + one month (DataSubjectDeadline). Without it the case's
	 * days-remaining, overdue flag and escalation tier have nothing to count
	 * from, so the Cases tab showed no deadline and never flagged a case
	 * overdue. A `dueAt` the caller sent is kept; an unparseable `receivedAt`
	 * is left for the schema validation to refuse.
	 *
	 * @param array<string, mixed> $body The case payload.
	 *
	 * @return array<string, mixed> The payload, with `dueAt` when derivable.
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md#scenario-a-new-data-subject-request-starts-in-the-received-state
	 */
	private function withLegalDeadline(array $body): array {
		$receivedAt = $body['receivedAt'] ?? null;
		if (empty($body['dueAt']) === false || is_string($receivedAt) === false || $receivedAt === '') {
			return $body;
		}

		try {
			$received = new DateTimeImmutable($receivedAt);
		} catch (Throwable) {
			return $body;
		}

		$body['dueAt'] = (new DataSubjectDeadline())->computeDueAt(receivedAt: $received)->format(DATE_ATOM);
		return $body;
	}//end withLegalDeadline()

	/**
	 * POST /api/gdpr/cases/{id}/transition — run a declared lifecycle transition.
	 *
	 * The `action` param names the transition (e.g. `assign`, `collectEvidence`,
	 * `draftDenial`, `finaliseDenial`). `finaliseDenial` passes through the
	 * denial-finalise guard on save. Case-scoped + object-RBAC gated.
	 *
	 * @param string $id The case uuid.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/dsar-case-api/spec.md
	 */
	public function transition(string $id): JSONResponse {
		$guard = $this->guardCase(caseUuid: $id);
		if ($guard !== null) {
			return $guard;
		}

		$action = (string)($this->request->getParam(key: 'action') ?? '');
		if ($action === '') {
			return $this->badRequest(message: 'A transition "action" is required.');
		}

		return $this->runTransition(id: $id, action: $action);
	}//end transition()

	/**
	 * Run one transition; a guard denial or an illegal transition answers 403.
	 *
	 * @param string $id     The case uuid.
	 * @param string $action The transition.
	 *
	 * @return JSONResponse The saved case, or the 403.
	 */
	private function runTransition(string $id, string $action): JSONResponse {
		try {
			$saved = $this->transitionEngine->transition(objectId: $id, action: $action);
		} catch (Throwable $e) {
			// Guard denial / illegal transition surface as 403.
			return new JSONResponse(
				data: ['error' => $e->getMessage()],
				statusCode: Http::STATUS_FORBIDDEN
			);
		}

		return new JSONResponse(data: $saved->jsonSerialize());
	}//end runTransition()

	/**
	 * POST /api/gdpr/cases/{id}/evidence — trigger evidence harvest for a case.
	 *
	 * @param string $id The case uuid.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/dsar-evidence-collection/spec.md
	 */
	public function evidence(string $id): JSONResponse {
		$guard = $this->guardCase(caseUuid: $id);
		if ($guard !== null) {
			return $guard;
		}

		try {
			$result = $this->harvestService->harvest(caseUuid: $id);
		} catch (Throwable $e) {
			return $this->badRequest(message: $e->getMessage());
		}

		return new JSONResponse(data: $result);
	}//end evidence()

	/**
	 * POST /api/gdpr/cases/{id}/redactions — apply a field-level redaction.
	 *
	 * @param string $id The case uuid.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/dsar-redaction-write/spec.md
	 */
	public function redact(string $id): JSONResponse {
		$guard = $this->guardCase(caseUuid: $id);
		if ($guard !== null) {
			return $guard;
		}

		$redaction = $this->requestedRedaction();
		if ($redaction instanceof JSONResponse) {
			return $redaction;
		}

		return $this->appliedRedaction(id: $id, redaction: $redaction);
	}//end redact()

	/**
	 * Apply one redaction; a refusal answers 400.
	 *
	 * @param string         $id        The case uuid.
	 * @param FieldRedaction $redaction The redaction.
	 *
	 * @return JSONResponse The result, or the 400.
	 */
	private function appliedRedaction(string $id, FieldRedaction $redaction): JSONResponse {
		try {
			$result = $this->redactionService->applyRedaction(caseUuid: $id, redaction: $redaction);
		} catch (Throwable $e) {
			return $this->badRequest(message: $e->getMessage());
		}

		return new JSONResponse(data: $result);
	}//end appliedRedaction()

	/**
	 * The field redaction the request asks for.
	 *
	 * @return FieldRedaction|JSONResponse The redaction, or a 400 when the field or ground is missing
	 */
	private function requestedRedaction(): FieldRedaction|JSONResponse {
		$field = (string)($this->request->getParam(key: 'field') ?? '');
		$after = (string)($this->request->getParam(key: 'after') ?? '');
		$ground = (string)($this->request->getParam(key: 'ground') ?? '');
		if ($field === '' || $ground === '') {
			return $this->badRequest(message: 'Both "field" and "ground" are required.');
		}

		return new FieldRedaction(field: $field, after: $after, ground: $ground);
	}//end requestedRedaction()

	/**
	 * POST /api/gdpr/cases/{id}/bundle — generate the signed export bundle.
	 *
	 * Returns the bundle metadata + a one-time download token (not the bytes).
	 *
	 * @param string $id The case uuid.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/dsar-export-bundle/spec.md
	 */
	public function generateBundle(string $id): JSONResponse {
		$guard = $this->guardCase(caseUuid: $id);
		if ($guard !== null) {
			return $guard;
		}

		try {
			$result = $this->bundleService->generate(caseUuid: $id);
		} catch (Throwable $e) {
			return $this->badRequest(message: $e->getMessage());
		}

		return new JSONResponse(data: $result, statusCode: Http::STATUS_CREATED);
	}//end generateBundle()

	/**
	 * GET /api/gdpr/cases/{id}/bundle/download — one-time secure download.
	 *
	 * Requires the one-time `token` param; the token is burned on first success
	 * so a replay is refused. Authenticated + case-scoped (never `@PublicPage`).
	 * `@NoCSRFRequired` because this is a browser navigation download that
	 * cannot carry a CSRF token — auth + case scope + one-time token remain.
	 *
	 * @param string $id The case uuid.
	 *
	 * @return DataDownloadResponse|JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/dsar-export-bundle/spec.md
	 */
	public function downloadBundle(string $id) {
		$denied = ($this->requireAuthenticated() ?? $this->downloadScopeRefusal(caseUuid: $id));
		if ($denied !== null) {
			return $denied;
		}

		$token = (string)($this->request->getParam(key: 'token') ?? '');
		return self::bundleDownload(id: $id, bundle: $this->bundleService->download(caseUuid: $id, token: $token));
	}//end downloadBundle()

	/**
	 * The bundle as a download, or a 403 when the token gave none.
	 *
	 * @param string            $id     The case uuid.
	 * @param SignedBundle|null $bundle The bundle the token gave.
	 *
	 * @return DataDownloadResponse|JSONResponse The download, or the 403.
	 */
	private static function bundleDownload(string $id, ?SignedBundle $bundle): DataDownloadResponse|JSONResponse {
		if ($bundle === null) {
			return new JSONResponse(
				data: ['error' => 'Invalid, expired, or already-used download token.'],
				statusCode: Http::STATUS_FORBIDDEN
			);
		}

		return new DataDownloadResponse(
			$bundle->getBytes(),
			'dsar-case-' . $id . '.pdf',
			$bundle->getMimeType()
		);
	}//end bundleDownload()

	/**
	 * Case-scope a download: the token is bound to this case AND the caller
	 * must pass the case-level access control. Either failing answers the same
	 * 404, so a download reveals nothing about a case the caller may not see.
	 *
	 * @param string $caseUuid The case uuid from the route.
	 *
	 * @return JSONResponse|null The 404, or null when the caller may download.
	 */
	private function downloadScopeRefusal(string $caseUuid): ?JSONResponse {
		$case = $this->accessor->load(caseUuid: $caseUuid);
		if ($case === null || $this->accessControl->mayAct(case: $case->getObject()) === false) {
			return $this->notFoundOrDenied();
		}

		return null;
	}//end downloadScopeRefusal()

	/**
	 * GET /api/gdpr/cases/{id}/dossier — assemble the regulator dossier.
	 *
	 * @param string $id The case uuid.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/dsar-export-bundle/spec.md
	 */
	public function dossier(string $id): JSONResponse {
		$guard = $this->guardCase(caseUuid: $id);
		if ($guard !== null) {
			return $guard;
		}

		try {
			$result = $this->bundleService->assembleRegulatorDossier(caseUuid: $id);
		} catch (Throwable $e) {
			return $this->badRequest(message: $e->getMessage());
		}

		return new JSONResponse(data: $result);
	}//end dossier()

	/**
	 * POST /api/gdpr/cases/{id}/verify-identity — verify the data-subject's
	 * identity via the pack-selected identity-verify seam provider.
	 *
	 * Resolves the provider named by the case's active `dsarPolicyPack`
	 * `identityVerifyProvider` selector through {@see IdentityVerifyRegistryInterface}
	 * (never a hardcoded provider) and runs it. Resolution is FAIL-CLOSED: an
	 * unset/unknown selector resolves to the OR default that returns `needs-more`
	 * (never `verified`), so a missing provider can never pass identity
	 * verification (ADR-005 / CWE-863). The three-state result is recorded on the
	 * case and returned to the caller so the case flow can drive its transition.
	 *
	 * @param string $id The case uuid.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/dsar-identity-verify-seam/spec.md
	 */
	public function identityVerify(string $id): JSONResponse {
		$case = $this->actionableCase(caseUuid: $id);
		if ($case instanceof JSONResponse) {
			return $case;
		}

		$data = $case->getObject();

		$result = $this->verifiedIdentity(caseUuid: $id, data: $data);

		// Record the three-state outcome on the case (audited via the accessor).
		// A failed save does not undo the verification DECISION: it is answered
		// as a 400 rather than pretending the case verified.
		$data['identityVerification'] = $result->toArray();
		$failure = $this->saveFailure(case: $case, data: $data);
		if ($failure !== null) {
			return $this->unsavedOutcome(message: $failure, status: $result->getStatus());
		}

		return new JSONResponse(data: $result->toArray());
	}//end identityVerify()

	/**
	 * Run the identity-verify provider the case's active pack selects.
	 *
	 * Resolved from the active pack selector through the registry — never a
	 * hardcoded provider. resolve() ALWAYS returns a provider (the fail-closed
	 * default when unset/unknown), so there is no null branch to (mis)treat as
	 * "verified".
	 *
	 * @param string               $caseUuid The case uuid.
	 * @param array<string, mixed> $data     The case data.
	 *
	 * @return IdentityVerifyResult The three-state outcome.
	 */
	private function verifiedIdentity(string $caseUuid, array $data): IdentityVerifyResult {
		$selectorId = $this->packResolver->identityVerifyProviderId(case: $data);
		$provider = $this->identityRegistry->resolve(selectorId: $selectorId);

		return $provider->verify(caseUuid: $caseUuid, case: $data);
	}//end verifiedIdentity()

	/**
	 * POST /api/gdpr/cases/{id}/escalate — escalate the case to a supervisory
	 * authority via the pack-selected regulator-escalate seam provider.
	 *
	 * Resolves the provider named by the case's active `dsarPolicyPack`
	 * `regulatorEscalateProvider` selector through {@see RegulatorEscalateRegistryInterface}
	 * (never a hardcoded provider) and runs it. Resolution is FAIL-CLOSED: an
	 * unset/unknown selector resolves to the OR default that REFUSES (never a
	 * silent success), so a case is never recorded as escalated when the seam is
	 * unbound (ADR-005 / CWE-863). Only an `escalated` outcome writes the
	 * `regulatorReference` that the dossier/denial-finalise gate reads.
	 *
	 * @param string $id The case uuid.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/dsar-regulator-escalate-seam/spec.md
	 */
	public function escalate(string $id): JSONResponse {
		$case = $this->actionableCase(caseUuid: $id);
		if ($case instanceof JSONResponse) {
			return $case;
		}

		$data = $case->getObject();

		$result = $this->escalation(caseUuid: $id, data: $data);
		$failure = $this->saveFailure(case: $case, data: $this->withEscalation(data: $data, result: $result));
		if ($failure !== null) {
			return $this->unsavedOutcome(message: $failure, status: $result->getStatus());
		}

		return new JSONResponse(data: $result->toArray());
	}//end escalate()

	/**
	 * Run the regulator-escalate provider the case's active pack selects.
	 *
	 * Resolved through the registry, never hardcoded; an unset or unknown
	 * selector resolves to the default that refuses.
	 *
	 * @param string               $caseUuid The case uuid.
	 * @param array<string, mixed> $data     The case data.
	 *
	 * @return RegulatorEscalateResult The escalation outcome.
	 */
	private function escalation(string $caseUuid, array $data): RegulatorEscalateResult {
		$selectorId = $this->packResolver->regulatorEscalateProviderId(case: $data);
		$provider = $this->regulatorRegistry->resolve(selectorId: $selectorId);

		return $provider->escalate(caseUuid: $caseUuid, case: $data);
	}//end escalation()

	/**
	 * The case data with the escalation outcome recorded.
	 *
	 * Only a positive escalation writes the regulatorReference the
	 * denial-finalise gate + dossier consume — a refusal MUST NOT mint or claim
	 * a reference.
	 *
	 * @param array<string, mixed>    $data   The case data
	 * @param RegulatorEscalateResult $result The escalation outcome
	 *
	 * @return array<string, mixed> The data to save
	 */
	private function withEscalation(array $data, RegulatorEscalateResult $result): array {
		$data['regulatorEscalation'] = $result->toArray();
		if ($result->isEscalated() === true && $result->getReference() !== '') {
			$data['regulatorReference'] = $result->getReference();
		}

		return $data;
	}//end withEscalation()

	/**
	 * A case the caller may act on, loaded for the action.
	 *
	 * @param string $caseUuid The case
	 *
	 * @return ObjectEntity|JSONResponse The case, or the guard's refusal / the 404
	 */
	private function actionableCase(string $caseUuid): ObjectEntity|JSONResponse {
		$guard = $this->guardCase(caseUuid: $caseUuid);
		if ($guard !== null) {
			return $guard;
		}

		$case = $this->accessor->load(caseUuid: $caseUuid);
		if ($case === null) {
			return $this->notFoundOrDenied();
		}

		return $case;
	}//end actionableCase()

	/**
	 * Save an outcome on the case.
	 *
	 * @param ObjectEntity         $case The case
	 * @param array<string, mixed> $data The case data with the outcome recorded
	 *
	 * @return string|null Why the save failed, or null when it was saved
	 */
	private function saveFailure(ObjectEntity $case, array $data): ?string {
		try {
			$this->accessor->save(case: $case, data: $data);
		} catch (Throwable $e) {
			return $e->getMessage();
		}

		return null;
	}//end saveFailure()

	/**
	 * A 400 carrying the reason.
	 *
	 * @param string $message Why the request was refused
	 *
	 * @return JSONResponse
	 */
	private function badRequest(string $message): JSONResponse {
		return new JSONResponse(
			data: ['error' => $message],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end badRequest()

	/**
	 * The answer to an outcome that was decided but could not be saved.
	 *
	 * @param string $message Why the save failed
	 * @param string $status  The decided outcome
	 *
	 * @return JSONResponse 400 with the message and the decided status
	 */
	private function unsavedOutcome(string $message, string $status): JSONResponse {
		return new JSONResponse(
			data: ['error' => $message, 'status' => $status],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end unsavedOutcome()

	/**
	 * The 404 for a case that is absent or that the caller may not see — indistinguishable (no oracle).
	 *
	 * @return JSONResponse 404
	 */
	private function notFoundOrDenied(): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Not found or not authorised.'],
			statusCode: Http::STATUS_NOT_FOUND
		);
	}//end notFoundOrDenied()

	/**
	 * Reject anonymous callers before any case is read or written.
	 *
	 * @return JSONResponse|null A 401 response when unauthenticated, else null.
	 */
	private function requireAuthenticated(): ?JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(
				data: ['error' => 'Authentication required.'],
				statusCode: Http::STATUS_UNAUTHORIZED
			);
		}

		return null;
	}//end requireAuthenticated()

	/**
	 * Per-object RBAC + case-level access guard shared by every acting method.
	 *
	 * Loads the case under the caller's object RBAC (null when absent OR
	 * unauthorised — no enumeration oracle) and then applies the case-level
	 * access-control check (handler-scopes-own + officer-override, fail closed).
	 * Returns a response to short-circuit on denial, or null to proceed.
	 *
	 * @param string $caseUuid The case uuid from the route.
	 *
	 * @return JSONResponse|null Denial response, or null when the caller may act.
	 */
	private function guardCase(string $caseUuid): ?JSONResponse {
		return ($this->requireAuthenticated() ?? $this->caseAccessRefusal(caseUuid: $caseUuid));
	}//end guardCase()

	/**
	 * The refusal for a case the caller may not act on, or null when they may.
	 *
	 * @param string $caseUuid The case uuid from the route.
	 *
	 * @return JSONResponse|null The 404 for an absent or unseen case, the 403 for one the caller may see but not act on, or null.
	 */
	private function caseAccessRefusal(string $caseUuid): ?JSONResponse {
		$case = $this->accessor->load(caseUuid: $caseUuid);
		if ($case === null) {
			// Absent OR object-RBAC-denied — indistinguishable (no oracle).
			return $this->notFoundOrDenied();
		}

		if ($this->accessControl->mayAct(case: $case->getObject()) === false) {
			return new JSONResponse(
				data: ['error' => 'You are not authorised to act on this case.'],
				statusCode: Http::STATUS_FORBIDDEN
			);
		}

		return null;
	}//end caseAccessRefusal()
}//end class
