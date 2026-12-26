<?php

/**
 * OpenRegister Anonymisation Backend Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Anonymisation
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Anonymisation;

use OCA\OpenRegister\Kernel\Contracts\BackendStatement;

use OCA\OpenRegister\Exception\AnalyzeRequestRejectedException;
use OCA\OpenRegister\Kernel\Contracts\Compliance\AnonymisationInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FileSettingsReaderInterface;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Single source of truth for anonymisation backend selection and availability.
 *
 * Composes the effectiveMethod precedence rule (BackendMethodRule), the
 * AppAPI/IAppManager-based detection for OpenAnonymiser (OpenAnonymiserExApp),
 * the HTTP probe for Presidio (PresidioHealthProbe) and the probe-result cache. All consumers (in-process callers, the
 * OCS controller, the admin UI) MUST obtain state via getState().
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Anonymisation
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Aggregates several OCP services by design.
 */
class AnonymisationBackendService implements AnonymisationBackendServiceInterface, AnonymiserRequestInterface, AnonymisationInterface {
	/**
	 * The file-settings key the anonymisation block is stored under
	 * (FileSettingsHandler::ANONYMISATION_KEY; read here through the
	 * FileSettingsReaderInterface port, so the value is restated).
	 */
	private const ANONYMISATION_SETTINGS_KEY = 'anonymisation';

	/**
	 * Probe errors under which an installed OpenAnonymiser ExApp still counts as configured.
	 */
	private const EXAPP_CONFIGURED_ERRORS = [null, ProbeResult::ERROR_HTTP_5XX, ProbeResult::ERROR_HTTP_4XX];

	/**
	 * The OpenAnonymiser ExApp: detection and signed requests through AppAPI.
	 *
	 * @var OpenAnonymiserExApp
	 */
	private readonly OpenAnonymiserExApp $exApp;

	/**
	 * Probes the configured Presidio endpoint.
	 *
	 * @var PresidioHealthProbe
	 */
	private readonly PresidioHealthProbe $presidio;

	/**
	 * Reports an OpenAnonymiser connection test to integriq's connection registry.
	 *
	 * @var OpenAnonymiserConnectionReport
	 */
	private readonly OpenAnonymiserConnectionReport $openAnonymiserReport;

	/**
	 * The active and effective method precedence rule.
	 *
	 * @var BackendMethodRule
	 */
	private readonly BackendMethodRule $methodRule;

	/**
	 * The cached probe result of each backend.
	 *
	 * @var ProbeResultCache
	 */
	private readonly ProbeResultCache $probeCache;

	/**
	 * Reads what each backend is built from.
	 *
	 * @var DetectorVersionReader
	 */
	private readonly DetectorVersionReader $detectorVersions;

	/**
	 * The version records each backend has reported.
	 *
	 * @var DetectorVersionHistory
	 */
	private readonly DetectorVersionHistory $detectorHistory;

	/**
	 * App manager used for ExApp detection.
	 *
	 * @var IAppManager
	 */
	private readonly IAppManager $appManager;

	/**
	 * App configuration store.
	 *
	 * @var IAppConfig
	 */
	private readonly IAppConfig $appConfig;

	/**
	 * Reads the stored entity-recognition settings.
	 *
	 * @var FileSettingsReaderInterface
	 */
	private readonly FileSettingsReaderInterface $fileSettingsHandler;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param AnonymisationBackendPlatform      $platform      App manager, app config, cache factory and HTTP clients.
	 * @param AnonymisationBackendCollaborators $collaborators File settings, logger, connection reporter and pattern version.
	 */
	public function __construct(
		AnonymisationBackendPlatform $platform,
		AnonymisationBackendCollaborators $collaborators,
	) {
		$this->appManager          = $platform->appManager;
		$this->appConfig           = $platform->appConfig;
		$this->fileSettingsHandler = $collaborators->fileSettingsHandler;
		$this->logger              = $collaborators->logger;

		$cache = null;
		try {
			$cache = $platform->cacheFactory->createDistributed('openregister_anon_probe');
		} catch (Throwable $e) {
			$this->logger->warning('[AnonymisationBackendService] cache backend unavailable: ' . $e->getMessage());
		}

		$this->probeCache = new ProbeResultCache(cache: $cache, appConfig: $this->appConfig);
		$this->detectorVersions = new DetectorVersionReader(appManager: $this->appManager, patterns: $collaborators->patterns);
		$this->detectorHistory  = new DetectorVersionHistory(appConfig: $this->appConfig);
		$this->exApp            = new OpenAnonymiserExApp(appManager: $this->appManager, logger: $this->logger);
		$this->presidio         = new PresidioHealthProbe(clientService: $platform->clientService, fileSettingsHandler: $this->fileSettingsHandler);
		$this->methodRule       = new BackendMethodRule();
		$this->openAnonymiserReport = new OpenAnonymiserConnectionReport(connectionReporter: $collaborators->connectionReporter);
	}//end __construct()

	/**
	 * Resolve the full backend selection state.
	 *
	 * @return BackendState The fully-resolved state.
	 */
	#[\Override]
	public function getState(): BackendState {
		$settings = $this->fileSettingsHandler->getFileSettingsOnly();

		return $this->resolveState(
			enabled: (bool)($settings['entityRecognitionEnabled'] ?? false),
			stored: (string)($settings['entityRecognitionMethod'] ?? BackendState::METHOD_AUTO)
		);
	}//end getState()

	/**
	 * The backend selection state for the stored settings.
	 *
	 * @param bool   $enabled Whether entity recognition is enabled.
	 * @param string $stored  The stored entity-recognition method.
	 *
	 * @return BackendState The fully-resolved state.
	 */
	private function resolveState(bool $enabled, string $stored): BackendState {
		$backends = $this->atomicBackends();

		// Hybrid availability is the logical AND of its composed backends.
		$backends[BackendState::METHOD_HYBRID] = $this->buildHybridInfo(backends: $backends);

		$activeMethod    = $this->methodRule->activeMethod(stored: $stored, backends: $backends);
		$effectiveMethod = BackendState::METHOD_REGEX;
		if ($enabled === true) {
			$effectiveMethod = $this->methodRule->effectiveMethod(activeMethod: $activeMethod, backends: $backends);
		}

		return new BackendState(
			recognitionEnabled: $enabled,
			activeMethod: $activeMethod,
			effectiveMethod: $effectiveMethod,
			backends: $backends,
		);
	}//end resolveState()

	/**
	 * Probe the atomic backends (cached) and build their info records.
	 *
	 * @return array<string, mixed> The info record per atomic method.
	 */
	private function atomicBackends(): array {
		$probeMethods = [
			BackendState::METHOD_REGEX,
			BackendState::METHOD_PRESIDIO,
			BackendState::METHOD_OPENANONYMISER,
			BackendState::METHOD_LLM,
		];

		$backends = [];
		foreach ($probeMethods as $method) {
			$backends[$method] = $this->buildBackendInfo(method: $method, probe: $this->probe(method: $method));
		}

		return $backends;
	}//end atomicBackends()

	/**
	 * The method entity recognition actually uses now: the resolved state's effective method.
	 *
	 * @return string One of BackendState::METHODS.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/compliance.md
	 */
	#[\Override]
	public function effectiveMethod(): string {
		return $this->getState()->effectiveMethod;
	}//end effectiveMethod()

	/**
	 * Issue a fresh probe for a single method, bypassing and refreshing the cache.
	 *
	 * An OpenAnonymiser test also tells integriq's connection registry what it found.
	 *
	 * @param string $method One of BackendState::METHODS.
	 *
	 * @return ProbeResult The fresh probe result.
	 *
	 * @spec openspec/specs/app-connections/spec.md
	 */
	#[\Override]
	public function testConnection(string $method): ProbeResult {
		$result = $this->freshProbe(method: $method);
		$this->probeCache->write(method: $method, result: $result);

		if ($method === BackendState::METHOD_OPENANONYMISER) {
			$this->reportOpenAnonymiser(result: $result);
		}

		return $result;
	}//end testConnection()

	/**
	 * Tell integriq what an OpenAnonymiser connection test found.
	 *
	 * Only the explicit test reports. The cached probe behind getState() runs on
	 * page loads, and a report there would write integriq's row on every one.
	 *
	 * @param ProbeResult $result The fresh probe result.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/app-connections/spec.md
	 */
	private function reportOpenAnonymiser(ProbeResult $result): void {
		$this->openAnonymiserReport->report(result: $result);
	}//end reportOpenAnonymiser()

	/**
	 * Probe a method, consuming the cache when a fresh-enough entry exists.
	 *
	 * @param string $method One of BackendState::METHODS.
	 *
	 * @return ProbeResult The (possibly cached) probe result.
	 */
	public function probe(string $method): ProbeResult {
		$cached = $this->probeCache->read(method: $method);
		if ($cached !== null) {
			return $cached;
		}

		$result = $this->freshProbe(method: $method);
		$this->probeCache->write(method: $method, result: $result);

		return $result;
	}//end probe()

	/**
	 * Produce a fresh probe result for a method, ignoring the cache.
	 *
	 * @param string $method One of BackendState::METHODS.
	 *
	 * @return ProbeResult The fresh probe result.
	 */
	private function freshProbe(string $method): ProbeResult {
		$probes = [
			BackendState::METHOD_REGEX          => $this->reachableNow(...),
			BackendState::METHOD_OPENANONYMISER => $this->detectOpenAnonymiser(...),
			BackendState::METHOD_PRESIDIO       => $this->probePresidio(...),
			BackendState::METHOD_HYBRID         => $this->probeHybrid(...),
		];

		$probe = ($probes[$method] ?? null);
		if ($probe === null) {
			// LLM is deferred: report not-configured. Unknown methods behave the same.
			return $this->unreachable(error: ProbeResult::ERROR_NOT_CONFIGURED);
		}

		return $probe();
	}//end freshProbe()

	/**
	 * A reachable probe result without latency, stamped now.
	 *
	 * @return ProbeResult The reachable result.
	 */
	private function reachableNow(): ProbeResult {
		return new ProbeResult(reachable: true, latencyMs: 0, error: null, probedAt: $this->now());
	}//end reachableNow()

	/**
	 * Detect the OpenAnonymiser ExApp via AppAPI / IAppManager.
	 *
	 * Prefers the full `openanonymiser` variant over `openanonymiser_light` when
	 * both are enabled. Issues no external HTTP request.
	 *
	 * @return ProbeResult Reachable when a healthy ExApp is detected, else an error code.
	 */
	private function detectOpenAnonymiser(): ProbeResult {
		$error = $this->exApp->absenceError();
		if ($error !== null) {
			return $this->unreachable(error: $error);
		}

		return $this->reachableNow();
	}//end detectOpenAnonymiser()

	/**
	 * Resolve the app id of the active OpenAnonymiser ExApp.
	 *
	 * Prefers the full `openanonymiser` variant over `openanonymiser_light`.
	 * Returns null when AppAPI is absent or no variant is enabled.
	 *
	 * @return string|null The ExApp app id, or null.
	 */
	public function resolveActiveExAppId(): ?string {
		return $this->exApp->activeAppId();
	}//end resolveActiveExAppId()

	/**
	 * Issue a signed request to the active OpenAnonymiser ExApp via AppAPI.
	 *
	 * Uses `OCA\AppAPI\PublicFunctions::exAppRequest()`, resolved lazily so
	 * OpenRegister carries no hard dependency on AppAPI (ADR-017). ExApps reject
	 * unsigned requests, so a plain HTTP call to the internal host would fail —
	 * routing and auth headers are handled by AppAPI.
	 *
	 * @param AnonymiserCall $call The ExApp route (e.g. `/api/v1/analyze`), the request body parameters and the HTTP method.
	 *
	 * @return array<string, mixed>|null Decoded JSON response, or null on failure.
	 *
	 * @throws AnalyzeRequestRejectedException When the ExApp answers 4xx: it was reached and refused the request.
	 *
	 * @spec openspec/specs/app-connections/spec.md
	 */
	#[\Override]
	public function requestOpenAnonymiser(AnonymiserCall $call): ?array {
		return $this->exApp->request(call: $call);
	}//end requestOpenAnonymiser()

	/**
	 * Probe the configured Presidio endpoint over HTTP.
	 *
	 * @return ProbeResult Reachable with latency on success, else a mapped error code.
	 */
	private function probePresidio(): ProbeResult {
		return $this->presidio->probe();
	}//end probePresidio()

	/**
	 * An unreachable probe result, probed now.
	 *
	 * @param string   $error     One of the ProbeResult::ERROR_* codes.
	 * @param int|null $latencyMs The round trip when the backend answered, else null.
	 *
	 * @return ProbeResult The probe result.
	 */
	private function unreachable(string $error, ?int $latencyMs = null): ProbeResult {
		return new ProbeResult(
			reachable: false,
			latencyMs: $latencyMs,
			error: $error,
			probedAt: $this->now(),
		);
	}//end unreachable()

	/**
	 * Compose a hybrid probe result from its constituent backends.
	 *
	 * @return ProbeResult Reachable only when all composed backends are reachable.
	 */
	private function probeHybrid(): ProbeResult {
		$regex = $this->probe(method: BackendState::METHOD_REGEX);
		$presidio = $this->probe(method: BackendState::METHOD_PRESIDIO);
		$openAnonymiser = $this->probe(method: BackendState::METHOD_OPENANONYMISER);

		$reachable = ($regex->reachable === true && $presidio->reachable === true && $openAnonymiser->reachable === true);

		$error = null;
		if ($reachable === false) {
			$error = ($presidio->error ?? $openAnonymiser->error ?? ProbeResult::ERROR_NOT_CONFIGURED);
		}

		return new ProbeResult(reachable: $reachable, latencyMs: null, error: $error, probedAt: $this->now());
	}//end probeHybrid()

	/**
	 * Build a BackendInfo for an atomic method from its probe result.
	 *
	 * @param string $method The method enum value.
	 * @param ProbeResult $probe The probe result for the method.
	 *
	 * @return BackendInfo The availability/configuration record.
	 *
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-precision-and-recall-are-measured-over-a-named-corpus-and-published-with-the-detector-version-req-adi-002
	 */
	private function buildBackendInfo(string $method, ProbeResult $probe): BackendInfo {
		$detector = $this->detectorFor(method: $method, probe: $probe);

		return new BackendInfo(
			name: $method,
			configured: $this->isConfigured(method: $method, probe: $probe),
			probe: $probe,
			detector: $detector,
			statement: $this->statementFor(backend: $method),
			evaluation: (new DetectorEvaluationStore(appConfig: $this->appConfig))->reportFor(method: $method, current: $detector),
		);
	}//end buildBackendInfo()

	/**
	 * What a backend is built from. A reachable backend's record is noted in
	 * the version history at the probe moment, which dates a record that
	 * states no change day of its own; an unreachable one reports as it is.
	 *
	 * @param string      $method The backend method.
	 * @param ProbeResult $probe  The backend's latest probe.
	 *
	 * @return DetectorVersion
	 *
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-every-detection-backend-reports-what-it-is-built-from-req-adi-001
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-the-detector-says-when-it-last-changed-req-adi-004
	 */
	private function detectorFor(string $method, ProbeResult $probe): DetectorVersion {
		$exAppId = null;
		if ($method === BackendState::METHOD_OPENANONYMISER) {
			$exAppId = $this->resolveActiveExAppId();
		}

		$record = $this->detectorVersions->forMethod(method: $method, exAppId: $exAppId);
		if ($probe->reachable === false) {
			return $record;
		}

		return $this->detectorHistory->observe(backend: $method, record: $record, now: $probe->probedAt);
	}//end detectorFor()

	/**
	 * What a backend does with the text it is sent: the product's statement for
	 * the pattern backend and the internal ExApp, else the administrator's, or
	 * `unknown` until one is stored.
	 *
	 * @param string $backend The backend method.
	 *
	 * @return BackendStatement
	 *
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-training-use-and-retention-are-stated-per-backend-req-adi-003
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) BackendStatement is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function statementFor(string $backend): BackendStatement {
		$settings = $this->fileSettingsHandler->getFileSettingsOnly();
		$anonymisation = ($settings[self::ANONYMISATION_SETTINGS_KEY] ?? null);
		$statements = [];
		if (is_array($anonymisation) === true && is_array($anonymisation[BackendStatement::SETTINGS_KEY] ?? null) === true) {
			$statements = $anonymisation[BackendStatement::SETTINGS_KEY];
		}

		return BackendStatement::forBackend(
			backend: $backend,
			openAnonymiserSource: (string) ($settings['openAnonymiserSource'] ?? 'internal'),
			stored: ($statements[$backend] ?? null)
		);
	}//end statementFor()

	/**
	 * Build the hybrid BackendInfo from the composed atomic records.
	 *
	 * @param array<string, BackendInfo> $backends The already-built atomic records.
	 *
	 * @return BackendInfo The hybrid availability record.
	 */
	private function buildHybridInfo(array $backends): BackendInfo {
		$regex = $backends[BackendState::METHOD_REGEX];
		$presidio = $backends[BackendState::METHOD_PRESIDIO];
		$openAnonymiser = $backends[BackendState::METHOD_OPENANONYMISER];

		$available = ($regex->available === true && $presidio->available === true && $openAnonymiser->available === true);
		$configured = ($presidio->configured === true && $openAnonymiser->configured === true);

		$probe = new ProbeResult(reachable: $available, latencyMs: null, error: null, probedAt: $this->now());

		return new BackendInfo(
			name: BackendState::METHOD_HYBRID,
			configured: $configured,
			probe: $probe,
			detector: $this->detectorFor(method: BackendState::METHOD_HYBRID, probe: $probe),
			statement: $this->statementFor(backend: BackendState::METHOD_HYBRID),
		);
	}//end buildHybridInfo()

	/**
	 * Determine whether a method has usable configuration.
	 *
	 * @param string $method The method enum value.
	 * @param ProbeResult $probe The probe result for the method.
	 *
	 * @return bool True when the backend is configured.
	 */
	private function isConfigured(string $method, ProbeResult $probe): bool {
		if ($method === BackendState::METHOD_REGEX) {
			return true;
		}

		if ($method === BackendState::METHOD_OPENANONYMISER) {
			// An installed ExApp counts as configured; "not configured" maps to absent/AppAPI errors.
			return in_array($probe->error, self::EXAPP_CONFIGURED_ERRORS, true);
		}

		if ($method === BackendState::METHOD_PRESIDIO) {
			// Configured when an endpoint is set (i.e. the probe was not skipped as not-configured).
			return ($probe->error !== ProbeResult::ERROR_NOT_CONFIGURED);
		}

		// LLM is deferred and hybrid or unknown methods carry no configuration of their own.
		return false;
	}//end isConfigured()

	/**
	 * Current time as an ISO-8601 string.
	 *
	 * @return string The timestamp.
	 */
	private function now(): string {
		return gmdate('c');
	}//end now()
}//end class
