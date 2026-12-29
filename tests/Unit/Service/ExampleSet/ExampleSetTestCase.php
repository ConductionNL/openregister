<?php

/**
 * Shared set-up for the example-set tests: apps on disk in a temporary
 * folder, an app manager that reports them as enabled, an app config in
 * memory, and the real catalogue, installer and remover on top of an
 * in-memory store and in-memory accounts.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Db\AuditTrail\ActionLookupOptions;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectFollowsInterface;
use OCA\OpenRegister\Kernel\Contracts\DefaultOrganisationInterface;
use OCA\OpenRegister\Search\Db\ViewMapperInterface;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\File\FileTarget;
use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Kernel\Contracts\OrganisationObjectCountInterface;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAppConfig;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogue;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetChanges;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetFiles;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetInstance;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetUserPreferences;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetTasks;
use OCA\OpenRegister\Search\Service\ExampleSet\ExampleSetViews;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetWatchers;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetParties;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetDeckCards;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAppointments;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetCasePlans;
use OCA\OpenRegister\Service\Case\CasePlanService;
use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Db\CaseItemMapper;
use OCA\OpenRegister\Db\CaseItemMapperInterface;
use OCA\OpenRegister\Db\CalendarLink;
use OCA\OpenRegister\Db\CalendarLinkMapper;
use OCA\OpenRegister\Db\CalendarLinkMapperInterface;
use OCA\DAV\CalDAV\CalDavBackend;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetDeckStore;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetCollectivesPages;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetTalkConversations;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAuditEntries;
use OCA\OpenRegister\Notifications\Service\ExampleSet\ExampleSetTimelineEntries;
use OCA\OpenRegister\Notifications\Db\TimelineEntry;
use OCA\OpenRegister\Notifications\Db\TimelineEntryMapper;
use OCA\OpenRegister\Kernel\Contracts\Notifications\TimelineSeedInterface;
use OCA\OpenRegister\Notifications\Service\TimelineSeeds;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineKindService;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineValidationException;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetTalkStore;
use OCA\OpenRegister\Db\TalkLink;
use OCA\OpenRegister\Db\TalkLinkMapper;
use OCA\OpenRegister\Db\TalkLinkMapperInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetCollectivesStore;
use OCA\OpenRegister\Service\ExampleSet\CollectivePageText;
use OCA\OpenRegister\Service\ExampleSet\CollectiveSeat;
use OCA\OpenRegister\Service\ExampleSet\CollectiveTeam;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetTalkRoom;
use OCA\OpenRegister\Db\DeckLink;
use OCA\OpenRegister\Db\EmailLink;
use OCA\OpenRegister\Db\EmailLinkMapper;
use OCA\OpenRegister\Db\EmailLinkMapperInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetEmailLinks;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinks;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetGrants;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAppAndHistoryRowKinds;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAppRowKinds;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetHistoryRowKinds;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetLinkRowKinds;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnRowKinds;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetWorkRowKinds;
use OCA\OpenRegister\Db\DeckLinkMapper;
use OCA\OpenRegister\Db\DeckLinkMapperInterface;
use OCA\OpenRegister\Service\PersonLinkRef;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetActingAs;
use OCA\OpenRegister\Kernel\Contracts\ActiveOrganisationReaderInterface;
use OCA\OpenRegister\Service\Party\PartyHolding;
use OCA\OpenRegister\Service\Party\PartyRoleService;
use OCA\OpenRegister\Service\Party\PartyService;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Db\ContactLinkMapper;
use OCA\OpenRegister\Db\ContactLinkMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetNotes;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetReadStates;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetFlows;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetExportRuns;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetArchival;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\TaskAudit;
use OCA\OpenRegister\Db\TaskAuditMapper;
use OCA\OpenRegister\Db\TaskAuditMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowService;
use OCA\OpenRegister\Service\Flow\FlowVersionService;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCA\OpenRegister\Db\ObjectReadState;
use OCA\OpenRegister\Db\ObjectReadStateMapper;
use OCA\OpenRegister\Db\ObjectReadStateMapperInterface;
use OCP\Comments\IComment;
use OCP\Comments\ICommentsManager;
use OCP\Comments\NotFoundException as CommentNotFoundException;
use OCA\OpenRegister\Notifications\Db\Watcher;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineKinds;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapper;
use OCA\OpenRegister\Search\Service\ViewAudience;
use OCA\OpenRegister\Search\Service\ViewDefinition;
use OCA\OpenRegister\Search\Service\ViewEdit;
use OCA\OpenRegister\Search\Service\ViewService;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskMapper;
use OCA\OpenRegister\Service\Task\TaskCalendarProjector;
use OCA\OpenRegister\Service\Task\TaskImport;
use OCA\OpenRegister\Service\Task\TaskService;
use OCA\OpenRegister\Service\Task\TaskServiceInterface;
use OCA\OpenRegister\Service\Task\TaskState;
use OCP\Config\IUserConfig;
use OCA\OpenRegister\Service\FileService;
use OCP\Files\File;
use OCP\IConfig;
use OCP\Security\ISecureRandom;
use Psr\Container\ContainerInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetInstaller;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerObjects;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerSetup;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerWriters;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverRows;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetOrder;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetPeople;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetPrerequisites;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetProof;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRecord;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRemover;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverObjects;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverSettings;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetValues;
use OCA\OpenRegister\Tests\Unit\Service\ExampleSet\Fake\FakeExampleSetAccounts;
use OCA\OpenRegister\Tests\Unit\Service\ExampleSet\Fake\FakeExampleSetRegisters;
use OCA\OpenRegister\Tests\Unit\Service\ExampleSet\Fake\FakeExampleSetStore;
use OCA\OpenRegister\Tests\Unit\Service\ExampleSet\Fake\FakeLockingProvider;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetLock;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * Base for the example-set tests.
 */
abstract class ExampleSetTestCase extends TestCase {
	/** @var string Root of the temporary apps. */
	protected string $appsRoot = '';

	/** @var array<string, string> App paths by app id; every app here is enabled. */
	protected array $apps = [];

	/** @var array<string, string> The app config, by key. */
	protected array $config = [];

	/** @var array<string, bool> Which keys of the app config were stored as lazy values. */
	protected array $lazyKeys = [];

	protected FakeExampleSetStore $store;

	protected FakeExampleSetAccounts $accounts;

	/** Locks held by the runs under test and by the "other process" a test plays. */
	protected FakeLockingProvider $locks;

	/**
	 * The events the installer dispatched, in order.
	 *
	 * @var array<int, object>
	 */
	protected array $dispatched = [];

	protected FakeExampleSetRegisters $registers;

	/** @var array<string, array<string, string>> App config of the apps a fragment configures: app, key, value. */
	protected array $appValues = [];

	/** @var array<string, array<string, string>> The type a key of $appValues was written with, when not text. */
	protected array $appTypes = [];

	/** @var array<string, array<string, bool>> Which of those keys are kept as sensitive. */
	protected array $sensitive = [];

	/** @var array<string, array<string, array<string, string>>> User values: uid, app, key, value. */
	protected array $userValues = [];

	/** @var array<string, array<string, array<string, bool>>> Which user values are kept as sensitive. */
	protected array $sensitiveUserValues = [];

	/** @var array<string, Organisation> OpenRegister organisations by uuid. */
	protected array $organisations = [];

	/**
	 * Whether deleting an organisation fails, as when its table is locked.
	 *
	 * @var bool
	 */
	protected bool $organisationDeleteFails = false;

	/** @var array<string, int> Live objects outside any example set, by the uuid of the organisation they belong to. */
	protected array $organisationObjects = [];

	/** @var array<string, array<string, array{name: string, shared: bool, content: string}>> Files by object id, then file id. */
	protected array $files = [];

	/** @var array<int, int> File ids whose delete throws. */
	protected array $undeletableFiles = [];

	/** @var array<int, string> File names a storage wrapper takes away right after the write, as files_antivirus does without a scanner. */
	protected array $scannerRefusesFiles = [];

	/** @var array<string, Task> The task engine's tasks, by uuid. */
	protected array $engineTasks = [];

	/** @var array<int, string> Uuids of the tasks whose calendar copy was removed, in order. */
	protected array $unprojectedTasks = [];

	/** @var array<int, array{data: array<string, mixed>, actor: string|null}> Every task import, in order. */
	protected array $taskImports = [];

	/** @var array<string, array<string, mixed>> The party links, by `<object> <party> <role>`, with what was imported. */
	protected array $partyLinks = [];

	/** @var array<string, Watcher> The follows, by `<user> <object uuid>`. */
	protected array $follows = [];

	/** @var array<string, array{user: string, object: string, message: string, createdAt: \DateTime|null}> The notes, by comment id. */
	protected array $notes = [];

	/** @var array<string, \DateTime> The read states, by `<user> <object uuid>`: when the object was seen. */
	protected array $readStates = [];

	/** @var array<string, Flow> The stored flows, by uuid. */
	protected array $flows = [];

	/** @var array<int, string> The uuids of the flows published, in order. */
	protected array $publishedFlows = [];

	/** @var array<int, array{uuid: string, enabled: bool, published: bool}> Each flow update, as it was saved. */
	protected array $flowUpdates = [];

	/** @var array<string, array<int, array<string, mixed>>> The Deck rows written, by kind (boards, stacks, labels, cards), keyed by id. */
	protected array $deck = ['boards' => [], 'stacks' => [], 'labels' => [], 'cards' => []];

	/** @var array{collectives: array<int, array<string, mixed>>, pages: array<int, array<string, mixed>>} What the fake Collectives holds. */
	protected array $collectives = ['collectives' => [], 'pages' => []];

	/** @var bool Whether the fake Collectives is installed. */
	protected bool $collectivesInstalled = true;

	/** @var array{rooms: array<string, array<string, mixed>>, messages: array<int, array<string, mixed>>} What the fake Talk holds. */
	protected array $talk = ['rooms' => [], 'messages' => []];

	/** @var array<int, TalkLink> The Talk links, by id. */
	protected array $talkLinks = [];

	/** @var bool Whether the fake Talk is installed. */
	protected bool $talkInstalled = true;

	/** @var array<int, AuditTrail> The audit trail, by id. */
	protected array $auditTrail = [];

	/** @var array<string, TimelineEntry> The timeline entries, by uuid. */
	protected array $timelineEntries = [];

	/** @var array<int, EmailLink> The email links, by id. */
	protected array $emailLinks = [];

	/** @var array<string, object> Services a test adds to the container, by id. */
	protected array $services = [];

	/** @var array<int, string> The timeline kinds the fake knows. */
	protected array $timelineKinds = ['statuswijziging', 'contactmoment'];

	/** @var array<int, array{principal: string, uri: string}> The calendars, by id. */
	protected array $calendars = [];

	/** @var array<string, string> The calendar objects, by `<calendar id> <uri>`: their iCalendar text. */
	protected array $calendarObjects = [];

	/** @var array<string, CaseItem> The case plan items, by `<object uuid> <item key>`. */
	protected array $caseItems = [];

	/** @var array<int, string> The apps that brought plan items in, one per call. */
	protected array $casePlanActors = [];

	/** @var array<int, CalendarLink> The calendar links, by id. */
	protected array $calendarLinks = [];

	/** @var array<int, DeckLink> The Deck links, by id. */
	protected array $deckLinks = [];

	/** @var bool Whether Deck is installed. */
	protected bool $deckInstalled = true;

	/** @var array<string, FlowRun> The stored flow runs, by uuid. */
	protected array $flowRuns = [];

	/** @var array<int, TaskAudit> The task audit entries the set appended, in order. */
	protected array $taskAudits = [];

	/** @var array<string, View> The saved views, by uuid. */
	protected array $savedViews = [];

	/** @var int The views created so far, so a view written again gets a uuid of its own. */
	private int $viewsCreated = 0;

	/** @var string The organisation an account without an active one falls back to, and the context without a user. */
	protected string $defaultOrganisation = 'org-default';

	/** @var array<string, string> Each account's active organisation, by uid. */
	protected array $activeOrganisationOf = [];

	/** @var string|null The account the set acts as for a view call, or null for the installing context. */
	protected ?string $viewActor = null;

	/** @var bool Whether this run may act as an account (occ or the background job), as on the command line. */
	protected bool $viewsActAsOwner = true;

	/** @var string The instance's overwrite.cli.url. */
	protected string $baseUrl = 'https://cloud.example.test/';

	protected ExampleSetRecord $record;

	protected ExampleSetCatalogue $catalogue;

	protected ExampleSetInstaller $installer;

	protected ExampleSetRemover $remover;

	protected function setUp(): void {
		parent::setUp();
		$this->appsRoot = sys_get_temp_dir().'/or-example-sets-'.bin2hex(random_bytes(6));
		mkdir($this->appsRoot);

		$this->store    = new FakeExampleSetStore();
		$this->accounts  = new FakeExampleSetAccounts();
		$this->registers = new FakeExampleSetRegisters();
		$this->store->userExists = fn (string $uid): bool => $this->accounts->userExists(uid: $uid);
		$changes         = new ExampleSetChanges(store: $this->store, values: new ExampleSetValues());
		$container       = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(fn (string $id): object => match ($id) {
			\OCA\OpenRegister\Kernel\Contracts\Core\ObjectFilesInterface::class => $this->fileService(),
			\OCA\OpenRegister\Kernel\Contracts\Core\StoredFileReaderInterface::class => $this->fileService(),
			\OCA\OpenRegister\Kernel\Contracts\Core\StoredFileWriterInterface::class => $this->fileService(),
			\OCA\OpenRegister\Kernel\Contracts\Core\FileAccountInterface::class => $this->fileService(),
			OrganisationMapperInterface::class => $this->organisationMapper(),
			OrganisationObjectCountInterface::class => $this->organisationObjectCounter(),
			TaskServiceInterface::class        => $this->taskService(),
			TaskMapper::class         => $this->taskMapper(),
			\OCA\OpenRegister\Kernel\Contracts\TaskCalendarCopyRemoverInterface::class => $this->taskProjector(),
			ViewService::class        => $this->viewService(),
			ViewMapperInterface::class         => $this->viewMapper(),
			\OCA\OpenRegister\Kernel\Contracts\Search\ViewSeedInterface::class => new \OCA\OpenRegister\Search\Service\ViewSeeding(service: $this->viewService(), mapper: $this->viewMapper()),
			ObjectFollowsInterface::class      => $this->objectFollows(),
			PartyRoleService::class   => $this->partyRoles(),
			PartyService::class       => $this->partyService(),
			\OCA\OpenRegister\Kernel\Contracts\Processes\TrustedObjectReadInterface::class => $this->partyService(),
			ObjectOperationsInterface::class => $this->objectLayer(),
			ContactLinkMapperInterface::class => $this->contactLinks(),
			\OCA\OpenRegister\Kernel\Contracts\Integrations\PartyLinkPresenceInterface::class => new \OCA\OpenRegister\Db\ContactLink\PartyLinkPresence(links: $this->contactLinks()),
			ICommentsManager::class   => $this->commentsManager(),
			ObjectReadStateMapperInterface::class => $this->readStateMapper(),
			\OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface::class => $this->readStateReader(),
			FlowMapper::class         => $this->flowMapper(),
			FlowVersionService::class => $this->flowVersions(),
			FlowService::class        => $this->flowService(),
			FlowRunMapperInterface::class      => $this->flowRunMapper(),
			TaskAuditMapperInterface::class => $this->taskAuditMapper(),
			\OCA\OpenRegister\Kernel\Contracts\Processes\TaskSeedInterface::class => new \OCA\OpenRegister\Service\Task\TaskSeeds(
				tasks: $this->taskService(),
				rows: new \OCA\OpenRegister\Service\Task\TaskSeedRows(
					mapper: $this->taskMapper(),
					audit: $this->taskAuditMapper(),
					calendar: $this->taskProjector()
				),
				runs: new \OCA\OpenRegister\Service\Flow\FlowRunSeeds(runs: $this->flowRunMapper(), flows: $this->flowMapper())
			),
			\OCA\OpenRegister\Kernel\Contracts\Processes\CasePlanSeedInterface::class => new \OCA\OpenRegister\Service\Case\CasePlanSeeds(
				plans: $this->casePlans(),
				items: $this->caseItemMapper(),
				objects: $this->partyService(),
				tasks: $this->taskMapper()
			),
			\OCA\OpenRegister\Kernel\Contracts\Processes\FlowDefinitionsInterface::class => $this->flowDefinitions(),
			\OCA\OpenRegister\Kernel\Contracts\Processes\FlowRunSeedInterface::class => new \OCA\OpenRegister\Service\Flow\FlowRunSeeds(runs: $this->flowRunMapper(), flows: $this->flowMapper()),
			\OCA\OpenRegister\Kernel\Contracts\Processes\PartyLinkSeedInterface::class => new \OCA\OpenRegister\Service\Party\PartyLinkSeeds(roles: $this->partyRoles()),
			ExampleSetDeckStore::class => $this->deckStore(),
			ExampleSetCollectivesStore::class => $this->collectivesStore(),
			ExampleSetTalkStore::class => $this->talkStore(),
			TalkLinkMapperInterface::class => $this->talkLinkMapper(),
			AuditTrailMapperInterface::class => $this->auditTrailMapper(),
			\OCA\OpenRegister\Kernel\Contracts\Core\Audit\ObjectActionsInterface::class => $this->auditTrailMapper(),
			\OCA\OpenRegister\Kernel\Contracts\Core\Audit\RowStoreInterface::class => $this->auditTrailMapper(),
			\OCA\OpenRegister\Kernel\Contracts\Core\Audit\AuditReaderInterface::class => $this->auditTrailMapper(),
			\OCA\OpenRegister\Kernel\Contracts\Core\AuditRecorderInterface::class => new \OCA\OpenRegister\Db\AuditRecording\AuditTrailRecorder($this->auditTrailMapper()),
			TimelineEntryMapper::class => $this->timelineEntryMapper(),
			TimelineKindService::class => $this->timelineKindService(),
			TimelineSeedInterface::class => new TimelineSeeds(entries: $this->timelineEntryMapper(), kinds: $this->timelineKindService()),
			DeckLinkMapperInterface::class => $this->deckLinkMapper(),
			EmailLinkMapperInterface::class => $this->emailLinkMapper(),
			CalDavBackend::class      => $this->caldav(),
			\OCA\OpenRegister\Kernel\Contracts\VtodoCalendarCheckInterface::class => new \OCA\OpenRegister\Service\Task\VtodoCalendarLocator($this->caldav()),
			CalendarLinkMapperInterface::class => $this->calendarLinkMapper(),
			\OCA\OpenRegister\Kernel\Contracts\Integrations\ObjectLinkSeedsInterface::class => new \OCA\OpenRegister\Service\ObjectLinkSeeds(
				emails: $this->emailLinkMapper(),
				decks: $this->deckLinkMapper(),
				talks: $this->talkLinkMapper(),
				calendars: $this->calendarLinkMapper()
			),
			CasePlanService::class    => $this->casePlans(),
			CaseItemMapperInterface::class => $this->caseItemMapper(),
			IUserManager::class       => $this->createMock(IUserManager::class),
			OrganisationServiceInterface::class => $this->organisationService(),
			\OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface::class => $this->organisationService(),
			DefaultOrganisationInterface::class => $this->organisationService(),
			// Nextcloud 34+: ExampleSetFiles sets the account's storage up through it.
			\OCP\Files\ISetupManager::class => $this->createMock(\OCP\Files\ISetupManager::class),
			default                   => ($this->services[$id] ?? $this->viewOwnerService(id: $id)),
		});
		$files     = new ExampleSetFiles(container: $container);
		$setConfig = new ExampleSetAppConfig(appConfig: $this->appConfigOfApps(), random: $this->random());
		$system    = $this->createMock(IConfig::class);
		$system->method('getSystemValueString')->willReturnCallback(fn (string $key, string $default = ''): string => ($key === 'overwrite.cli.url' ? $this->baseUrl : $default));
		$system->method('getUserKeys')->willReturnCallback(fn (string $uid, string $app): array => array_keys($this->userValues[$uid][$app] ?? []));
		$system->method('getUserValue')->willReturnCallback(
			fn (string $uid, string $app, string $key, mixed $default = ''): mixed => ($this->userValues[$uid][$app][$key] ?? $default)
		);
		$system->method('setUserValue')->willReturnCallback(function (string $uid, string $app, string $key, mixed $value): void {
			$this->userValues[$uid][$app][$key] = (string) $value;
		});
		$system->method('deleteUserValue')->willReturnCallback(function (string $uid, string $app, string $key): void {
			unset($this->userValues[$uid][$app][$key]);
		});
		$userConfig = $this->createMock(IUserConfig::class);
		$userConfig->method('isSensitive')->willReturnCallback(
			fn (string $uid, string $app, string $key): bool => ($this->sensitiveUserValues[$uid][$app][$key] ?? false)
		);
		$preferences = new ExampleSetUserPreferences(config: $system, userConfig: $userConfig, accounts: $this->accounts);
		$instance    = new ExampleSetInstance(container: $container, config: $system);

		$appConfig = $this->createMock(IAppConfig::class);
		// A value is found only by the lazy flag it was stored with, as a lazy and a non-lazy lookup are separate stores.
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = '', bool $lazy = false): string => (
				isset($this->config[$key]) === true && ($this->lazyKeys[$key] ?? false) === $lazy ? $this->config[$key] : $default
			)
		);
		$appConfig->method('setValueString')->willReturnCallback(function (string $app, string $key, string $value, bool $lazy = false): bool {
			$this->config[$key]   = $value;
			$this->lazyKeys[$key] = $lazy;
			return true;
		});
		$appConfig->method('deleteKey')->willReturnCallback(function (string $app, string $key): void {
			unset($this->config[$key], $this->lazyKeys[$key]);
		});
		$this->record = new ExampleSetRecord(appConfig: $appConfig);
		$this->locks  = new FakeLockingProvider();

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getEnabledApps')->willReturnCallback(fn (): array => array_keys($this->apps));
		$appManager->method('getAppPath')->willReturnCallback(fn (string $app): string => $this->apps[$app]);

		$this->catalogue = new ExampleSetCatalogue(appManager: $appManager, order: new ExampleSetOrder());
		$people          = new ExampleSetPeople(accounts: $this->accounts, record: $this->record);
		$this->installer = new ExampleSetInstaller(
			objects: new ExampleSetInstallerObjects(store: $this->store, values: new ExampleSetValues(), record: $this->record, proof: new ExampleSetProof()),
			setup: new ExampleSetInstallerSetup(
				people: $people,
				prerequisites: new ExampleSetPrerequisites(registers: $this->registers, instance: $instance, record: $this->record, people: $people),
				appConfig: $setConfig,
				userPreferences: $preferences
			),
			writers: new ExampleSetInstallerWriters(
				changes: $changes,
				files: $files,
				engineRows: new ExampleSetEngineKinds(
					work: new ExampleSetWorkRowKinds(
						tasks: new ExampleSetTasks(container: $container),
						notes: new ExampleSetNotes(container: $container),
						readStates: new ExampleSetReadStates(container: $container),
						watchers: new ExampleSetWatchers(container: $container)
					),
					own: new ExampleSetOwnRowKinds(
						views: new ExampleSetViews(container: $container),
						flows: new ExampleSetFlows(container: $container),
						casePlans: new ExampleSetCasePlans(container: $container)
					),
					links: new ExampleSetLinkRowKinds(
						parties: new ExampleSetParties(container: $container),
						emailLinks: new ExampleSetEmailLinks(container: $container),
						accessLinks: new ExampleSetAccessLinks(container: $container),
						grants: new ExampleSetGrants(container: $container)
					),
					elsewhere: new ExampleSetAppAndHistoryRowKinds(
						apps: new ExampleSetAppRowKinds(
							deckCards: new ExampleSetDeckCards(container: $container),
							appointments: new ExampleSetAppointments(container: $container),
							collectivesPages: new ExampleSetCollectivesPages(container: $container),
							talkConversations: new ExampleSetTalkConversations(container: $container)
						),
						history: new ExampleSetHistoryRowKinds(
							exportRuns: new ExampleSetExportRuns(container: $container),
							archival: new ExampleSetArchival(appConfig: $this->appConfigOfApps()),
							auditEntries: new ExampleSetAuditEntries(container: $container),
							timelineEntries: new ExampleSetTimelineEntries(container: $container)
						)
					)
				),
			),
			lock: new ExampleSetLock(locks: $this->locks),
			events: $this->eventsOfTheInstall()
		);
		$this->remover   = new ExampleSetRemover(
			objects: new ExampleSetRemoverObjects(store: $this->store, record: $this->record, files: $files, changes: $changes),
			settings: new ExampleSetRemoverSettings(appConfig: $setConfig, userPreferences: $preferences, registers: $this->registers, instance: $instance),
			rows: new ExampleSetRemoverRows(
				accounts: $this->accounts,
				engineRows: new ExampleSetEngineKinds(
					work: new ExampleSetWorkRowKinds(
						tasks: new ExampleSetTasks(container: $container),
						notes: new ExampleSetNotes(container: $container),
						readStates: new ExampleSetReadStates(container: $container),
						watchers: new ExampleSetWatchers(container: $container)
					),
					own: new ExampleSetOwnRowKinds(
						views: new ExampleSetViews(container: $container),
						flows: new ExampleSetFlows(container: $container),
						casePlans: new ExampleSetCasePlans(container: $container)
					),
					links: new ExampleSetLinkRowKinds(
						parties: new ExampleSetParties(container: $container),
						emailLinks: new ExampleSetEmailLinks(container: $container),
						accessLinks: new ExampleSetAccessLinks(container: $container),
						grants: new ExampleSetGrants(container: $container)
					),
					elsewhere: new ExampleSetAppAndHistoryRowKinds(
						apps: new ExampleSetAppRowKinds(
							deckCards: new ExampleSetDeckCards(container: $container),
							appointments: new ExampleSetAppointments(container: $container),
							collectivesPages: new ExampleSetCollectivesPages(container: $container),
							talkConversations: new ExampleSetTalkConversations(container: $container)
						),
						history: new ExampleSetHistoryRowKinds(
							exportRuns: new ExampleSetExportRuns(container: $container),
							archival: new ExampleSetArchival(appConfig: $this->appConfigOfApps()),
							auditEntries: new ExampleSetAuditEntries(container: $container),
							timelineEntries: new ExampleSetTimelineEntries(container: $container)
						)
					)
				)
			),
			lock: new ExampleSetLock(locks: $this->locks)
		);
	}

	protected function tearDown(): void {
		$this->removeTree(path: $this->appsRoot);
		parent::tearDown();
	}

	/**
	 * Enable an app, optionally shipping a fragment of a set.
	 *
	 * @param string                    $app      The app id.
	 * @param string                    $set      The set id.
	 * @param array<string, mixed>|null $fragment The fragment, or null for an app without one.
	 *
	 * @return void
	 */
	protected function app(string $app, string $set = 'demo', ?array $fragment = null): void {
		$path = $this->appsRoot.'/'.$app;
		@mkdir($path.'/'.ExampleSetCatalogue::FOLDER, 0777, true);
		$this->apps[$app] = $path;
		if ($fragment !== null) {
			file_put_contents($path.'/'.ExampleSetCatalogue::FOLDER.'/'.$set.'.json', (string) json_encode($fragment));
		}
	}

	/**
	 * A small cast file: one resident with an account and a BSN, one employee in one group.
	 *
	 * @param array<int, array<string, mixed>> $objects OpenRegister's own objects.
	 *
	 * @return array<string, mixed>
	 */
	protected function castFile(array $objects = []): array {
		return [
			'set'      => 'demo',
			'title'    => 'Demo',
			'timezone' => 'Europe/Amsterdam',
			'cast'     => [
				'groups'        => [['key' => 'staff', 'gid' => 'demo-staff', 'displayName' => 'Staff']],
				'people'        => [
					['key' => 'sanne', 'uid' => 'sanne.devries', 'displayName' => 'Sanne de Vries', 'email' => 'sanne@demo.example',
						'bsn' => '999994001', 'address' => ['number' => 14, 'street' => 'Lindelaan']],
					['key' => 'esra', 'uid' => 'esra.demir', 'displayName' => 'Esra Demir', 'groups' => ['staff']],
				],
				'organisations' => [['key' => 'shop', 'name' => 'Slagerij', 'kvk' => '00001001']],
			],
			'objects'  => $objects,
		];
	}

	/**
	 * A task service whose trusted import puts a task in $engineTasks.
	 *
	 * @return TaskService
	 */
	private function taskService(): TaskService {
		$service = $this->createMock(TaskService::class);
		$service->method('importTask')->willReturnCallback(function (TaskImport $import): Task {
			[$data, $actor, $at] = [$import->data, $import->actor, $import->createdAt];
			foreach ($this->engineTasks as $held) {
				if ($held->getTaskKey() === (string) $data['key']) {
					// The task key is unique in the engine (or_tasks_key_uniq).
					throw new \RuntimeException('duplicate key value violates unique constraint "or_tasks_key_uniq"');
				}
			}

			$this->taskImports[] = ['data' => $data, 'actor' => $actor, 'at' => $at];
			$state = TaskState::normalise(value: (string) ($data['state'] ?? Task::STATE_AVAILABLE))['state'];
			$task  = new Task();
			$task->setUuid('task-'.count($this->taskImports));
			$task->setId(count($this->taskImports));
			$task->setTaskKey((string) $data['key']);
			$task->setTitle((string) $data['title']);
			$task->setObjectUuid((string) $data['objectUuid']);
			$task->setAssignee(isset($data['assignee']) === true ? (string) $data['assignee'] : null);
			$task->setRunUuid(isset($data['runUuid']) === true ? (string) $data['runUuid'] : null);
			$task->setNodeId(isset($data['nodeId']) === true ? (string) $data['nodeId'] : null);
			$task->setState($state);
			$task->setIsTerminal(TaskState::isTerminal(state: $state));
			$this->engineTasks[(string) $task->getUuid()] = $task;
			return $task;
		});

		return $service;
	}

	/**
	 * A task calendar projector whose remove() notes the task in $unprojectedTasks.
	 *
	 * @return TaskCalendarProjector
	 */
	private function taskProjector(): TaskCalendarProjector {
		$projector = $this->createMock(TaskCalendarProjector::class);
		$projector->method('remove')->willReturnCallback(function (string $taskUuid): void {
			$this->unprojectedTasks[] = $taskUuid;
		});

		return $projector;
	}

	/**
	 * A task mapper over $engineTasks.
	 *
	 * @return TaskMapper
	 */
	private function taskMapper(): TaskMapper {
		$mapper = $this->createMock(TaskMapper::class);
		$mapper->method('findByUuid')->willReturnCallback(
			fn (string $uuid): Task => ($this->engineTasks[$uuid] ?? throw new DoesNotExistException('no task '.$uuid))
		);
		$mapper->method('findByKey')->willReturnCallback(
			fn (string $key): array => array_values(array_filter($this->engineTasks, static fn (Task $task): bool => $task->getTaskKey() === $key))
		);
		$mapper->method('update')->willReturnCallback(function (Task $task): Task {
			$this->engineTasks[(string) $task->getUuid()] = $task;
			return $task;
		});
		$mapper->method('delete')->willReturnCallback(function (Task $task): Task {
			unset($this->engineTasks[(string) $task->getUuid()]);
			return $task;
		});

		return $mapper;
	}

	/**
	 * A view service whose create puts a view in $savedViews.
	 *
	 * @return ViewService
	 */
	private function viewService(): ViewService {
		$service = $this->createMock(ViewService::class);
		$service->method('create')->willReturnCallback(
			function (ViewEdit $edit): View {
				$view = new View();
				$view->setUuid('view-'.(++$this->viewsCreated));
				$view->setName($edit->definition->name);
				$view->setOwner($edit->audience->owner);
				$view->setIsPublic($edit->audience->isPublic);
				$view->setQuery($edit->definition->query);
				$view->setAlert($edit->alert);
				$view->setSharedWith($edit->audience->sharedWith ?? []);
				$view->setOrganisation($this->viewContextOrganisation());
				$this->savedViews[(string) $view->getUuid()] = $view;
				return $view;
			}
		);
		$service->method('revise')->willReturnCallback(
			function (int|string $id, ViewEdit $edit): View {
				$view = ($this->savedViews[(string) $id] ?? throw new DoesNotExistException('no view '.$id));
				$this->guardViewOrganisation(view: $view);
				$view->setName($edit->definition->name);
				$view->setIsPublic($edit->audience->isPublic);
				$view->setQuery($edit->definition->query);
				$view->setAlert($edit->alert);
				$view->setSharedWith($edit->audience->sharedWith ?? []);
				return $view;
			}
		);

		return $service;
	}

	/**
	 * The organisation the view mapper stamps and guards with: the active one of the account the set acts as, else
	 * the installing context's (the default organisation, as on occ).
	 *
	 * @return string
	 */
	private function viewContextOrganisation(): string {
		if ($this->viewActor === null) {
			return $this->defaultOrganisation;
		}

		return ($this->activeOrganisationOf[$this->viewActor] ?? $this->defaultOrganisation);
	}

	/**
	 * The mapper's write guard: a view of another organisation than the context's is refused.
	 *
	 * @param View $view The view written or deleted.
	 *
	 * @return void
	 */
	private function guardViewOrganisation(View $view): void {
		$organisation = $view->getOrganisation();
		if ($organisation !== null && $organisation !== $this->viewContextOrganisation()) {
			throw new \RuntimeException('Security violation: view of another organisation');
		}
	}

	/**
	 * What the views writer asks the container for beyond the test's own services: acting as an account, and the
	 * acting account's active organisation.
	 *
	 * @param string $id The service id.
	 *
	 * @return object
	 */
	private function viewOwnerService(string $id): object {
		if ($id === ExampleSetActingAs::class) {
			return $this->viewActing();
		}

		if ($id !== ActiveOrganisationReaderInterface::class) {
			throw new \OutOfBoundsException($id);
		}

		$reader = $this->createMock(ActiveOrganisationReaderInterface::class);
		$reader->method('activeOrganisationUuid')->willReturnCallback(
			fn (): ?string => ($this->viewActor === null ? null : $this->viewContextOrganisation())
		);
		return $reader;
	}

	/**
	 * Acting as an account for view calls: records the account in $viewActor while the call runs.
	 *
	 * @return ExampleSetActingAs
	 */
	private function viewActing(): ExampleSetActingAs {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnCallback(function (): ?IUser {
			if ($this->viewActor === null) {
				return null;
			}

			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($this->viewActor);
			return $user;
		});
		$session->method('setVolatileActiveUser')->willReturnCallback(function (?IUser $user): void {
			$this->viewActor = $user?->getUID();
		});
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(function (string $uid): ?IUser {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			return $user;
		});

		return new ExampleSetActingAs(userSession: $session, userManager: $users, cli: $this->viewsActAsOwner);
	}

	/**
	 * A view mapper over $savedViews.
	 *
	 * @return ViewMapper
	 */
	private function viewMapper(): ViewMapper {
		$mapper = $this->createMock(ViewMapper::class);
		$mapper->method('find')->willReturnCallback(
			fn ($id): View => ($this->savedViews[(string) $id] ?? throw new DoesNotExistException('no view '.$id))
		);
		$mapper->method('delete')->willReturnCallback(function (View $view): View {
			$this->guardViewOrganisation(view: $view);
			unset($this->savedViews[(string) $view->getUuid()]);
			return $view;
		});
		$mapper->method('update')->willReturnCallback(function (View $view): View {
			$this->guardViewOrganisation(view: $view);
			$this->savedViews = array_filter($this->savedViews, static fn (View $held): bool => $held !== $view);
			$this->savedViews[(string) $view->getUuid()] = $view;
			return $view;
		});

		return $mapper;
	}

	/**
	 * The Processes flow definitions over the flow mapper, versions and service fakes; a new flow lands in the
	 * organisation the organisation service gives a new entity.
	 *
	 * @return \OCA\OpenRegister\Service\Flow\FlowDefinitions
	 */
	private function flowDefinitions(): \OCA\OpenRegister\Service\Flow\FlowDefinitions {
		$active = $this->createMock(\OCA\OpenRegister\Kernel\Contracts\ActiveOrganisationReaderInterface::class);
		$active->method('activeOrganisationUuid')->willReturnCallback(fn (): ?string => $this->organisationService()->getOrganisationForNewEntity());

		return new \OCA\OpenRegister\Service\Flow\FlowDefinitions(
			mapper: $this->flowMapper(),
			flows: $this->flowService(),
			versions: new \OCA\OpenRegister\Service\Flow\FlowDefinitionVersions(
				service: $this->flowVersions(),
				published: $this->createMock(\OCA\OpenRegister\Db\FlowVersionMapperInterface::class)
			),
			owners: new \OCA\OpenRegister\Service\Flow\FlowNewOwnership(
				caller: $this->createMock(\OCA\OpenRegister\Service\Flow\FlowCaller::class),
				active: $active,
				defaults: $this->createMock(\OCA\OpenRegister\Kernel\Contracts\DefaultOrganisationInterface::class)
			)
		);
	}

	/**
	 * A flow mapper over $flows, keyed by uuid.
	 *
	 * @return FlowMapper
	 */
	private function flowMapper(): FlowMapper {
		$mapper = $this->createMock(FlowMapper::class);
		$mapper->method('insert')->willReturnCallback(function (Flow $flow): Flow {
			$this->flows[(string) $flow->getUuid()] = $flow;
			return $flow;
		});
		$mapper->method('update')->willReturnCallback(function (Flow $flow): Flow {
			$this->flowUpdates[] = [
				'uuid'      => (string) $flow->getUuid(),
				'enabled'   => (bool) $flow->getEnabled(),
				'published' => in_array((string) $flow->getUuid(), $this->publishedFlows, true),
			];
			$this->flows[(string) $flow->getUuid()] = $flow;
			return $flow;
		});
		$mapper->method('findByUuid')->willReturnCallback(function (string $uuid): Flow {
			if (isset($this->flows[$uuid]) === false) {
				throw new DoesNotExistException('No such flow');
			}

			return $this->flows[$uuid];
		});

		return $mapper;
	}

	/**
	 * A version service that records which flows it published.
	 *
	 * @return FlowVersionService
	 */
	private function flowVersions(): FlowVersionService {
		$versions = $this->createMock(FlowVersionService::class);
		$versions->method('publish')->willReturnCallback(function (Flow $flow) {
			// As the real service: only a draft head can be published.
			if ($flow->getLifecycleStatus() === 'published') {
				throw new \OCA\OpenRegister\Service\Flow\FlowLifecycleRefused(
					reason: \OCA\OpenRegister\Service\Flow\FlowLifecycleRefused::REASON_NOT_A_DRAFT,
					flowId: (string) $flow->getUuid(),
					state: 'published'
				);
			}

			$this->publishedFlows[] = (string) $flow->getUuid();
			$flow->setLifecycleStatus('published');
			return new \OCA\OpenRegister\Db\FlowVersion();
		});
		$versions->method('publishShippedUpdate')->willReturnCallback(function (Flow $flow) {
			$this->publishedFlows[] = (string) $flow->getUuid();
			return new \OCA\OpenRegister\Db\FlowVersion();
		});

		return $versions;
	}

	/**
	 * A flow service whose deleteStored() drops the flow from $flows.
	 *
	 * @return FlowService
	 */
	private function flowService(): FlowService {
		$service = $this->createMock(FlowService::class);
		$service->method('deleteStored')->willReturnCallback(function (Flow $flow): void {
			unset($this->flows[(string) $flow->getUuid()]);
			$this->flowRuns = array_filter($this->flowRuns, static fn (FlowRun $run): bool => $run->getFlowId() !== $flow->getUuid());
		});

		return $service;
	}

	/**
	 * A Collectives store over $collectives: a collective by name, a page by title in it.
	 *
	 * @return ExampleSetCollectivesStore
	 */
	private function collectivesStore(): ExampleSetCollectivesStore {
		$store = $this->createMock(ExampleSetCollectivesStore::class);
		$store->method('available')->willReturnCallback(fn (): bool => $this->collectivesInstalled);
		$store->method('collectiveOf')->willReturnCallback(function (CollectiveTeam $team, string $name): array {
			[$owner, $groups] = [$team->owner, $team->groups];
			foreach ($this->collectives['collectives'] as $id => $row) {
				if ($row['name'] === $name) {
					return ['id' => $id, 'created' => false];
				}
			}

			$id = (count($this->collectives['collectives']) + 1);
			$this->collectives['collectives'][$id] = ['name' => $name, 'owner' => $owner, 'groups' => $groups];
			return ['id' => $id, 'created' => true];
		});
		$store->method('page')->willReturnCallback(function (CollectiveSeat $seat, CollectivePageText $text): array {
			[$collective, $owner, $title, $content] = [$seat->collective, $seat->owner, $text->title, $text->content];
			foreach ($this->collectives['pages'] as $id => $row) {
				if ($row['collective'] === $collective && $row['title'] === $title) {
					return ['id' => $id, 'created' => false];
				}
			}

			$id = (100 + count($this->collectives['pages']) + 1);
			$this->collectives['pages'][$id] = ['collective' => $collective, 'title' => $title, 'content' => $content, 'owner' => $owner];
			return ['id' => $id, 'created' => true];
		});
		$store->method('pageFound')->willReturnCallback(fn (CollectiveSeat $seat, int $page): bool => isset($this->collectives['pages'][$page]));
		$store->method('deletePage')->willReturnCallback(function (CollectiveSeat $seat, int $page): void {
			unset($this->collectives['pages'][$page]);
		});
		$store->method('deleteCollective')->willReturnCallback(function (int $collective, string $owner): void {
			unset($this->collectives['collectives'][$collective]);
			$this->collectives['pages'] = array_filter($this->collectives['pages'], static fn (array $page): bool => $page['collective'] !== $collective);
		});

		return $store;
	}//end collectivesStore()

	/**
	 * A timeline entry mapper over $timelineEntries.
	 *
	 * @return TimelineEntryMapper
	 */
	private function timelineEntryMapper(): TimelineEntryMapper {
		$mapper = $this->createMock(TimelineEntryMapper::class);
		$mapper->method('insert')->willReturnCallback(function (TimelineEntry $entry): TimelineEntry {
			$this->timelineEntries[(string) $entry->getUuid()] = $entry;
			return $entry;
		});
		$mapper->method('findForObject')->willReturnCallback(
			fn (string $objectUuid): array => array_values(
				array_filter($this->timelineEntries, static fn (TimelineEntry $row): bool => $row->getObjectUuid() === $objectUuid)
			)
		);
		$mapper->method('findByUuid')->willReturnCallback(fn (string $uuid): ?TimelineEntry => ($this->timelineEntries[$uuid] ?? null));
		$mapper->method('delete')->willReturnCallback(function (TimelineEntry $entry): TimelineEntry {
			unset($this->timelineEntries[(string) $entry->getUuid()]);
			return $entry;
		});

		return $mapper;
	}//end timelineEntryMapper()

	/**
	 * A timeline kind service that knows $timelineKinds and accepts their fields as given.
	 *
	 * @return TimelineKindService
	 */
	private function timelineKindService(): TimelineKindService {
		$kinds = $this->createMock(TimelineKindService::class);
		$kinds->method('validateFields')->willReturnCallback(function (?string $kindSlug, array $fields): array {
			if (in_array($kindSlug, $this->timelineKinds, true) === false) {
				throw new TimelineValidationException(['kind' => 'No entry kind named '.$kindSlug.' is declared']);
			}

			return $fields;
		});

		return $kinds;
	}//end timelineKindService()

	/**
	 * An audit trail mapper over $auditTrail.
	 *
	 * @return AuditTrailMapper
	 */
	private function auditTrailMapper(): AuditTrailMapper {
		$mapper = $this->createMock(AuditTrailMapper::class);
		$mapper->method('insertAuditTrails')->willReturnCallback(function (array $entries): array {
			foreach ($entries as $entry) {
				$entry->setId(count($this->auditTrail) + 1);
				$this->auditTrail[$entry->getId()] = $entry;
			}

			return $entries;
		});
		$mapper->method('findObjectActions')->willReturnCallback(
			fn (string $objectUuid, ActionLookupOptions $options): array => array_values(
				array_filter($this->auditTrail, static fn (AuditTrail $row): bool => $row->getObjectUuid() === $objectUuid && in_array($row->getAction(), $options->actions, true))
			)
		);
		$mapper->method('find')->willReturnCallback(fn (int $id): AuditTrail => ($this->auditTrail[$id] ?? throw new DoesNotExistException('no entry '.$id)));

		return $mapper;
	}//end auditTrailMapper()

	/**
	 * A Talk store over $talk: a room by name, its held call as two system messages.
	 *
	 * @return ExampleSetTalkStore
	 */
	private function talkStore(): ExampleSetTalkStore {
		$store = $this->createMock(ExampleSetTalkStore::class);
		$store->method('available')->willReturnCallback(fn (): bool => $this->talkInstalled);
		$store->method('openRoom')->willReturnCallback(function (ExampleSetTalkRoom $room): array {
			[$owner, $name, $participants] = [$room->owner, $room->name, $room->participants];
			foreach ($this->talk['rooms'] as $token => $room) {
				if ($room['name'] === $name && $room['owner'] === $owner) {
					return ['token' => $token, 'id' => $room['id'], 'created' => false];
				}
			}

			$token = 'room'.(count($this->talk['rooms']) + 1);
			$this->talk['rooms'][$token] = ['id' => (count($this->talk['rooms']) + 1), 'name' => $name, 'owner' => $owner, 'participants' => $participants];
			return ['token' => $token, 'id' => $this->talk['rooms'][$token]['id'], 'created' => true];
		});
		$store->method('heldCall')->willReturnCallback(function (\OCA\OpenRegister\Service\ExampleSet\HeldTalkCall $held): void {
			$start = new \DateTime((string) $held->call['start']);
			$end   = new \DateTime((string) $held->call['end']);
			$this->talk['messages'][] = ['room' => $held->token, 'message' => 'call_started', 'at' => $start->format('c')];
			$this->talk['messages'][] = ['room' => $held->token, 'message' => 'call_ended', 'at' => $end->format('c'), 'users' => $held->joined, 'duration' => ($end->getTimestamp() - $start->getTimestamp())];
		});
		$store->method('roomExists')->willReturnCallback(fn (string $token): bool => isset($this->talk['rooms'][$token]));
		$store->method('deleteRoom')->willReturnCallback(function (string $token): void {
			unset($this->talk['rooms'][$token]);
			$this->talk['messages'] = array_values(array_filter($this->talk['messages'], static fn (array $message): bool => $message['room'] !== $token));
		});

		return $store;
	}//end talkStore()

	/**
	 * A Talk link mapper over $talkLinks.
	 *
	 * @return TalkLinkMapper
	 */
	private function talkLinkMapper(): TalkLinkMapper {
		$mapper = $this->createMock(TalkLinkMapper::class);
		$mapper->method('insert')->willReturnCallback(function (TalkLink $link): TalkLink {
			$link->setId(count($this->talkLinks) + 1);
			$this->talkLinks[$link->getId()] = $link;
			return $link;
		});
		$mapper->method('findByObjectAndRoom')->willReturnCallback(function (string $objectUuid, string $roomToken): ?TalkLink {
			foreach ($this->talkLinks as $link) {
				if ($link->getObjectUuid() === $objectUuid && $link->getRoomToken() === $roomToken) {
					return $link;
				}
			}

			return null;
		});
		$mapper->method('deleteByObjectAndRoom')->willReturnCallback(function (string $objectUuid, string $roomToken): int {
			$before          = count($this->talkLinks);
			$this->talkLinks = array_filter($this->talkLinks, static fn (TalkLink $link): bool => !($link->getObjectUuid() === $objectUuid && $link->getRoomToken() === $roomToken));
			return $before - count($this->talkLinks);
		});

		return $mapper;
	}//end talkLinkMapper()

	/**
	 * A Deck store over $deck: rows found by title, written with the next id, deleted by id.
	 *
	 * @return ExampleSetDeckStore
	 */
	private function deckStore(): ExampleSetDeckStore {
		$store = $this->createMock(ExampleSetDeckStore::class);
		$add   = function (string $kind, array $row): int {
			$id = (count($this->deck['boards']) + count($this->deck['stacks']) + count($this->deck['labels']) + count($this->deck['cards']) + 1);
			while (isset($this->deck[$kind][$id]) === true) {
				$id++;
			}

			$this->deck[$kind][$id] = $row;
			return $id;
		};
		$find  = function (string $kind, string $key, int|string $value, string $title): ?int {
			foreach ($this->deck[$kind] as $id => $row) {
				if ($row[$key] === $value && $row['title'] === $title) {
					return $id;
				}
			}

			return null;
		};
		$store->method('available')->willReturnCallback(fn (): bool => $this->deckInstalled);
		$store->method('board')->willReturnCallback(function (\OCA\OpenRegister\Service\ExampleSet\DeckBoardRequest $board) use ($find, $add): array {
			$found = $find('boards', 'owner', $board->owner, $board->title);
			return $found !== null ? ['id' => $found, 'created' => false] : ['id' => $add('boards', ['owner' => $board->owner, 'title' => $board->title, 'groups' => $board->groups]), 'created' => true];
		});
		$store->method('stack')->willReturnCallback(function (int $board, string $title) use ($find, $add): array {
			$found = $find('stacks', 'board', $board, $title);
			return $found !== null ? ['id' => $found, 'created' => false] : ['id' => $add('stacks', ['board' => $board, 'title' => $title]), 'created' => true];
		});
		$store->method('label')->willReturnCallback(function (int $board, array $label) use ($find, $add): array {
			[$title, $color] = [$label['title'], $label['color']];
			$found = $find('labels', 'board', $board, $title);
			return $found !== null ? ['id' => $found, 'created' => false] : ['id' => $add('labels', ['board' => $board, 'title' => $title, 'color' => $color]), 'created' => true];
		});
		$store->method('insertCard')->willReturnCallback(
			fn (int $stack, array $card): int => $add(
				'cards',
				['stack' => $stack, 'owner' => $card['owner'], 'title' => $card['title'], 'due' => $card['due']?->format('Y-m-d'), 'labels' => $card['labels'], 'assignees' => $card['assignees']]
			)
		);
		$store->method('cardExists')->willReturnCallback(fn (int $card): bool => isset($this->deck['cards'][$card]));
		$store->method('deleteCard')->willReturnCallback(function (int $card): void {
			unset($this->deck['cards'][$card]);
		});
		$store->method('deleteLabel')->willReturnCallback(function (int $label): void {
			unset($this->deck['labels'][$label]);
		});
		$store->method('deleteUnused')->willReturnCallback(function (?int $stack, ?int $board): void {
			if ($stack !== null && array_filter($this->deck['cards'], static fn (array $card): bool => $card['stack'] === $stack) === []) {
				unset($this->deck['stacks'][$stack]);
			}

			if ($board !== null && array_filter($this->deck['stacks'], static fn (array $row): bool => $row['board'] === $board) === []) {
				unset($this->deck['boards'][$board]);
				$this->deck['labels'] = array_filter($this->deck['labels'], static fn (array $row): bool => $row['board'] !== $board);
			}
		});

		return $store;
	}

	/**
	 * A CalDAV backend over $calendars and $calendarObjects.
	 *
	 * @return CalDavBackend
	 */
	private function caldav(): CalDavBackend {
		$backend = $this->createMock(CalDavBackend::class);
		$backend->method('getCalendarsForUser')->willReturnCallback(function (string $principal): array {
			$rows = [];
			foreach ($this->calendars as $id => $calendar) {
				if ($calendar['principal'] === $principal) {
					$rows[] = ['id' => $id, 'uri' => $calendar['uri']];
				}
			}

			return $rows;
		});
		$backend->method('createCalendar')->willReturnCallback(function (string $principal, string $uri, array $properties): int {
			$id                   = (count($this->calendars) + 1);
			$this->calendars[$id] = ['principal' => $principal, 'uri' => $uri];
			return $id;
		});
		$backend->method('createCalendarObject')->willReturnCallback(function (int $calendarId, string $uri, string $data): string {
			$this->calendarObjects[$calendarId.' '.$uri] = $data;
			return 'etag';
		});
		$backend->method('getCalendarObject')->willReturnCallback(
			fn (int $calendarId, string $uri): ?array => (isset($this->calendarObjects[$calendarId.' '.$uri]) === true ? ['uri' => $uri] : null)
		);
		$backend->method('deleteCalendarObject')->willReturnCallback(function (int $calendarId, string $uri): void {
			unset($this->calendarObjects[$calendarId.' '.$uri]);
		});

		return $backend;
	}

	/**
	 * A case plan service whose convergent import puts the definition's items
	 * (nested under `children`) in $caseItems, creating only keys not held yet.
	 *
	 * @return CasePlanService
	 */
	private function casePlans(): CasePlanService {
		$service = $this->createMock(CasePlanService::class);
		$service->method('ensureItems')->willReturnCallback(
			function (\OCA\OpenRegister\Service\Case\CaseAnchor $anchor, array $definition, array $history, string $app): array {
				$objectUuid = $anchor->objectUuid;
				$this->casePlanActors[] = $app;
				$created = [];
				$walk    = function (array $nodes) use (&$walk, &$created, $objectUuid): void {
					foreach ($nodes as $node) {
						$key = (string) $node['key'];
						if (isset($this->caseItems[$objectUuid.' '.$key]) === false) {
							$item = new CaseItem();
							$item->setObjectUuid($objectUuid);
							$item->setItemKey($key);
							$item->setState((string) ($node['state'] ?? 'available'));
							$this->caseItems[$objectUuid.' '.$key] = $item;
							$created[] = $key;
						}

						$walk((array) ($node['children'] ?? []));
					}
				};
				$walk((array) $definition['items']);
				return ['created' => $created, 'existing' => [], 'items' => []];
			}
		);

		return $service;
	}

	/**
	 * A case item mapper over $caseItems.
	 *
	 * @return CaseItemMapper
	 */
	private function caseItemMapper(): CaseItemMapper {
		$mapper = $this->createMock(CaseItemMapper::class);
		$mapper->method('findByObject')->willReturnCallback(
			fn (string $objectUuid): array => array_values(array_filter($this->caseItems, static fn (CaseItem $item): bool => $item->getObjectUuid() === $objectUuid))
		);
		$mapper->method('delete')->willReturnCallback(function (CaseItem $item): CaseItem {
			unset($this->caseItems[$item->getObjectUuid().' '.$item->getItemKey()]);
			return $item;
		});

		return $mapper;
	}

	/**
	 * A calendar link mapper over $calendarLinks.
	 *
	 * @return CalendarLinkMapper
	 */
	private function calendarLinkMapper(): CalendarLinkMapper {
		$mapper = $this->createMock(CalendarLinkMapper::class);
		$mapper->method('insert')->willReturnCallback(function (CalendarLink $link): CalendarLink {
			$link->setId(count($this->calendarLinks) + 1);
			$this->calendarLinks[$link->getId()] = $link;
			return $link;
		});
		$mapper->method('deleteByObjectAndEvent')->willReturnCallback(function (string $objectUuid, string $eventUid): int {
			$before              = count($this->calendarLinks);
			$this->calendarLinks = array_filter(
				$this->calendarLinks,
				static fn (CalendarLink $link): bool => !($link->getObjectUuid() === $objectUuid && $link->getEventUid() === $eventUid)
			);
			return $before - count($this->calendarLinks);
		});

		return $mapper;
	}

	/**
	 * A Deck link mapper over $deckLinks.
	 *
	 * @return DeckLinkMapper
	 */
	private function deckLinkMapper(): DeckLinkMapper {
		$mapper = $this->createMock(DeckLinkMapper::class);
		$mapper->method('insert')->willReturnCallback(function (DeckLink $link): DeckLink {
			$link->setId(count($this->deckLinks) + 1);
			$this->deckLinks[$link->getId()] = $link;
			return $link;
		});
		$mapper->method('deleteByObjectAndCard')->willReturnCallback(function (string $objectUuid, int $cardId): int {
			$before          = count($this->deckLinks);
			$this->deckLinks = array_filter($this->deckLinks, static fn (DeckLink $link): bool => !($link->getObjectUuid() === $objectUuid && $link->getCardId() === $cardId));
			return $before - count($this->deckLinks);
		});

		return $mapper;
	}

	/**
	 * An email link mapper over $emailLinks.
	 *
	 * @return EmailLinkMapper
	 */
	private function emailLinkMapper(): EmailLinkMapper {
		$mapper = $this->createMock(EmailLinkMapper::class);
		$mapper->method('insert')->willReturnCallback(function (EmailLink $link): EmailLink {
			$link->setId(count($this->emailLinks) + 1);
			$this->emailLinks[$link->getId()] = $link;
			return $link;
		});
		$mapper->method('find')->willReturnCallback(function (int $id): EmailLink {
			if (isset($this->emailLinks[$id]) === false) {
				throw new DoesNotExistException('no email link '.$id);
			}

			return $this->emailLinks[$id];
		});
		$mapper->method('delete')->willReturnCallback(function (EmailLink $link): EmailLink {
			unset($this->emailLinks[$link->getId()]);
			return $link;
		});

		return $mapper;
	}//end emailLinkMapper()

	/**
	 * A flow run mapper over $flowRuns, keyed by uuid.
	 *
	 * @return FlowRunMapper
	 */
	private function flowRunMapper(): FlowRunMapper {
		$mapper = $this->createMock(FlowRunMapper::class);
		$mapper->method('insert')->willReturnCallback(function (FlowRun $run): FlowRun {
			$this->flowRuns[(string) $run->getUuid()] = $run;
			return $run;
		});
		$mapper->method('findByUuid')->willReturnCallback(
			fn (string $uuid): FlowRun => ($this->flowRuns[$uuid] ?? throw new DoesNotExistException('no run '.$uuid))
		);
		$mapper->method('update')->willReturnCallback(function (FlowRun $run): FlowRun {
			$this->flowRuns[(string) $run->getUuid()] = $run;
			return $run;
		});

		return $mapper;
	}

	/**
	 * A task audit mapper that appends to $taskAudits.
	 *
	 * @return TaskAuditMapper
	 */
	private function taskAuditMapper(): TaskAuditMapper {
		$mapper = $this->createMock(TaskAuditMapper::class);
		$mapper->method('insert')->willReturnCallback(function (TaskAudit $entry): TaskAudit {
			$this->taskAudits[] = $entry;
			return $entry;
		});

		return $mapper;
	}

	/**
	 * An organisation service that puts new entities in org-1.
	 *
	 * @return OrganisationService
	 */
	private function organisationService(): OrganisationService {
		$service = $this->createMock(OrganisationService::class);
		$service->method('getOrganisationForNewEntity')->willReturn('org-1');

		return $service;
	}

	/**
	 * A comments manager over $notes, keyed by comment id.
	 *
	 * @return ICommentsManager
	 */
	private function commentsManager(): ICommentsManager {
		$pending = [];
		$manager = $this->createMock(ICommentsManager::class);
		$manager->method('create')->willReturnCallback(function (string $actorType, string $actorId, string $objectType, string $objectId) use (&$pending): IComment {
			$state   = new \ArrayObject(['user' => $actorId, 'object' => $objectId, 'message' => '', 'createdAt' => null, 'id' => '']);
			$comment = $this->createMock(IComment::class);
			$comment->method('setMessage')->willReturnCallback(function (string $message) use ($state, $comment): IComment {
				$state['message'] = $message;
				return $comment;
			});
			$comment->method('setVerb')->willReturn($comment);
			$comment->method('setCreationDateTime')->willReturnCallback(function (\DateTime $at) use ($state, $comment): IComment {
				$state['createdAt'] = $at;
				return $comment;
			});
			$comment->method('getId')->willReturnCallback(fn (): string => (string) $state['id']);
			$pending[spl_object_id($comment)] = $state;
			return $comment;
		});
		$manager->method('save')->willReturnCallback(function (IComment $comment) use (&$pending): bool {
			$state       = $pending[spl_object_id($comment)];
			$state['id'] = (string) (count($this->notes) + 100);
			$this->notes[$state['id']] = ['user' => $state['user'], 'object' => $state['object'], 'message' => $state['message'], 'createdAt' => $state['createdAt']];
			return true;
		});
		$manager->method('get')->willReturnCallback(function (string $id): IComment {
			if (isset($this->notes[$id]) === false) {
				throw new CommentNotFoundException();
			}

			return $this->createMock(IComment::class);
		});
		$manager->method('delete')->willReturnCallback(function (string $id): bool {
			if (isset($this->notes[$id]) === false) {
				throw new CommentNotFoundException();
			}

			unset($this->notes[$id]);
			return true;
		});

		return $manager;
	}

	/**
	 * A read-state mapper over $readStates, keyed `<user> <object uuid>`.
	 *
	 * @return ObjectReadStateMapper
	 */
	private function readStateMapper(): ObjectReadStateMapper {
		$mapper = $this->createMock(ObjectReadStateMapper::class);
		$mapper->method('markSeen')->willReturnCallback(
			function (ObjectReadState $sighting): ObjectReadState {
				$this->readStates[$sighting->getUserId().' '.$sighting->getObjectUuid()] = ($sighting->getLastSeenAt() ?? new \DateTime());
				return new ObjectReadState();
			}
		);
		$mapper->method('findOne')->willReturnCallback(fn (string $userId, string $objectUuid): ?ObjectReadState => (isset($this->readStates[$userId.' '.$objectUuid]) === true ? new ObjectReadState() : null));
		$mapper->method('markUnread')->willReturnCallback(function (string $userId, string $objectUuid): bool {
			$had = isset($this->readStates[$userId.' '.$objectUuid]);
			unset($this->readStates[$userId.' '.$objectUuid]);
			return $had;
		});

		return $mapper;
	}

	/**
	 * The Core object reader port's read states over $readStates, keyed `<user> <object uuid>`.
	 *
	 * @return \OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface
	 */
	private function readStateReader(): \OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface {
		$reader = $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface::class);
		$reader->method('markSeen')->willReturnCallback(
			function (string $userId, string $objectUuid, ?string $register=null, ?string $schema=null, ?\DateTime $seenAt=null): void {
				$this->readStates[$userId.' '.$objectUuid] = ($seenAt ?? new \DateTime());
			}
		);
		$reader->method('readState')->willReturnCallback(fn (string $userId, string $objectUuid): ?ObjectReadState => (isset($this->readStates[$userId.' '.$objectUuid]) === true ? new ObjectReadState() : null));
		$reader->method('markUnread')->willReturnCallback(function (string $userId, string $objectUuid): bool {
			$had = isset($this->readStates[$userId.' '.$objectUuid]);
			unset($this->readStates[$userId.' '.$objectUuid]);
			return $had;
		});

		return $reader;
	}

	/**
	 * The follows port over $follows, keyed `<user> <object uuid>`, storing what the watcher mapper would.
	 *
	 * @return ObjectFollowsInterface
	 */
	private function objectFollows(): ObjectFollowsInterface {
		$follows = $this->createMock(ObjectFollowsInterface::class);
		$follows->method('restoreFollow')->willReturnCallback(
			function (string $userId, array $follow): void {
				$watcher = new Watcher();
				$watcher->setUserId($userId);
				$watcher->setObjectUuid((string) $follow['objectUuid']);
				$watcher->setRegister($follow['register'] ?? null);
				$watcher->setSchema($follow['schema'] ?? null);
				$watcher->setNotify($follow['notify'] ?? true);
				$this->follows[$userId.' '.$watcher->getObjectUuid()] = $watcher;
			}
		);
		$follows->method('isFollowing')->willReturnCallback(fn (string $userId, string $objectUuid): bool => isset($this->follows[$userId.' '.$objectUuid]));
		$follows->method('forgetFollow')->willReturnCallback(function (string $userId, string $objectUuid): bool {
			$had = isset($this->follows[$userId.' '.$objectUuid]);
			unset($this->follows[$userId.' '.$objectUuid]);
			return $had;
		});

		return $follows;
	}

	/**
	 * A party role service whose trusted import puts a link in $partyLinks.
	 *
	 * @return PartyRoleService
	 */
	private function partyRoles(): PartyRoleService {
		$roles = $this->createMock(PartyRoleService::class);
		$roles->method('importParty')->willReturnCallback(
			function (ObjectEntity $object, array $payload, string $linkedBy): ContactLink {
				$objectUuid = (string) $object->getUuid();
				$registerId = (int) $object->getRegister();
				if (str_starts_with((string) $payload['partyUuid'], 'not-a-party') === true) {
					throw new \Exception('Object "'.$payload['partyUuid'].'" is not a party', 400);
				}

				$this->partyLinks[$objectUuid.' '.$payload['partyUuid'].' '.$payload['role']] = ['payload' => $payload, 'linkedBy' => $linkedBy, 'registerId' => $registerId];
				return new ContactLink();
			}
		);
		$roles->method('removeParty')->willReturnCallback(function (string $objectUuid, PartyHolding $holding): int {
			unset($this->partyLinks[$objectUuid.' '.$holding->partyUuid.' '.$holding->role]);
			return 1;
		});

		return $roles;
	}

	/**
	 * A party service as an occ install meets it: `find` reads with RBAC and
	 * no user, which a schema refusing "Anonymous" answers with null;
	 * `findUnscoped` finds every object.
	 *
	 * @return PartyService
	 */
	private function partyService(): PartyService {
		$parties = $this->createMock(PartyService::class);
		$parties->method('find')->willReturn(null);
		$parties->method('findUnscoped')->willReturnCallback(fn (string $uuid): ?ObjectEntity => $this->installedObject(uuid: $uuid));

		return $parties;
	}

	/**
	 * The object layer as an occ install meets it: a read with rbac and
	 * multitenancy off finds every object, a scoped read finds none.
	 *
	 * @return ObjectOperationsInterface
	 */
	private function objectLayer(): ObjectOperationsInterface {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturnCallback(
			fn (int|string $id, mixed $options = null, bool $rbac = true, bool $multitenancy = true): ?ObjectEntity => (
				$rbac === false && $multitenancy === false ? $this->installedObject(uuid: (string) $id) : null
			)
		);

		return $objects;
	}

	/**
	 * The object an install finds for a uuid: none for a task or a "missing" uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return ObjectEntity|null
	 */
	private function installedObject(string $uuid): ?ObjectEntity {
		// A task is not an object, as on an instance.
		if (str_starts_with($uuid, 'missing') === true || isset($this->engineTasks[$uuid]) === true) {
			return null;
		}

		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setRegister('7');
		$object->setSchema('9');
		$object->setOwner($this->store->owners[$uuid] ?? null);
		return $object;
	}

	/**
	 * A link mapper over $partyLinks.
	 *
	 * @return ContactLinkMapper
	 */
	private function contactLinks(): ContactLinkMapper {
		$links = $this->createMock(ContactLinkMapper::class);
		$links->method('findByObjectContactAndRole')->willReturnCallback(
			function (PersonLinkRef $ref): ?ContactLink {
				[$objectUuid, $contactUid, $role] = [$ref->objectUuid, $ref->contactUid, $ref->role];
				foreach (array_keys($this->partyLinks) as $key) {
					[$object, $party, $linkRole] = explode(' ', $key, 3);
					if ($object === $objectUuid && ContactLink::partyUid(partyUuid: $party) === $contactUid && $linkRole === $role) {
						return new ContactLink();
					}
				}

				return null;
			}
		);

		return $links;
	}

	/**
	 * A stored moment as the set's local wall time, `Y-m-d H:i` in Amsterdam.
	 *
	 * @param \DateTimeInterface|null $moment The moment.
	 *
	 * @return string|null
	 */
	protected function local(?\DateTimeInterface $moment): ?string {
		if ($moment === null) {
			return null;
		}

		return DateTimeImmutable::createFromInterface($moment)->setTimezone(new DateTimeZone('Europe/Amsterdam'))->format('Y-m-d H:i');
	}

	/**
	 * A fixed install day.
	 *
	 * @return DateTimeImmutable
	 */
	protected function today(): DateTimeImmutable {
		return new DateTimeImmutable('2026-10-13 12:00', new DateTimeZone('Europe/Amsterdam'));
	}

	/**
	 * An app config over $appValues and $sensitive.
	 *
	 * @return IAppConfig
	 */
	private function appConfigOfApps(): IAppConfig {
		$config = $this->createMock(IAppConfig::class);
		$config->method('hasKey')->willReturnCallback(fn (string $app, string $key): bool => isset($this->appValues[$app][$key]));
		$config->method('isSensitive')->willReturnCallback(fn (string $app, string $key): bool => ($this->sensitive[$app][$key] ?? false));
		// As Nextcloud's typed app config: a key written as an integer is not read or written as text.
		$config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => (($this->appTypes[$app][$key] ?? 'string') === 'int'
				? throw new \RuntimeException('the key '.$key.' is typed int')
				: ($this->appValues[$app][$key] ?? $default))
		);
		$config->method('getValueInt')->willReturnCallback(fn (string $app, string $key, int $default = 0): int => (int) ($this->appValues[$app][$key] ?? $default));
		$config->method('setValueInt')->willReturnCallback(
			function (string $app, string $key, int $value): bool {
				$this->appValues[$app][$key] = (string) $value;
				$this->appTypes[$app][$key]  = 'int';
				return true;
			}
		);
		$config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value, bool $lazy = false, bool $sensitive = false): bool {
				if (($this->appTypes[$app][$key] ?? 'string') === 'int') {
					throw new \RuntimeException('the key '.$key.' is typed int');
				}

				$this->appValues[$app][$key] = $value;
				$this->sensitive[$app][$key] = $sensitive;
				return true;
			}
		);
		$config->method('getValueBool')->willReturnCallback(fn (string $app, string $key, bool $default = false): bool => (($this->appValues[$app][$key] ?? ($default ? '1' : '0')) === '1'));
		$config->method('setValueBool')->willReturnCallback(
			function (string $app, string $key, bool $value): bool {
				$this->appValues[$app][$key] = ($value ? '1' : '0');
				$this->appTypes[$app][$key]  = 'bool';
				return true;
			}
		);
		$config->method('deleteKey')->willReturnCallback(function (string $app, string $key): void {
			unset($this->appValues[$app][$key], $this->sensitive[$app][$key], $this->appTypes[$app][$key]);
		});

		return $config;
	}

	/**
	 * A random source that gives a fixed text.
	 *
	 * @return ISecureRandom
	 */
	private function random(): ISecureRandom {
		$random = $this->createMock(ISecureRandom::class);
		$random->method('generate')->willReturnCallback(static fn (int $length): string => str_repeat('r', $length));

		return $random;
	}

	/**
	 * OpenRegister's FileService over $files.
	 *
	 * @return FileService
	 */
	private function fileService(): FileService {
		$service = $this->createMock(FileService::class);
		$service->method('addFile')->willReturnCallback(
			function (FileTarget $target, FileUpload $upload): File {
				[$objectEntity, $fileName, $content, $share] = [(string) $target->object, $upload->fileName, $upload->content, $upload->share];
				$id = (string) (count($this->files, COUNT_RECURSIVE) + 100);
				if (in_array($fileName, $this->scannerRefusesFiles, true) === false) {
					$this->files[$objectEntity][$id] = ['name' => $fileName, 'shared' => $share, 'content' => (string) $content];
				}

				$file = $this->createMock(File::class);
				$file->method('getId')->willReturn((int) $id);
				return $file;
			}
		);
		$service->method('getFiles')->willReturnCallback(function (string $object): array {
			$nodes = [];
			foreach (($this->files[$object] ?? []) as $file) {
				$node = $this->createMock(File::class);
				$node->method('getName')->willReturn($file['name']);
				$nodes[] = $node;
			}
			return $nodes;
		});
		// As the real FileService: an id handed over without its object is
		// resolved against getObjectFolder(null), which throws; only a node
		// found by id (in OpenRegister's own account) can be deleted.
		$service->method('getFileById')->willReturnCallback(function (int $fileId): ?File {
			foreach ($this->files as $files) {
				if (isset($files[(string) $fileId]) === true) {
					$node = $this->createMock(File::class);
					$node->method('getId')->willReturn($fileId);
					$node->method('getSize')->willReturn(strlen($files[(string) $fileId]['content']));
					return $node;
				}
			}
			return null;
		});
		$service->method('deleteFile')->willReturnCallback(function (mixed $file): bool {
			if ($file instanceof File === false) {
				throw new \TypeError('FolderManagementHandler::getObjectFolder(): Argument #1 ($objectEntity) must be of type ObjectEntity|string, null given');
			}
			if (in_array($file->getId(), $this->undeletableFiles, true) === true) {
				throw new \RuntimeException('File is not deletable by the current session');
			}
			foreach ($this->files as $object => $files) {
				unset($this->files[$object][(string) $file->getId()]);
			}
			return true;
		});

		return $service;
	}

	/**
	 * The organisation object counter, counting an organisation's live objects from $organisationObjects.
	 *
	 * @return OrganisationObjectCountInterface
	 */
	private function organisationObjectCounter(): OrganisationObjectCountInterface {
		$reader = $this->createMock(OrganisationObjectCountInterface::class);
		$reader->method('countOrganisationObjects')->willReturnCallback(
			fn (string $organisationUuid): int => ($this->organisationObjects[$organisationUuid] ?? 0)
		);

		return $reader;
	}//end organisationObjectCounter()

	/**
	 * OpenRegister's organisation mapper over $organisations.
	 *
	 * @return OrganisationMapper
	 */
	private function organisationMapper(): OrganisationMapper {
		$mapper = $this->createMock(OrganisationMapper::class);
		$mapper->method('findAll')->willReturnCallback(fn (): array => array_values($this->organisations));
		$mapper->method('findBySlug')->willReturnCallback(function (string $slug): Organisation {
			foreach ($this->organisations as $organisation) {
				if ($organisation->getSlug() === $slug) {
					return $organisation;
				}
			}
			throw new DoesNotExistException('no such organisation');
		});
		$mapper->method('findByUuid')->willReturnCallback(fn (string $uuid): Organisation => ($this->organisations[$uuid] ?? throw new DoesNotExistException('gone')));

		$mapper->method('insert')->willReturnCallback(function (Organisation $organisation): Organisation {
			$organisation->setUuid('org-'.(count($this->organisations) + 1));
			$this->organisations[(string) $organisation->getUuid()] = $organisation;
			return $organisation;
		});
		$mapper->method('delete')->willReturnCallback(function (Organisation $organisation): Organisation {
			if ($this->organisationDeleteFails === true) {
				throw new \RuntimeException('organisation table locked');
			}

			unset($this->organisations[(string) $organisation->getUuid()]);
			return $organisation;
		});

		return $mapper;
	}

	/**
	 * Remove a folder and everything in it.
	 *
	 * @param string $path The folder.
	 *
	 * @return void
	 */
	private function removeTree(string $path): void {
		if ($path === '' || is_dir($path) === false) {
			return;
		}

		foreach ((array) scandir($path) as $entry) {
			if ($entry === '.' || $entry === '..') {
				continue;
			}

			$child = $path.'/'.$entry;
			if (is_dir($child) === true) {
				$this->removeTree(path: $child);
				continue;
			}

			unlink($child);
		}

		rmdir($path);
	}

	/**
	 * A dispatcher that keeps what the installer announces.
	 *
	 * @return \OCP\EventDispatcher\IEventDispatcher
	 */
	protected function eventsOfTheInstall(): \OCP\EventDispatcher\IEventDispatcher {
		$events = $this->createMock(\OCP\EventDispatcher\IEventDispatcher::class);
		$events->method('dispatchTyped')->willReturnCallback(function (object $event): void {
			$this->dispatched[] = $event;
		});

		return $events;
	}
}
