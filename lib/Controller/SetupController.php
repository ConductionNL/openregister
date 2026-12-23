<?php
/**
 * Openregister SetupController.
 *
 * The ADR-042 first-time setup contract, in its smallest honest form:
 *
 *   GET  /api/setup/status            per-step state
 *   POST /api/setup/action/{actionId} run a privileged server-side action
 *
 * This app declares no configuration of its own yet, so the wizard orients and
 * offers the demo data the app ALREADY ships — a dataset generated from its own
 * schemas that no operator could previously reach. It deliberately does not
 * invent configuration steps: a wizard that asks questions the app does not act
 * on is worse than none.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\SetupControllerServices;
use OCA\OpenRegister\Kernel\Contracts\AdminSettingDelegation;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Service\DemoDataServiceInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRunOptions;

/**
 * First-time setup wizard endpoints.
 *
 * @spec exclude First-time-setup action dispatch; ADR-042 contract, no per-app behavioural spec.
 */
class SetupController extends Controller {
	/**
	 * Setup contract version; matches manifest.setup.version.
	 *
	 * @var integer
	 */
	private const SETUP_VERSION = 1;

	/**
	 * App-config key recording that the demo-data step was DEALT WITH.
	 *
	 * Not "objects exist": an operator who declines has finished the step, and
	 * re-offering the import on every visit would make "no thanks" impossible to
	 * express. Since @conduction/nextcloud-vue 2.21 that also matters visually —
	 * an OUTSTANDING OPTIONAL step opens the wizard over every page
	 * (nextcloud-vue#806), so a step that can never be marked done is a dialog
	 * that never closes.
	 *
	 * @var string
	 */
	private const DEMO_DECIDED_KEY = 'demo_data_decided';

	/**
	 * The step's status for a set that was not queued, by its start outcome; any other outcome is a 400.
	 *
	 * @var array<string, int>
	 */
	private const EXAMPLE_SET_STATUS = [
		'busy'        => Http::STATUS_CONFLICT,
		'unknown-set' => Http::STATUS_NOT_FOUND,
	];

	/**
	 * App-config key holding the dataset the operator picked.
	 *
	 * The wizard's `choice` step writes it through `POST /api/setup/config`.
	 * Each card's Load button posts `{ dataset }` to the `load-demo-data`
	 * action, which stores the same key once the load succeeds, so both routes
	 * land in one place (`loadAction` on the step, wizard-dataset-card-load).
	 *
	 * @var string
	 */
	private const DATASET_KEY = 'demo_dataset';

	/**
	 * Records the demo-data decision.
	 *
	 * @var IAppConfig
	 */
	private readonly IAppConfig $appConfig;

	/**
	 * Records a failed import.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Imports the shipped demo dataset.
	 *
	 * @var DemoDataServiceInterface
	 */
	private readonly DemoDataServiceInterface $demoDataService;

	/**
	 * Lists and starts the story example sets (example-set-admin-http).
	 *
	 * @var ExampleSetAdminServiceInterface|null
	 */
	private readonly ?ExampleSetAdminServiceInterface $exampleSets;

	/**
	 * Constructor.
	 *
	 * @param IRequest                $request  The request.
	 * @param SetupControllerServices              $services    The controller's collaborators.
	 * @param ExampleSetAdminServiceInterface|null $exampleSets Lists and starts the story example sets.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		SetupControllerServices $services,
		?ExampleSetAdminServiceInterface $exampleSets=null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->appConfig = $services->appConfig;
		$this->logger = $services->logger;
		$this->demoDataService = $services->demoDataService;
		$this->exampleSets     = $exampleSets;
	}//end __construct()

	/**
	 * Report per-step setup status for the wizard.
	 *
	 * `completed` is deliberately TRUE: this app declares no REQUIRED step, so
	 * setup must never gate the app. The demo-data step is reported so the wizard
	 * can stop asking once it has an answer.
	 *
	 * @return JSONResponse The status document.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	#[AuthorizedAdminSetting(AdminSettingDelegation::OPEN_REGISTER_ADMIN)]
	public function status(): JSONResponse {
		$demoDecided = $this->appConfig->getValueString(AppIdentity::APP_ID, self::DEMO_DECIDED_KEY, '') !== '';
		$picked      = $this->appConfig->getValueString(AppIdentity::APP_ID, self::DATASET_KEY, '');

		return new JSONResponse(
			data: [
				'version'   => self::SETUP_VERSION,
				'completed' => true,
				// The choice step reads its options from here: it declares
				// `optionsSource: datasets` and no options of its own, so a
				// dataset missing from this list is a dataset nobody can pick.
				'datasets'  => $this->demoDataService->listChoices(),
				// The story example sets the enabled apps ship, loaded or not,
				// with their last run, for the wizard's example-set step.
				'exampleSets' => $this->exampleSetRows(),
				'steps'     => $this->steps(demoAnswered: ($demoDecided === true || $picked !== '')),
			]
		);

	}//end status()

	/**
	 * The per-step state the status document reports.
	 *
	 * Every id of `manifest.setup.steps`, asserted by the status contract
	 * test: a step the server never reports stays open, and an open step
	 * reopens the wizard on every page.
	 *
	 * @param bool $demoAnswered Answered once a card was picked ("None"
	 *                           included) or a load ran. A pick without a load
	 *                           still counts: a wizard that predates
	 *                           `loadAction` can only record the pick.
	 *
	 * @return array<string, array{done: bool}> The steps.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function steps(bool $demoAnswered): array {
		return [
			'welcome'      => ['done' => true],
			'demo-data'    => ['done' => $demoAnswered],
			// Optional: answered by loading or skipping a set, like the dataset step.
			'example-sets' => ['done' => $demoAnswered],
			'done'         => ['done' => true],
		];

	}//end steps()

	/**
	 * Persist the wizard's `choice` answer.
	 *
	 * @return JSONResponse `{ success, config }`.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	#[AuthorizedAdminSetting(AdminSettingDelegation::OPEN_REGISTER_ADMIN)]
	public function saveConfig(): JSONResponse {
		// 🔴 ONE NAMED KEY, NEVER A CALLER-SUPPLIED ONE. The body arrives from
		// the browser and this app's own settings share the appconfig namespace,
		// so looping over the posted keys would let this endpoint write any of
		// them. The key is written in the source; only its value comes from the
		// request.
		$value = $this->request->getParam(self::DATASET_KEY);
		if ($value === null) {
			return new JSONResponse(data: ['success' => true, 'config' => []]);
		}

		$submitted = $this->firstSubmitted(value: $value);
		$refusal   = $this->refuseDataset(value: $submitted);
		if ($refusal !== null) {
			return $refusal;
		}

		$datasetId = (string)$submitted;
		$this->appConfig->setValueString(AppIdentity::APP_ID, self::DATASET_KEY, $datasetId);

		return new JSONResponse(data: ['success' => true, 'config' => [self::DATASET_KEY => $datasetId]]);

	}//end saveConfig()

	/**
	 * The single answer of a posted choice.
	 *
	 * The step is not `multiple`, but the wizard's contract allows a list, so
	 * both shapes are read rather than one of them reaching `(string)`.
	 *
	 * @param mixed $value The posted value.
	 *
	 * @return mixed The value, or the first element of a list.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function firstSubmitted(mixed $value): mixed {
		if (is_array($value) === true) {
			return ($value[0] ?? null);
		}

		return $value;

	}//end firstSubmitted()

	/**
	 * Run a privileged server-side setup action.
	 *
	 * Admin-only by Nextcloud's default for an un-attributed method.
	 *
	 * @param string $actionId One of `load-demo-data` | `install-demo-data` | `skip-demo-data` | `load-example-set` |
	 *                         `skip-example-set` | `remove-example-set` | `dismiss-setup`.
	 *
	 * @return JSONResponse `{ success, message }`.
	 *
	 * @spec exclude Setup action dispatch; ADR-042 contract, no per-app behavioural spec.
	 */
	#[AuthorizedAdminSetting(AdminSettingDelegation::OPEN_REGISTER_ADMIN)]
	public function runAction(string $actionId): JSONResponse {
		$handler = ($this->actionHandlers(actionId: $actionId)[$actionId] ?? null);
		if ($handler === null) {
			return new JSONResponse(
				data: ['success' => false, 'message' => 'Unknown setup action: ' . $actionId],
				statusCode: Http::STATUS_NOT_FOUND,
			);
		}

		return $handler();

	}//end runAction()

	/**
	 * The setup actions, by id, each as the call that answers it.
	 *
	 * `install-demo-data` is the id the step used before it asked WHICH
	 * dataset, and it still means "import the one this app ships". Kept so
	 * an older manifest, a runbook or a script that posts it keeps working.
	 *
	 * @param string $actionId The posted action id, which the dataset load echoes in its log.
	 *
	 * @return array<string, callable(): JSONResponse>
	 *
	 * @spec exclude Setup action dispatch; ADR-042 contract, no per-app behavioural spec.
	 */
	private function actionHandlers(string $actionId): array {
		$loadDataset = fn (): JSONResponse => $this->loadDataset(actionId: $actionId);
		$skip        = fn (): JSONResponse => $this->skipDemoData();

		return [
			'load-demo-data'     => $loadDataset,
			'install-demo-data'  => $loadDataset,
			'dismiss-setup'      => fn (): JSONResponse => $this->dismissSetup(),
			'skip-demo-data'     => $skip,
			'skip-example-set'   => $skip,
			'load-example-set'   => fn (): JSONResponse => $this->loadExampleSet(),
			'remove-example-set' => fn (): JSONResponse => $this->runExampleSets(action: 'remove'),
		];

	}//end actionHandlers()

	/**
	 * Queue an install (or, with `dryRun`, a check) of the posted story example sets.
	 *
	 * Takes the wizard step's `sets` list or a single `set`, with an optional
	 * `adopt` list. Each set runs as its own background job; the wizard reads
	 * the result and the passwords of new accounts, shown once, from
	 * `GET /api/example-sets/{set}/run`. Queuing is the answer to the step, as
	 * loading a dataset is.
	 *
	 * @return JSONResponse `{ success, message, preview, runs }`; 409 while a run of a set is queued or running.
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) A named constructor of the run options value object.
	 */
	private function loadExampleSet(): JSONResponse {
		$dryRun = filter_var($this->request->getParam('dryRun', false), FILTER_VALIDATE_BOOLEAN);
		$adopt  = array_values(array_map('strval', array_filter((array) $this->request->getParam('adopt', []), 'is_scalar')));

		$action = 'install';
		if ($dryRun === true) {
			$action = 'check';
		}

		// The same reading as a line of system config, so the wizard and the config trigger agree.
		$options = ExampleSetRunOptions::fromConfigEntry(
			entry: [
				'password'  => $this->request->getParam('password', ''),
				'daily'     => (filter_var($this->request->getParam('daily', false), FILTER_VALIDATE_BOOLEAN) === true),
				'hardening' => (filter_var($this->request->getParam('hardening', false), FILTER_VALIDATE_BOOLEAN) === true),
			]
		);

		return $this->runExampleSets(action: $action, adopt: $adopt, options: $options);

	}//end loadExampleSet()

	/**
	 * Queue one run per posted example set and answer the wizard step.
	 *
	 * @param string                    $action  One of the admin service's actions: `check`, `install` or `remove`.
	 * @param array<int, string>        $adopt   Existing account ids an install or check may use.
	 * @param ExampleSetRunOptions|null $options The password for new accounts and the daily mark of an install.
	 *
	 * @return JSONResponse `{ success, message, preview, runs }`; 202 when every set is queued.
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
	 */
	private function runExampleSets(string $action, array $adopt=[], ?ExampleSetRunOptions $options=null): JSONResponse {
		$sets = $this->postedSets();
		if ($this->exampleSets === null || $sets === []) {
			return $this->refusal(message: 'Name the example set to load.');
		}

		$started = $this->startExampleSets(sets: $sets, start: $this->exampleSetStarter(action: $action, adopt: $adopt, options: $options));

		if ($action === 'install' && $started['code'] === Http::STATUS_ACCEPTED) {
			$this->appConfig->setValueString(AppIdentity::APP_ID, self::DEMO_DECIDED_KEY, 'example-set');
		}

		return $this->exampleSetsResponse(started: $started);

	}//end runExampleSets()

	/**
	 * The call that starts one set's run with this action; a removal adopts no accounts.
	 *
	 * @param string                    $action  One of the admin service's actions: `check`, `install` or `remove`.
	 * @param array<int, string>        $adopt   Existing account ids an install or check may use.
	 * @param ExampleSetRunOptions|null $options The password for new accounts and the daily mark of an install.
	 *
	 * @return callable(string): array<string, mixed>
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
	 */
	private function exampleSetStarter(string $action, array $adopt, ?ExampleSetRunOptions $options=null): callable {
		if ($action === 'remove') {
			$adopt = [];
		}

		$exampleSets = $this->exampleSets;

		return static fn (string $set): array => $exampleSets->start(action: $action, set: $set, adopt: $adopt, options: $options);

	}//end exampleSetStarter()

	/**
	 * Start one run per set, collecting each answer, and the status of the first set that was not queued.
	 *
	 * @param array<int, string>                    $sets  The set ids, at least one.
	 * @param callable(string): array<string, mixed> $start Starts the run of one set.
	 *
	 * @return array{messages: array<int, string>, runs: array<string, mixed>, code: int}
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
	 */
	private function startExampleSets(array $sets, callable $start): array {
		$started = ['messages' => [], 'runs' => [], 'code' => Http::STATUS_ACCEPTED];
		foreach ($sets as $set) {
			$outcome = $start($set);
			$started['messages'][] = $outcome['message'];
			$started['runs'][$set] = $outcome['run'];
			$started['code']       = $this->exampleSetStatus(code: $started['code'], outcome: $outcome['outcome']);
		}

		return $started;

	}//end startExampleSets()

	/**
	 * The step's status after one more set: the first set that was not queued decides it.
	 *
	 * @param integer $code    The status so far.
	 * @param string  $outcome The outcome of this set's start.
	 *
	 * @return integer The status.
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
	 */
	private function exampleSetStatus(int $code, string $outcome): int {
		if ($outcome === 'queued' || $code !== Http::STATUS_ACCEPTED) {
			return $code;
		}

		return (self::EXAMPLE_SET_STATUS[$outcome] ?? Http::STATUS_BAD_REQUEST);

	}//end exampleSetStatus()

	/**
	 * The wizard step's answer to the started example sets.
	 *
	 * @param array{messages: array<int, string>, runs: array<string, mixed>, code: int} $started The started runs.
	 *
	 * @return JSONResponse `{ success, message, preview, runs, run }`.
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
	 */
	private function exampleSetsResponse(array $started): JSONResponse {
		$runs = $started['runs'];

		return new JSONResponse(
			data: [
				'success' => ($started['code'] === Http::STATUS_ACCEPTED),
				'message' => implode(' ', $started['messages']),
				'preview' => $started['messages'],
				'runs'    => $runs,
				// Kept for callers that post one `set` and read its run.
				'run'     => ($runs[array_key_first($runs)] ?? null),
			],
			statusCode: $started['code'],
		);

	}//end exampleSetsResponse()

	/**
	 * The set ids posted as the step's `sets` list or as a single `set`, without blanks or repeats.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
	 */
	private function postedSets(): array {
		$posted = $this->request->getParam('sets');
		if (is_array($posted) === false) {
			$posted = [$this->request->getParam('set')];
		}

		$sets = array_filter($posted, static fn ($set): bool => is_string($set) === true && $set !== '');

		return array_values(array_unique($sets));

	}//end postedSets()

	/**
	 * The example sets for the wizard step, each with the `name` the step shows.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
	 */
	private function exampleSetRows(): array {
		$rows = ($this->exampleSets?->sets() ?? []);
		foreach ($rows as $index => $row) {
			$rows[$index]['name'] = ($row['name'] ?? ucfirst((string) $row['id']));
		}

		return $rows;

	}//end exampleSetRows()

	/**
	 * Record that the wizard was closed or finished.
	 *
	 * DECLINING IS AN ANSWER — see DEMO_DECIDED_KEY.
	 *
	 * 🔴 AND IT ANSWERS *BOTH* STEPS. The wizard now has a choice step and a
	 * run-action step; closing only the second leaves the first outstanding,
	 * and CnAppRoot opens the wizard while ANY optional step is outstanding.
	 * CLOSING OR FINISHING THE WIZARD IS AN ANSWER TOO. The wizard records
	 * its own dismissal only in the browser's localStorage, so every other
	 * browser, device or cleared profile saw it open again on every page
	 * (live audit, 7 October 2026). The app posts this when the wizard is
	 * dismissed or finished; it never overwrites a pick or a load.
	 *
	 * @return JSONResponse `{ success, message }`.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function dismissSetup(): JSONResponse {
		if ($this->appConfig->getValueString(AppIdentity::APP_ID, self::DEMO_DECIDED_KEY, '') === '') {
			$this->appConfig->setValueString(AppIdentity::APP_ID, self::DEMO_DECIDED_KEY, 'dismissed');
		}

		return new JSONResponse(data: ['success' => true, 'message' => 'Setup was closed.']);

	}//end dismissSetup()

	/**
	 * Record the "None" answer: no dataset, and the step decided.
	 *
	 * @return JSONResponse `{ success, message }`.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function skipDemoData(): JSONResponse {
		$this->appConfig->setValueString(AppIdentity::APP_ID, self::DATASET_KEY, DemoDataServiceInterface::NONE_DATASET);
		$this->appConfig->setValueString(AppIdentity::APP_ID, self::DEMO_DECIDED_KEY, 'skipped');

		return new JSONResponse(data: ['success' => true, 'message' => 'No example data was loaded.']);

	}//end skipDemoData()

	/**
	 * Import the dataset a card's Load button posted as `dataset`, or the
	 * stored pick when nothing is posted.
	 *
	 * @param string $actionId The action that asked, which decides whether an
	 *                         unanswered choice is refused or means the shipped set.
	 *
	 * @return JSONResponse `{ success, message }`.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function loadDataset(string $actionId): JSONResponse {
		$picked = $this->pickedDataset(actionId: $actionId);
		if ($picked instanceof JSONResponse) {
			return $picked;
		}

		if ($picked === DemoDataServiceInterface::NONE_DATASET) {
			return $this->skipDemoData();
		}

		return $this->installDataset(picked: $picked);

	}//end loadDataset()

	/**
	 * Work out which dataset a load means, or refuse.
	 *
	 * @param string $actionId The action that asked.
	 *
	 * @return JSONResponse|string The dataset id, or the refusal.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function pickedDataset(string $actionId): JSONResponse|string {
		$picked = $this->postedOrStoredPick();
		if ($picked instanceof JSONResponse) {
			return $picked;
		}

		// The legacy id carries no answer, so it means the shipped dataset. A
		// caller that posts it has said which one by posting it.
		if ($actionId === 'install-demo-data' && $picked === '') {
			return DemoDataServiceInterface::DEMO_DATASET;
		}

		// 🔴 NO SILENT DEFAULT. Importing here because the operator clicked Run
		// one step early would plant example objects nobody asked for, which is
		// the failure this whole step exists to avoid.
		if ($picked === '') {
			return $this->refusal(message: 'Pick a dataset first.');
		}

		return $picked;

	}//end pickedDataset()

	/**
	 * The dataset the card posted, else the one stored a step earlier.
	 *
	 * The card's Load button names its dataset in the body. An older wizard
	 * posts nothing and relies on the choice stored a step earlier. Nothing
	 * is stored before the load succeeds: a failed load must leave the step
	 * open for an operator who asked for data and got none.
	 *
	 * @return JSONResponse|string The dataset id (possibly empty), or the refusal.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function postedOrStoredPick(): JSONResponse|string {
		$picked = $this->appConfig->getValueString(AppIdentity::APP_ID, self::DATASET_KEY, '');

		$posted = $this->request->getParam('dataset');
		if ($posted === null) {
			return $picked;
		}

		return ($this->refuseDataset(value: $posted) ?? (string)$posted);

	}//end postedOrStoredPick()

	/**
	 * Import the shipped demo data and record the pick.
	 *
	 * Reports the FAILURE rather than a quiet success: an operator who asked for
	 * demo data and got none must be told, which is why DemoDataService::install()
	 * throws instead of returning an empty result.
	 *
	 * @param string $picked The dataset being loaded.
	 *
	 * @return JSONResponse `{ success, message }`.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function installDataset(string $picked): JSONResponse {
		try {
			$imported = $this->demoDataService->install();
		} catch (\Throwable $e) {
			return $this->installFailed(exception: $e);
		}

		// Loading IS choosing the set, so the pick is recorded too.
		$this->appConfig->setValueString(AppIdentity::APP_ID, self::DATASET_KEY, $picked);
		$this->appConfig->setValueString(AppIdentity::APP_ID, self::DEMO_DECIDED_KEY, 'installed');

		return new JSONResponse(
			data: [
				'success' => true,
				'message' => 'Imported ' . $imported['objects'] . ' demo object(s).',
			]
		);

	}//end installDataset()

	/**
	 * Log a failed import and report it.
	 *
	 * @param \Throwable $exception Why the import failed.
	 *
	 * @return JSONResponse The 500 response.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function installFailed(\Throwable $exception): JSONResponse {
		$this->logger->error(
			'Setup install-demo-data failed: ' . $exception->getMessage(),
			['app' => AppIdentity::APP_ID, 'exception' => $exception]
		);

		return new JSONResponse(
			data: ['success' => false, 'message' => 'Could not import the demo data: ' . $exception->getMessage()],
			statusCode: Http::STATUS_INTERNAL_SERVER_ERROR,
		);

	}//end installFailed()

	/**
	 * Refuse a dataset id no dataset answers to.
	 *
	 * Shared by the choice step's config write and the card's Load button, so
	 * both refuse the same values with the same message.
	 *
	 * @param mixed $value The posted value.
	 *
	 * @return JSONResponse|null The refusal, or null when the dataset is known.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function refuseDataset(mixed $value): ?JSONResponse {
		if (is_scalar($value) === false) {
			return $this->refusal(message: 'A dataset is named by a string.');
		}

		$known = array_column($this->demoDataService->listChoices(), 'id');
		if (in_array((string)$value, $known, true) === true) {
			return null;
		}

		return $this->refusal(message: 'No dataset is called "' . (string)$value . '".');

	}//end refuseDataset()

	/**
	 * A 400 `{ success: false, message }` response.
	 *
	 * @param string $message What was wrong with the request.
	 *
	 * @return JSONResponse The refusal.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function refusal(string $message): JSONResponse {
		return new JSONResponse(
			data: ['success' => false, 'message' => $message],
			statusCode: Http::STATUS_BAD_REQUEST,
		);

	}//end refusal()
}//end class
