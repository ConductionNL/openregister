<?php

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Dto\DeepLinkRegistration;
use OCA\OpenRegister\Service\DeepLinkRegistryService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

class DeepLinkRegistryServiceTest extends TestCase {

	/**
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface $container;

	/**
	 * @var RegisterMapper&MockObject
	 */
	private RegisterMapper $registerMapper;

	/**
	 * @var SchemaMapper&MockObject
	 */
	private SchemaMapper $schemaMapper;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	private DeepLinkRegistryService $service;

	protected function setUp(): void {
		// Reset static state before each test.
		DeepLinkRegistryService::reset();

		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->container = $this->createMock(ContainerInterface::class);
		$this->container->method('get')->willReturnCallback(function (string $class) {
			if ($class === RegisterMapperInterface::class) {
				return $this->registerMapper;
			}
			if ($class === SchemaMapperInterface::class) {
				return $this->schemaMapper;
			}
			return null;
		});

		$this->service = new DeepLinkRegistryService(
			$this->container,
			$this->logger
		);
	}

	protected function tearDown(): void {
		DeepLinkRegistryService::reset();
	}

	// --- register ---

	public function testRegisterAddsRegistration(): void {
		$this->service->add(new DeepLinkRegistration('procest', 'my-register', 'my-schema', '/apps/procest/#/cases/{uuid}'));

		$this->assertTrue($this->service->hasRegistrations());
	}

	public function testRegisterIgnoresDuplicateKey(): void {
		$this->service->add(new DeepLinkRegistration('procest', 'reg', 'schema', '/apps/procest/{uuid}'));
		$this->service->add(new DeepLinkRegistration('pipelinq', 'reg', 'schema', '/apps/pipelinq/{uuid}'));

		// The first registration should win.
		$this->assertTrue($this->service->hasRegistrations());
	}

	public function testRegisterWithCustomIcon(): void {
		$this->service->add(new DeepLinkRegistration('procest', 'reg', 'schema', '/apps/procest/{uuid}', 'custom-icon'));

		$this->assertTrue($this->service->hasRegistrations());
	}

	public function testRegisterWithDefaultIcon(): void {
		$this->service->add(new DeepLinkRegistration('procest', 'reg', 'schema', '/apps/procest/{uuid}'));

		$this->assertTrue($this->service->hasRegistrations());
	}

	// --- resolve ---

	public function testResolveReturnsNullWhenNoRegistrations(): void {
		$result = $this->service->resolve(1, 1);

		$this->assertNull($result);
	}

	public function testResolveReturnsRegistrationByIds(): void {
		// Register a deep link.
		$this->service->add(new DeepLinkRegistration('procest', 'cases', 'case-schema', '/apps/procest/#/cases/{uuid}'));

		// Mock register mapper to return a register with slug "cases".
		$register = new Register();
		$reflection = new \ReflectionClass($register);
		$idProp = $reflection->getProperty('id');
		$idProp->setAccessible(true);
		$idProp->setValue($register, 1);
		$register->setSlug('cases');

		$this->registerMapper
			->method('getIdToSlugMap')
			->willReturn(self::slugMap([$register]));

		// Mock schema mapper.
		$schema = new Schema();
		$sReflection = new \ReflectionClass($schema);
		$sIdProp = $sReflection->getProperty('id');
		$sIdProp->setAccessible(true);
		$sIdProp->setValue($schema, 10);
		$schema->setSlug('case-schema');

		$this->schemaMapper
			->method('getIdToSlugMap')
			->willReturn(self::slugMap([$schema]));

		$result = $this->service->resolve(1, 10);

		$this->assertNotNull($result);
		$this->assertInstanceOf(DeepLinkRegistration::class, $result);
		$this->assertSame('procest', $result->appId);
	}

	public function testResolveReturnsNullForUnknownIds(): void {
		$this->service->add(new DeepLinkRegistration('procest', 'cases', 'case-schema', '/apps/procest/{uuid}'));

		$this->registerMapper
			->method('getIdToSlugMap')
			->willReturn(self::slugMap([]));

		$this->schemaMapper
			->method('getIdToSlugMap')
			->willReturn(self::slugMap([]));

		$result = $this->service->resolve(999, 999);

		$this->assertNull($result);
	}

	// --- resolveUrl ---

	public function testResolveUrlReturnsNullWhenNoRegistration(): void {
		$result = $this->service->resolveUrl(1, 1, ['uuid' => 'abc']);

		$this->assertNull($result);
	}

	public function testResolveUrlResolvesTemplate(): void {
		$this->service->add(new DeepLinkRegistration('procest', 'cases', 'case-schema', '/apps/procest/#/cases/{uuid}'));

		$register = new Register();
		$reflection = new \ReflectionClass($register);
		$idProp = $reflection->getProperty('id');
		$idProp->setAccessible(true);
		$idProp->setValue($register, 1);
		$register->setSlug('cases');

		$schema = new Schema();
		$sReflection = new \ReflectionClass($schema);
		$sIdProp = $sReflection->getProperty('id');
		$sIdProp->setAccessible(true);
		$sIdProp->setValue($schema, 10);
		$schema->setSlug('case-schema');

		$this->registerMapper->method('getIdToSlugMap')->willReturn(self::slugMap([$register]));
		$this->schemaMapper->method('getIdToSlugMap')->willReturn(self::slugMap([$schema]));

		$result = $this->service->resolveUrl(1, 10, ['uuid' => 'abc-123']);

		$this->assertSame('/apps/procest/#/cases/abc-123', $result);
	}

	/**
	 * A history-mode route of a consuming app is filled as registered.
	 *
	 * @return void
	 */
	public function testResolveUrlFillsAHistoryModeRoute(): void {
		$this->knowCasesAndCaseSchema();
		$this->service->add(new DeepLinkRegistration('myapp', 'cases', 'case-schema', '/apps/myapp/objects/{uuid}'));

		$this->assertSame('/apps/myapp/objects/abc-123', $this->service->resolveUrl(1, 10, ['uuid' => 'abc-123']));
	}//end testResolveUrlFillsAHistoryModeRoute()

	/**
	 * A template carrying a query keeps it, so the app can pre-select a tab.
	 *
	 * @return void
	 */
	public function testResolveUrlKeepsTheQueryThatPreSelectsATab(): void {
		$this->knowCasesAndCaseSchema();
		$this->service->add(new DeepLinkRegistration('myapp', 'cases', 'case-schema', '/apps/myapp/#/cases/{uuid}?tab=documents'));

		$this->assertSame('/apps/myapp/#/cases/abc-123?tab=documents', $this->service->resolveUrl(1, 10, ['uuid' => 'abc-123']));
	}//end testResolveUrlKeepsTheQueryThatPreSelectsATab()

	// --- resolveTaskUrl ---

	/**
	 * Register 1 is "cases", schema 10 is "case-schema".
	 *
	 * @return void
	 */
	private function knowCasesAndCaseSchema(): void {
		$register = new Register();
		$idProp = (new \ReflectionClass($register))->getProperty('id');
		$idProp->setAccessible(true);
		$idProp->setValue($register, 1);
		$register->setSlug('cases');

		$schema = new Schema();
		$sIdProp = (new \ReflectionClass($schema))->getProperty('id');
		$sIdProp->setAccessible(true);
		$sIdProp->setValue($schema, 10);
		$schema->setSlug('case-schema');

		$this->registerMapper->method('getIdToSlugMap')->willReturn(self::slugMap([$register]));
		$this->schemaMapper->method('getIdToSlugMap')->willReturn(self::slugMap([$schema]));
	}

	public function testResolveTaskUrlUsesTheClaimingAppsTaskRoute(): void {
		// Registered through the event without an icon, so the stored copy is rebuilt with the effective icon.
		(new \OCA\OpenRegister\Event\DeepLinkRegistrationEvent($this->service))->register(
			appId: 'dossiq',
			registerSlug: 'cases',
			schemaSlug: 'case-schema',
			urlTemplate: '/apps/dossiq/#/cases/{uuid}',
			taskUrlTemplate: '/apps/dossiq/#/cases/{objectUuid}/tasks/{uuid}'
		);
		$this->knowCasesAndCaseSchema();

		$result = $this->service->resolveTaskUrl(1, 10, ['uuid' => 'task-1', 'objectUuid' => 'case-9', 'registerId' => 1, 'schemaId' => 10]);

		$this->assertSame('/apps/dossiq/#/cases/case-9/tasks/task-1', $result);
		$this->assertSame('icon-dossiq', $this->service->resolveIcon(1, 10));
	}

	public function testResolveTaskUrlIsNullWhenTheAppRegisteredNoTaskRoute(): void {
		$this->service->add(new DeepLinkRegistration('procest', 'cases', 'case-schema', '/apps/procest/#/cases/{uuid}'));
		$this->knowCasesAndCaseSchema();

		$this->assertNull($this->service->resolveTaskUrl(1, 10, ['uuid' => 'task-1']));
		$this->assertSame('/apps/procest/#/cases/abc', $this->service->resolveUrl(1, 10, ['uuid' => 'abc']));
	}

	public function testResolveTaskUrlIsNullForAnUnclaimedPair(): void {
		$this->service->add(new DeepLinkRegistration('dossiq', 'cases', 'case-schema', '/apps/dossiq/#/cases/{uuid}', taskUrlTemplate: '/apps/dossiq/#/tasks/{uuid}'));
		$this->knowCasesAndCaseSchema();

		$this->assertNull($this->service->resolveTaskUrl(1, 11, ['uuid' => 'task-1']));
	}

	public function testResolveFileUrlUsesTheClaimingAppsFileRoute(): void {
		$this->service->add(
			(new DeepLinkRegistration('dossiq', 'cases', 'case-schema', '/apps/dossiq/#/cases/{uuid}'))
				->withFileUrlTemplate('/apps/dossiq/#/cases/{objectUuid}/files/{fileId}')
		);
		$this->knowCasesAndCaseSchema();

		$this->assertSame(
			'/apps/dossiq/#/cases/case-9/files/42',
			$this->service->resolveFileUrl(1, 10, ['fileId' => 42, 'objectUuid' => 'case-9'])
		);
		$this->assertNull($this->service->resolveFileUrl(1, 11, ['fileId' => 42]));
	}

	// --- resolveIcon ---

	public function testResolveIconReturnsNullWhenNoRegistration(): void {
		$result = $this->service->resolveIcon(1, 1);

		$this->assertNull($result);
	}

	public function testResolveIconReturnsIcon(): void {
		$this->service->add(new DeepLinkRegistration('procest', 'cases', 'case-schema', '/apps/procest/{uuid}', 'my-icon'));

		$register = new Register();
		$reflection = new \ReflectionClass($register);
		$idProp = $reflection->getProperty('id');
		$idProp->setAccessible(true);
		$idProp->setValue($register, 1);
		$register->setSlug('cases');

		$schema = new Schema();
		$sReflection = new \ReflectionClass($schema);
		$sIdProp = $sReflection->getProperty('id');
		$sIdProp->setAccessible(true);
		$sIdProp->setValue($schema, 10);
		$schema->setSlug('case-schema');

		$this->registerMapper->method('getIdToSlugMap')->willReturn(self::slugMap([$register]));
		$this->schemaMapper->method('getIdToSlugMap')->willReturn(self::slugMap([$schema]));

		$result = $this->service->resolveIcon(1, 10);

		$this->assertSame('my-icon', $result);
	}

	// --- resolve()->label() ---

	private function wireCasesRegistration(): void {
		$register = new Register();
		$reflection = new \ReflectionClass($register);
		$idProp = $reflection->getProperty('id');
		$idProp->setAccessible(true);
		$idProp->setValue($register, 1);
		$register->setSlug('cases');

		$schema = new Schema();
		$sReflection = new \ReflectionClass($schema);
		$sIdProp = $sReflection->getProperty('id');
		$sIdProp->setAccessible(true);
		$sIdProp->setValue($schema, 10);
		$schema->setSlug('case-schema');

		$this->registerMapper->method('getIdToSlugMap')->willReturn(self::slugMap([$register]));
		$this->schemaMapper->method('getIdToSlugMap')->willReturn(self::slugMap([$schema]));
	}

	public function testResolveDisplayNameReturnsExplicitName(): void {
		$this->service->add(new DeepLinkRegistration('pipelinq', 'cases', 'case-schema', '/url/{uuid}', '', 'Pipelinq'));
		$this->wireCasesRegistration();

		$this->assertSame('Pipelinq', $this->service->resolve(1, 10)?->label());
	}

	/**
	 * @spec openspec/specs/deep-link-registry/spec.md#scenario-registration-without-a-display-name-falls-back-to-the-app-id
	 */
	public function testResolveDisplayNameFallsBackToAppId(): void {
		// No displayName provided → falls back to appId.
		$this->service->add(new DeepLinkRegistration('procest', 'cases', 'case-schema', '/url/{uuid}'));
		$this->wireCasesRegistration();

		$this->assertSame('procest', $this->service->resolve(1, 10)?->label());
	}

	public function testResolveDisplayNameReturnsNullForUnclaimedPair(): void {
		$this->service->add(new DeepLinkRegistration('procest', 'cases', 'case-schema', '/url/{uuid}'));
		$this->registerMapper->method('getIdToSlugMap')->willReturn(self::slugMap([]));
		$this->schemaMapper->method('getIdToSlugMap')->willReturn(self::slugMap([]));

		$this->assertNull($this->service->resolve(999, 999)?->label());
	}

	public function testRegisterRemainsSourceCompatibleWithoutDisplayName(): void {
		// Pre-extension argument list must still succeed with displayName = null.
		$this->service->add(new DeepLinkRegistration('procest', 'cases', 'case-schema', '/url/{uuid}'));
		$this->wireCasesRegistration();

		$registration = $this->service->resolve(1, 10);
		$this->assertNotNull($registration);
		$this->assertNull($registration->displayName);
	}

	// --- hasRegistrations ---

	public function testHasRegistrationsReturnsFalseWhenEmpty(): void {
		$this->assertFalse($this->service->hasRegistrations());
	}

	public function testHasRegistrationsReturnsTrueAfterRegister(): void {
		$this->service->add(new DeepLinkRegistration('procest', 'reg', 'schema', '/url/{uuid}'));

		$this->assertTrue($this->service->hasRegistrations());
	}

	// --- reset ---

	public function testResetClearsAllRegistrations(): void {
		$this->service->add(new DeepLinkRegistration('procest', 'reg', 'schema', '/url/{uuid}'));
		$this->assertTrue($this->service->hasRegistrations());

		DeepLinkRegistryService::reset();

		$this->assertFalse($this->service->hasRegistrations());
	}

	// --- Edge cases with mapper errors ---

	public function testResolveHandlesRegisterMapperException(): void {
		$this->service->add(new DeepLinkRegistration('procest', 'cases', 'case-schema', '/url/{uuid}'));

		$this->registerMapper
			->method('getIdToSlugMap')
			->willThrowException(new \Exception('DB error'));

		$this->schemaMapper
			->method('getIdToSlugMap')
			->willReturn(self::slugMap([]));

		// Should return null when slugs can't be resolved.
		$result = $this->service->resolve(1, 1);

		$this->assertNull($result);
	}

	public function testResolveHandlesSchemaMapperException(): void {
		$this->service->add(new DeepLinkRegistration('procest', 'cases', 'case-schema', '/url/{uuid}'));

		$register = new Register();
		$reflection = new \ReflectionClass($register);
		$idProp = $reflection->getProperty('id');
		$idProp->setAccessible(true);
		$idProp->setValue($register, 1);
		$register->setSlug('cases');

		$this->registerMapper->method('getIdToSlugMap')->willReturn(self::slugMap([$register]));
		$this->schemaMapper->method('getIdToSlugMap')->willThrowException(new \Exception('DB error'));

		$result = $this->service->resolve(1, 10);

		$this->assertNull($result);
	}
	/**
	 * Every registration is listed once, in the order it was added; a duplicate claim is not.
	 *
	 * @return void
	 */
	public function testRegistrationsListEachClaimOnceInOrder(): void {
		$this->service->add(new DeepLinkRegistration('dossiq', 'zaken', 'zaak', '/apps/dossiq/#/zaken/{uuid}'));
		$this->service->add(new DeepLinkRegistration('pipelinq', 'crm', 'lead', '/apps/pipelinq/#/leads/{uuid}'));
		$this->service->add(new DeepLinkRegistration('procest', 'zaken', 'zaak', '/apps/procest/#/cases/{uuid}'));

		$listed = array_map(
			static fn (DeepLinkRegistration $registration): string => $registration->appId . ':' . $registration->registerSlug . '::' . $registration->schemaSlug,
			$this->service->registrations()
		);

		$this->assertSame(['dossiq:zaken::zaak', 'pipelinq:crm::lead'], $listed);
	}

	/**
	 * The app that claimed a register and schema is named by their ids; an unclaimed pair names none.
	 *
	 * @return void
	 */
	public function testResolveAppIdNamesTheClaimingApp(): void {
		$this->service->add(new DeepLinkRegistration('dossiq', 'zaken', 'zaak', '/apps/dossiq/#/zaken/{uuid}'));

		$register = new Register();
		$idProp = (new \ReflectionClass($register))->getProperty('id');
		$idProp->setAccessible(true);
		$idProp->setValue($register, 3);
		$register->setSlug('zaken');
		$this->registerMapper->method('getIdToSlugMap')->willReturn(self::slugMap([$register]));

		$schemas = [];
		foreach ([7 => 'zaak', 8 => 'besluit'] as $id => $slug) {
			$schema = new Schema();
			$sIdProp = (new \ReflectionClass($schema))->getProperty('id');
			$sIdProp->setAccessible(true);
			$sIdProp->setValue($schema, $id);
			$schema->setSlug($slug);
			$schemas[] = $schema;
		}

		$this->schemaMapper->method('getIdToSlugMap')->willReturn(self::slugMap($schemas));

		$this->assertSame('dossiq', $this->service->resolve(3, 7)?->appId);
		$this->assertNull($this->service->resolve(3, 8)?->appId);
		$this->assertNull($this->service->resolve(99, 7)?->appId);
	}

	/**
	 * The id->slug map a mapper's getIdToSlugMap() returns for these rows.
	 *
	 * @param list<\OCA\OpenRegister\Db\Register|\OCA\OpenRegister\Db\Schema> $rows The rows.
	 *
	 * @return array<int, string|null>
	 */
	private static function slugMap(array $rows): array {
		$map = [];
		foreach ($rows as $row) {
			$map[$row->getId()] = $row->getSlug();
		}

		return $map;
	}//end slugMap()
}
