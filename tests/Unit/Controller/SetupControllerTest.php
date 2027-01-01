<?php

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\SetupController;
use OCA\OpenRegister\Controller\Support\SetupControllerServices;
use OCA\OpenRegister\Service\DemoDataService;
use OCP\IAppConfig;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * ADR-042 / ADR-111 setup contract.
 *
 * The assertions here are about what the wizard can OBSERVE. A step the status
 * document never mentions resolves to `done: false` forever, and an optional
 * step that can never be marked done keeps the wizard open over every page —
 * so "the step is reported" and "a decision closes it" are the contract, not
 * incidental detail.
 */
class SetupControllerTest extends TestCase {
	private IAppConfig $appConfig;
	private LoggerInterface $logger;
	private DemoDataService $demoData;
	private SetupController $controller;

	protected function setUp(): void {
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->demoData = $this->createMock(DemoDataService::class);

		$this->controller = new SetupController(
			$this->createMock(IRequest::class),
			new SetupControllerServices(
				$this->appConfig,
				$this->logger,
				$this->demoData
			)
		);
	}

	public function testStatusReportsEveryManifestStepId(): void {
		$this->appConfig->method('getValueString')->willReturn('');
		$this->demoData->method('listChoices')->willReturn([]);

		$data = $this->controller->status()->getData();

		// Absence is the defect this guards: a step the wizard is never told
		// about stays open, and an open step reopens the wizard on every page.
		// So the ids are read from the manifest the wizard renders, not listed
		// here by hand.
		$manifest = json_decode((string)file_get_contents(__DIR__ . '/../../../src/manifest.json'), true);
		$stepIds = array_column($manifest['setup']['steps'], 'id');
		$reported = array_values(array_keys($data['steps']));
		sort($stepIds);
		sort($reported);
		$this->assertSame($stepIds, $reported);

		$this->assertFalse($data['steps']['demo-data']['done']);
		// This app declares no REQUIRED step, so setup must never gate the app.
		$this->assertTrue($data['completed']);
		$this->assertSame(1, $data['version']);
	}

	public function testTheDatasetStepLoadsFromItsCards(): void {
		// One cards step with `loadAction` replaces the choice step plus the
		// run-action step that loaded the pick (wizard-dataset-card-load).
		$manifest = json_decode((string)file_get_contents(__DIR__ . '/../../../src/manifest.json'), true);
		$steps = array_column($manifest['setup']['steps'], null, 'id');

		$this->assertSame('load-demo-data', $steps['demo-data']['loadAction'] ?? null);
		$this->assertArrayNotHasKey('load-demo-data', $steps);
	}

	public function testStatusCarriesTheOptionListTheChoiceStepReads(): void {
		// 🔴 THIS RESPONSE *IS* THE OPTION LIST. The step declares
		// `optionsSource: datasets` and carries no options of its own, so a
		// dataset missing here is a dataset nobody can pick.
		$this->appConfig->method('getValueString')->willReturn('');
		$this->demoData->method('listChoices')->willReturn([
			['id' => 'none', 'label' => 'None', 'description' => 'Nothing.', 'objectCount' => 0, 'icon' => 'CloseCircleOutline'],
			['id' => 'demo', 'label' => 'Example data', 'description' => 'Sample values.', 'objectCount' => 66, 'icon' => 'DatabaseOutline'],
		]);

		$data = $this->controller->status()->getData();

		$this->assertSame(['none', 'demo'], array_column($data['datasets'], 'id'));
		// A card renders all three; an entry missing one renders a blank card.
		$this->assertSame('Sample values.', $data['datasets'][1]['description']);
		$this->assertSame(66, $data['datasets'][1]['objectCount']);
		$this->assertSame('DatabaseOutline', $data['datasets'][1]['icon']);
	}

	public function testChoosingNoneClosesTheStepWithoutRunningAnything(): void {
		// 🔴 THE DEFECT THIS FIXES. Every app in this fleet implemented
		// `skip-demo-data` and NO manifest step could reach it, so declining was
		// unsayable: the step stayed `done: false` and CnAppRoot reopened the
		// wizard over every page, for ever, unless the operator imported data
		// they did not want.
		$this->appConfig->method('getValueString')
			->willReturnCallback(static fn (string $app, string $key): string
				=> ($key === 'demo_dataset' ? 'none' : ''));
		$this->demoData->method('listChoices')->willReturn([]);

		$data = $this->controller->status()->getData();

		$this->assertTrue($data['steps']['demo-data']['done']);
		$this->assertArrayNotHasKey('load-demo-data', $data['steps']);
	}

	public function testTheChoiceIsPersisted(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturn('demo');
		$controller = new SetupController($request, new SetupControllerServices($this->appConfig, $this->logger, $this->demoData));
		$this->demoData->method('listChoices')->willReturn([
			['id' => 'none', 'label' => 'None', 'description' => '', 'objectCount' => 0, 'icon' => ''],
			['id' => 'demo', 'label' => 'Example data', 'description' => '', 'objectCount' => 66, 'icon' => ''],
		]);

		$this->appConfig->expects($this->once())
			->method('setValueString')
			->with('openregister', 'demo_dataset', 'demo');

		$data = $controller->saveConfig()->getData();

		$this->assertTrue($data['success']);
		$this->assertSame('demo', $data['config']['demo_dataset']);
	}

	public function testAnUnknownDatasetIsRejectedRatherThanStored(): void {
		// Storing it would leave the load step pointing at nothing, so the
		// failure would surface one step later with no clue why.
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturn('atlantis');
		$controller = new SetupController($request, new SetupControllerServices($this->appConfig, $this->logger, $this->demoData));
		$this->demoData->method('listChoices')->willReturn([
			['id' => 'none', 'label' => 'None', 'description' => '', 'objectCount' => 0, 'icon' => ''],
		]);

		$this->appConfig->expects($this->never())->method('setValueString');

		$response = $controller->saveConfig();

		$this->assertSame(400, $response->getStatus());
		$this->assertFalse($response->getData()['success']);
	}

	public function testPostingNothingIsNotAnAnswerAndStoresNothing(): void {
		// The wizard posts the whole config patch, so a step that has not been
		// answered posts no key at all. That is not an error and it is not a
		// choice either.
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturn(null);
		$controller = new SetupController($request, new SetupControllerServices($this->appConfig, $this->logger, $this->demoData));

		$this->appConfig->expects($this->never())->method('setValueString');

		$data = $controller->saveConfig()->getData();

		$this->assertTrue($data['success']);
		$this->assertSame([], $data['config']);
	}

	public function testAListIsAcceptedBecauseTheWizardContractAllowsOne(): void {
		// The step is not `multiple`, but the same endpoint serves steps that
		// are, so an array must not reach `(string)` and become "Array".
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturn(['demo']);
		$controller = new SetupController($request, new SetupControllerServices($this->appConfig, $this->logger, $this->demoData));
		$this->demoData->method('listChoices')->willReturn([
			['id' => 'demo', 'label' => 'Example data', 'description' => '', 'objectCount' => 1, 'icon' => ''],
		]);

		$this->appConfig->expects($this->once())
			->method('setValueString')
			->with('openregister', 'demo_dataset', 'demo');

		$this->assertTrue($controller->saveConfig()->getData()['success']);
	}

	public function testAValueThatIsNotAStringIsRefused(): void {
		// The body is whatever the browser posted. A nested array would
		// otherwise reach `(string)` and raise a fatal.
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturn([['demo']]);
		$controller = new SetupController($request, new SetupControllerServices($this->appConfig, $this->logger, $this->demoData));

		$this->appConfig->expects($this->never())->method('setValueString');

		$this->assertSame(400, $controller->saveConfig()->getStatus());
	}

	public function testChoosingNoneAndThenRunningImportsNothing(): void {
		// 🔴 THE LOAD STEP STILL RUNS AFTER "None". It must record the decision
		// and import nothing, rather than refusing: refusing would leave the
		// step open and reopen the wizard.
		$this->appConfig->method('getValueString')
			->willReturnCallback(static fn (string $app, string $key): string
				=> ($key === 'demo_dataset' ? 'none' : ''));
		$this->demoData->expects($this->never())->method('install');

		$data = $this->controller->runAction('load-demo-data')->getData();

		$this->assertTrue($data['success']);
		$this->assertStringContainsString('No example data', $data['message']);
	}

	public function testLoadingWithoutAChoiceRefusesRatherThanGuessing(): void {
		// 🔴 NO SILENT DEFAULT. Importing because the operator clicked Run one
		// step early would plant example objects nobody asked for.
		$this->appConfig->method('getValueString')->willReturn('');
		$this->demoData->expects($this->never())->method('install');

		$response = $this->controller->runAction('load-demo-data');

		$this->assertSame(400, $response->getStatus());
		$this->assertFalse($response->getData()['success']);
	}

	public function testTheLegacyActionStillImportsTheShippedDataset(): void {
		// `install-demo-data` was the id before the step asked WHICH dataset. A
		// runbook or script that still posts it must keep working, and it names
		// the shipped set by naming itself.
		$this->appConfig->method('getValueString')->willReturn('');
		$this->demoData->method('install')
			->willReturn(['objects' => 30, 'registers' => 1, 'schemas' => 4]);

		$data = $this->controller->runAction('install-demo-data')->getData();

		$this->assertTrue($data['success']);
		$this->assertStringContainsString('30', $data['message']);
	}

	public function testSkippingClosesBOTHStepsOrTheWizardNeverCloses(): void {
		// Declining must be persisted, otherwise the wizard re-offers the import
		// on every visit and "no thanks" is impossible to express.
		//
		// AND IT MUST ANSWER BOTH STEPS. Splitting the single `demo-data` step
		// into a choice plus a run-action gives the wizard two outstanding
		// steps, and CnAppRoot opens the wizard while ANY optional step is
		// outstanding — so closing only the second is the same bug in a new
		// shape.
		$written = [];
		$this->appConfig->method('setValueString')
			->willReturnCallback(static function (string $app, string $key, string $value) use (&$written): bool {
				$written[$key] = $value;

				return true;
			});

		$response = $this->controller->runAction('skip-demo-data');

		$this->assertTrue($response->getData()['success']);
		$this->assertSame('skipped', $written['demo_data_decided'] ?? null);
		$this->assertSame('none', $written['demo_dataset'] ?? null, 'skipping IS choosing none');
	}

	public function testUnknownActionIs404(): void {
		$response = $this->controller->runAction('not-an-action');

		$this->assertSame(404, $response->getStatus());
		$this->assertFalse($response->getData()['success']);
	}

	public function testLoadReportsHowMuchLanded(): void {
		$this->appConfig->method('getValueString')->willReturn('demo');
		$this->demoData->method('install')
			->willReturn(['objects' => 30, 'registers' => 1, 'schemas' => 4]);

		$written = [];
		$this->appConfig->method('setValueString')
			->willReturnCallback(static function (string $app, string $key, string $value) use (&$written): bool {
				$written[$key] = $value;

				return true;
			});

		$data = $this->controller->runAction('load-demo-data')->getData();

		$this->assertSame(['demo_dataset' => 'demo', 'demo_data_decided' => 'installed'], $written);

		$this->assertTrue($data['success']);
		// A success message that names no count cannot be told apart from an
		// import that wrote nothing — the defect this programme already shipped.
		$this->assertStringContainsString('30', $data['message']);
	}

	public function testAFailedLoadIsReportedAndLeavesTheStepUNDECIDED(): void {
		$this->appConfig->method('getValueString')->willReturn('demo');
		$this->demoData->method('install')
			->willThrowException(new RuntimeException('OpenRegister is not installed.'));

		// 🔴 THE POINT OF THIS TEST. Recording the decision here would close the
		// step for an operator who asked for demo data and received none: the
		// wizard would never offer it again, and nothing would have been
		// imported.
		$this->appConfig->expects($this->never())->method('setValueString');
		$this->logger->expects($this->once())->method('error');

		$response = $this->controller->runAction('load-demo-data');

		$this->assertSame(500, $response->getStatus());
		$this->assertFalse($response->getData()['success']);
		$this->assertStringContainsString('OpenRegister is not installed.', $response->getData()['message']);
	}

	/**
	 * Build a controller whose request carries the given body params.
	 *
	 * @param array<string, mixed> $params The posted body.
	 *
	 * @return SetupController
	 */
	private function controllerPosting(array $params): SetupController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')
			->willReturnCallback(static fn (string $key) => ($params[$key] ?? null));

		return new SetupController($request, new SetupControllerServices($this->appConfig, $this->logger, $this->demoData));
	}

	public function testTheCardPostsItsDatasetAndTheLoadRecordsTheChoice(): void {
		// The card's Load button posts `{ dataset }` to the step's
		// `loadAction`. Nothing was stored before: the card IS the choice.
		$this->appConfig->method('getValueString')->willReturn('');
		$this->demoData->method('listChoices')->willReturn([
			['id' => 'none', 'label' => 'None', 'description' => '', 'objectCount' => 0, 'icon' => ''],
			['id' => 'demo', 'label' => 'Example data', 'description' => '', 'objectCount' => 66, 'icon' => ''],
		]);
		$this->demoData->expects($this->once())->method('install')
			->willReturn(['objects' => 66, 'registers' => 1, 'schemas' => 4]);

		$written = [];
		$this->appConfig->method('setValueString')
			->willReturnCallback(static function (string $app, string $key, string $value) use (&$written): bool {
				$written[$key] = $value;

				return true;
			});

		$data = $this->controllerPosting(['dataset' => 'demo'])->runAction('load-demo-data')->getData();

		$this->assertTrue($data['success']);
		$this->assertStringContainsString('66', $data['message']);
		$this->assertSame(['demo_dataset' => 'demo', 'demo_data_decided' => 'installed'], $written);
	}

	public function testAnUnknownPostedDatasetIsRefusedAndNothingLoads(): void {
		$this->appConfig->method('getValueString')->willReturn('demo');
		$this->demoData->method('listChoices')->willReturn([
			['id' => 'none', 'label' => 'None', 'description' => '', 'objectCount' => 0, 'icon' => ''],
			['id' => 'demo', 'label' => 'Example data', 'description' => '', 'objectCount' => 66, 'icon' => ''],
		]);
		$this->demoData->expects($this->never())->method('install');
		$this->appConfig->expects($this->never())->method('setValueString');

		$response = $this->controllerPosting(['dataset' => 'atlantis'])->runAction('load-demo-data');

		$this->assertSame(400, $response->getStatus());
		$this->assertStringContainsString('atlantis', $response->getData()['message']);
	}

	public function testAFailedCardLoadStoresNothing(): void {
		// The pick is recorded only after a successful load, so a failed card
		// leaves the step open for an operator who asked for data.
		$this->appConfig->method('getValueString')->willReturn('');
		$this->demoData->method('listChoices')->willReturn([
			['id' => 'demo', 'label' => 'Example data', 'description' => '', 'objectCount' => 66, 'icon' => ''],
		]);
		$this->demoData->method('install')->willThrowException(new RuntimeException('OpenRegister is not installed.'));
		$this->appConfig->expects($this->never())->method('setValueString');

		$response = $this->controllerPosting(['dataset' => 'demo'])->runAction('load-demo-data');

		$this->assertSame(500, $response->getStatus());
	}

	/**
	 * 🔴 Closing the wizard is remembered on the server, not only in one browser.
	 *
	 * The wizard records a dismissal in localStorage, so on the live instance
	 * it opened again in every other browser. The app posts `dismiss-setup`
	 * and the status then reports the step done.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	public function testClosingTheWizardIsRememberedOnTheServer(): void {
		$store = [];
		$this->appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use (&$store): string {
				return ($store[$key] ?? $default);
			}
		);
		$this->appConfig->method('setValueString')->willReturnCallback(
			static function (string $app, string $key, string $value) use (&$store): bool {
				$store[$key] = $value;
				return true;
			}
		);
		$this->demoData->method('listChoices')->willReturn([]);

		$this->assertFalse($this->controller->status()->getData()['steps']['demo-data']['done']);

		$response = $this->controller->runAction('dismiss-setup');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('dismissed', ($store['demo_data_decided'] ?? null));
		$this->assertArrayNotHasKey('demo_dataset', $store);
		// Every later status read, in any browser, now reports the step done.
		$this->assertTrue($this->controller->status()->getData()['steps']['demo-data']['done']);
	}

	/**
	 * Closing the wizard after a load leaves the recorded load as it was.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	public function testClosingAfterALoadKeepsTheLoad(): void {
		$this->appConfig->method('getValueString')->willReturn('loaded');
		$this->appConfig->expects($this->never())->method('setValueString');

		$this->assertSame(200, $this->controller->runAction('dismiss-setup')->getStatus());
	}

	/**
	 * A card load and then a close: the load stays recorded exactly as the load wrote it.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	public function testClosingAfterACardLoadKeepsTheRecordedLoad(): void {
		$store = [];
		$this->appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use (&$store): string {
				return ($store[$key] ?? $default);
			}
		);
		$this->appConfig->method('setValueString')->willReturnCallback(
			static function (string $app, string $key, string $value) use (&$store): bool {
				$store[$key] = $value;
				return true;
			}
		);
		$this->demoData->method('listChoices')->willReturn([
			['id' => 'demo', 'label' => 'Example data', 'description' => '', 'objectCount' => 66, 'icon' => ''],
		]);
		$this->demoData->method('install')->willReturn(['objects' => 66, 'registers' => 1, 'schemas' => 4]);

		$this->assertSame(200, $this->controllerPosting(['dataset' => 'demo'])->runAction('load-demo-data')->getStatus());
		$loaded = $store;
		$this->assertSame(['demo_dataset' => 'demo', 'demo_data_decided' => 'installed'], $loaded);

		$this->assertSame(200, $this->controller->runAction('dismiss-setup')->getStatus());

		$this->assertSame($loaded, $store, 'the close changes nothing the load recorded');
		$this->assertTrue($this->controller->status()->getData()['steps']['demo-data']['done']);
	}

	/**
	 * A controller whose request answers the given params and which knows the example sets.
	 *
	 * @param array<string, mixed> $params
	 */
	private function withExampleSets(array $params, \OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface $sets): SetupController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default=null): mixed => ($params[$key] ?? $default));

		return new SetupController($request, new SetupControllerServices($this->appConfig, $this->logger, $this->demoData), $sets);
	}

	public function testStatusListsTheExampleSets(): void {
		$this->appConfig->method('getValueString')->willReturn('');
		$this->demoData->method('listChoices')->willReturn([]);
		$sets = $this->createMock(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface::class);
		$sets->method('sets')->willReturn([['id' => 'conduction', 'apps' => ['openregister'], 'loaded' => false, 'run' => null]]);

		$data = $this->withExampleSets(params: [], sets: $sets)->status()->getData();

		$this->assertSame('conduction', $data['exampleSets'][0]['id']);
		$this->assertSame('Conduction', $data['exampleSets'][0]['name']);
	}

	public function testStatusWithoutTheExampleSetServiceListsNone(): void {
		$this->appConfig->method('getValueString')->willReturn('');
		$this->demoData->method('listChoices')->willReturn([]);

		$this->assertSame([], $this->controller->status()->getData()['exampleSets']);
	}

	public function testLoadExampleSetQueuesAnInstallAndAnswersTheStep(): void {
		$sets = $this->createMock(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface::class);
		$sets->expects($this->once())->method('start')->with('install', 'zuiddrecht', ['admin'])
			->willReturn(['outcome' => 'queued', 'message' => 'queued', 'run' => ['state' => 'queued']]);
		$this->appConfig->expects($this->once())->method('setValueString')->with('openregister', 'demo_data_decided', 'example-set');

		$response = $this->withExampleSets(params: ['set' => 'zuiddrecht', 'adopt' => ['admin']], sets: $sets)->runAction('load-example-set');

		$this->assertSame(202, $response->getStatus());
		$this->assertTrue($response->getData()['success']);
	}

	public function testLoadExampleSetWhileARunHoldsTheSetIs409(): void {
		$sets = $this->createMock(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface::class);
		$sets->method('start')->willReturn(['outcome' => 'busy', 'message' => 'busy', 'run' => ['state' => 'running']]);
		$this->appConfig->expects($this->never())->method('setValueString');

		$this->assertSame(409, $this->withExampleSets(params: ['set' => 'conduction'], sets: $sets)->runAction('load-example-set')->getStatus());
	}

	public function testLoadExampleSetWithoutASetIsRefused(): void {
		$sets = $this->createMock(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface::class);
		$sets->expects($this->never())->method('start');

		$this->assertSame(400, $this->withExampleSets(params: [], sets: $sets)->runAction('load-example-set')->getStatus());
	}

	public function testLoadExampleSetsTakesTheStepsSetsList(): void {
		$sets = $this->createMock(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface::class);
		$sets->expects($this->exactly(2))->method('start')
			->willReturnCallback(static fn (string $action, string $set): array => ['outcome' => 'queued', 'message' => $action.' '.$set, 'run' => ['set' => $set]]);

		$response = $this->withExampleSets(params: ['sets' => ['kvk', 'zuidwaard', 'kvk', '']], sets: $sets)->runAction('load-example-set');

		$this->assertSame(202, $response->getStatus());
		$this->assertSame(['install kvk', 'install zuidwaard'], $response->getData()['preview']);
		$this->assertSame(['kvk', 'zuidwaard'], array_keys($response->getData()['runs']));
	}

	public function testLoadExampleSetsDryRunQueuesACheckAndDecidesNothing(): void {
		$sets = $this->createMock(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface::class);
		$sets->expects($this->once())->method('start')->with('check', 'frankendesk', [])
			->willReturn(['outcome' => 'queued', 'message' => 'queued', 'run' => null]);
		$this->appConfig->expects($this->never())->method('setValueString');

		$response = $this->withExampleSets(params: ['sets' => ['frankendesk'], 'dryRun' => true], sets: $sets)->runAction('load-example-set');

		$this->assertSame(202, $response->getStatus());
	}

	public function testRemoveExampleSetQueuesARemove(): void {
		$sets = $this->createMock(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface::class);
		$sets->expects($this->once())->method('start')->with('remove', 'voorbeeldzaken', [])
			->willReturn(['outcome' => 'queued', 'message' => 'queued', 'run' => null]);
		$this->appConfig->expects($this->never())->method('setValueString');

		$this->assertSame(202, $this->withExampleSets(params: ['sets' => ['voorbeeldzaken']], sets: $sets)->runAction('remove-example-set')->getStatus());
	}

	public function testLoadExampleSetsAnswersTheFirstRefusal(): void {
		$sets = $this->createMock(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface::class);
		$sets->method('start')->willReturnOnConsecutiveCalls(
			['outcome' => 'unknown-set', 'message' => 'unknown', 'run' => null],
			['outcome' => 'busy', 'message' => 'busy', 'run' => null],
		);

		$response = $this->withExampleSets(params: ['sets' => ['nope', 'kvk']], sets: $sets)->runAction('load-example-set');

		$this->assertSame(404, $response->getStatus());
		$this->assertFalse($response->getData()['success']);
	}

	public function testSkipExampleSetAnswersTheStep(): void {
		$this->appConfig->expects($this->exactly(2))->method('setValueString');

		$this->assertSame(200, $this->controller->runAction('skip-example-set')->getStatus());
	}
}
