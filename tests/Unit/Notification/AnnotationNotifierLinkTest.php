<?php

/**
 * Regression: an object notification carried no link.
 *
 * Seen on cloud.conduction.nl on 8 October 2026: pipelinq's "Client changed"
 * notification arrived with `link: ""`, so clicking it went nowhere.
 * `AnnotationNotifier::prepare()` never called setLink(). It now links to the
 * owning app's detail page through the deep link registry, else to
 * OpenRegister's object view, and the implicit View action follows it.
 *
 * The registry here is the real DeepLinkRegistryService, fed through its own
 * register() call; only the container that resolves slugs is a double. The
 * notification double refuses a relative link the way Nextcloud's
 * Notification::setLink() and Action::setLink() do.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-an-object-notification-must-link-to-the-object
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notification;

use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Notification\AnnotationNotifier;
use OCA\OpenRegister\Notifications\Service\ObjectDeepLinks;
use OCA\OpenRegister\Service\DeepLinkRegistryService;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Notification\IAction;
use OCP\Notification\INotification;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Dto\DeepLinkRegistration;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Locks the link an object notification carries.
 */
class AnnotationNotifierLinkTest extends TestCase {

	private const BASE = 'https://cloud.example.org';

	/**
	 * The link the notification was given, or null.
	 */
	private ?string $notificationLink = null;

	/**
	 * Every action link set, as [label, link].
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $actionLinks = [];

	protected function setUp(): void {
		DeepLinkRegistryService::reset();
		$this->notificationLink = null;
		$this->actionLinks = [];
	}//end setUp()

	protected function tearDown(): void {
		DeepLinkRegistryService::reset();
	}//end tearDown()

	/**
	 * A real registry whose slug lookups answer register 7 = pipelinq, schema 12 = client.
	 *
	 * @return DeepLinkRegistryService The registry.
	 */
	private function makeRegistry(): DeepLinkRegistryService {
		$register = new Register();
		$register->setId(7);
		$register->setSlug('pipelinq');
		$schema = new Schema();
		$schema->setId(12);
		$schema->setSlug('client');

		$registerMapper = $this->createMock(RegisterMapper::class);
		$registerMapper->method('getIdToSlugMap')->willReturn(self::slugMap([$register]));
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('getIdToSlugMap')->willReturn(self::slugMap([$schema]));

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap(
			[
				[RegisterMapperInterface::class, $registerMapper],
				[SchemaMapperInterface::class, $schemaMapper],
			]
		);

		return new DeepLinkRegistryService($container, $this->createMock(LoggerInterface::class));
	}//end makeRegistry()

	/**
	 * Build the notifier on a URL generator that answers like a real instance.
	 *
	 * @param DeepLinkRegistryService|null    $registry The registry, or null for none.
	 * @param MagicObjectFinderInterface|null $objects  The object reader, or null for none.
	 *
	 * @return AnnotationNotifier The notifier.
	 */
	private function makeNotifier(?DeepLinkRegistryService $registry, ?MagicObjectFinderInterface $objects = null): AnnotationNotifier {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturn($l10n);

		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->method('imagePath')->willReturn('/custom_apps/openregister/img/app.svg');
		$urlGenerator->method('getAbsoluteURL')->willReturnCallback(static fn (string $url): string => self::BASE . $url);
		$urlGenerator->method('linkToRouteAbsolute')->willReturnCallback(
			static fn (string $route): string => $route === 'openregister.dashboard.page'
				? self::BASE . '/index.php/apps/openregister/'
				: self::BASE . '/index.php/apps/openregister/route/' . $route
		);

		return new AnnotationNotifier($factory, new ObjectDeepLinks($urlGenerator, $registry, $objects));
	}//end makeNotifier()

	/**
	 * A notification double that refuses a relative link, as Nextcloud does.
	 *
	 * @param array<string, mixed> $params The subject parameters.
	 *
	 * @return INotification The notification double.
	 */
	private function makeNotification(array $params): INotification {
		$refuseRelative = static function (string $link): void {
			if (str_starts_with($link, 'http://') === false && str_starts_with($link, 'https://') === false) {
				throw new InvalidArgumentException('link');
			}
		};

		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('openregister');
		$notification->method('getSubject')->willReturn('object_updated');
		$notification->method('getSubjectParameters')->willReturn($params);
		$notification->method('setParsedSubject')->willReturnSelf();
		$notification->method('setIcon')->willReturnSelf();
		// Only parsed actions reach the client through Nextcloud's API.
		$notification->expects($this->never())->method('addAction');
		$notification->method('addParsedAction')->willReturnSelf();
		$notification->method('setLink')->willReturnCallback(
			function (string $link) use ($notification, $refuseRelative) {
				$refuseRelative($link);
				$this->notificationLink = $link;
				return $notification;
			}
		);
		$notification->method('createAction')->willReturnCallback(
			function () use ($refuseRelative): IAction {
				$label = '';
				$action = $this->createMock(IAction::class);
				$action->method('setLabel')->willReturnSelf();
				$action->method('setParsedLabel')->willReturnCallback(
					function (string $value) use ($action, &$label) {
						$label = $value;
						return $action;
					}
				);
				$action->method('setPrimary')->willReturnSelf();
				$action->method('setLink')->willReturnCallback(
					function (string $link) use ($action, $refuseRelative, &$label) {
						$refuseRelative($link);
						$this->actionLinks[] = [$label, $link];
						return $action;
					}
				);
				return $action;
			}
		);

		return $notification;
	}//end makeNotification()

	public function testAClaimedSchemaLinksToTheOwningApp(): void {
		$registry = $this->makeRegistry();
		$registry->add(registration: new DeepLinkRegistration(appId: 'pipelinq', registerSlug: 'pipelinq', schemaSlug: 'client', urlTemplate: '/apps/pipelinq/clients/{uuid}'));

		$this->makeNotifier($registry)->prepare(
			$this->makeNotification(
				[
					'_text' => 'Client changed: Acme',
					'registerId' => 7,
					'schemaId' => 12,
					'objectUuid' => 'c-1',
				]
			),
			'en'
		);

		$this->assertSame(self::BASE . '/apps/pipelinq/clients/c-1', $this->notificationLink);
		$this->assertSame([['View', self::BASE . '/apps/pipelinq/clients/c-1']], $this->actionLinks);
	}//end testAClaimedSchemaLinksToTheOwningApp()

	public function testAnAbsoluteOwnedLinkIsKeptAsItIs(): void {
		$registry = $this->makeRegistry();
		$registry->add(registration: new DeepLinkRegistration(appId: 'pipelinq', registerSlug: 'pipelinq', schemaSlug: 'client', urlTemplate: 'https://crm.example/clients/{uuid}'));

		$this->makeNotifier($registry)->prepare(
			$this->makeNotification(
				[
					'_text' => 'Client changed: Acme',
					'registerId' => 7,
					'schemaId' => 12,
					'objectUuid' => 'c-1',
				]
			),
			'en'
		);

		$this->assertSame('https://crm.example/clients/c-1', $this->notificationLink);
		$this->assertSame([['View', 'https://crm.example/clients/c-1']], $this->actionLinks);
	}//end testAnAbsoluteOwnedLinkIsKeptAsItIs()

	public function testAnUnclaimedSchemaLinksToTheOpenRegisterObjectView(): void {
		$this->makeNotifier($this->makeRegistry())->prepare(
			$this->makeNotification(
				[
					'_text' => 'Schema item changed',
					'registerId' => 3,
					'schemaId' => 4,
					'objectUuid' => 'o-9',
				]
			),
			'en'
		);

		$expected = self::BASE . '/index.php/apps/openregister/objects/3/4/o-9';
		$this->assertSame($expected, $this->notificationLink);
		$this->assertSame([['View', $expected]], $this->actionLinks);
	}//end testAnUnclaimedSchemaLinksToTheOpenRegisterObjectView()

	public function testWithoutARegistryTheLinkStillPointsAtTheObject(): void {
		$this->makeNotifier(null)->prepare(
			$this->makeNotification(['registerId' => '3', 'schemaId' => '4', 'objectUuid' => 'o-9', 'objectTitle' => 'X']),
			'en'
		);

		$this->assertSame(
			self::BASE . '/index.php/apps/openregister/objects/3/4/o-9',
			$this->notificationLink
		);
	}//end testWithoutARegistryTheLinkStillPointsAtTheObject()

	public function testANotificationWithoutAnObjectGetsNoLink(): void {
		$this->makeNotifier($this->makeRegistry())->prepare(
			$this->makeNotification(['_text' => 'Flow message']),
			'en'
		);

		$this->assertNull($this->notificationLink);
		$this->assertSame([], $this->actionLinks);
	}//end testANotificationWithoutAnObjectGetsNoLink()

	public function testADeclaredActionWithARelativeDeepLinkIsMadeAbsolute(): void {
		// The dispatcher hands a registry deep link over as a path. Nextcloud
		// refuses a relative action link, which made prepare() throw.
		$this->makeNotifier($this->makeRegistry())->prepare(
			$this->makeNotification(
				[
					'_text' => 'Lead changed',
					'registerId' => 7,
					'schemaId' => 99,
					'objectUuid' => 'l-1',
					'_actions' => [
						['label' => ['en' => 'Open client'], 'primary' => true, 'url' => '/apps/pipelinq/clients/c-1'],
					],
				]
			),
			'en'
		);

		$this->assertSame([['Open client', self::BASE . '/apps/pipelinq/clients/c-1']], $this->actionLinks);
	}//end testADeclaredActionWithARelativeDeepLinkIsMadeAbsolute()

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

	/**
	 * A registry where pipelinq's 'client' schema is claimed by planninq with a property route.
	 *
	 * @return DeepLinkRegistryService The registry.
	 */
	private function makePropertyRouteRegistry(): DeepLinkRegistryService {
		$registry = $this->makeRegistry();
		$registry->add(
			registration: new DeepLinkRegistration(
				appId: 'planninq',
				registerSlug: 'pipelinq',
				schemaSlug: 'client',
				urlTemplate: '/apps/planninq/projects/{project}?task={uuid}'
			)
		);
		return $registry;
	}//end makePropertyRouteRegistry()

	/**
	 * The subject parameters of a notification about object t-1 in register 7, schema 12.
	 *
	 * @return array<string, mixed> The parameters.
	 */
	private function taskParams(): array {
		return ['_text' => 'Task assigned', 'registerId' => 7, 'schemaId' => 12, 'objectUuid' => 't-1'];
	}//end taskParams()

	public function testARouteNamingAPropertyIsFilledFromTheObject(): void {
		$object = new ObjectEntity();
		$object->setObject(['project' => 'p-42', 'title' => 'Paint the fence', 'tags' => ['a']]);
		$objects = $this->createMock(MagicObjectFinderInterface::class);
		$objects->expects($this->once())->method('findAcross')
			->with($this->callback(static fn (MagicIdentifierFind $find): bool => $find->identifier === 't-1' && $find->includeDeleted === false && $find->registerIdScope === 7))
			->willReturn(['object' => $object, 'register' => null, 'schema' => null]);

		$this->makeNotifier($this->makePropertyRouteRegistry(), $objects)->prepare($this->makeNotification($this->taskParams()), 'en');

		$expected = self::BASE . '/apps/planninq/projects/p-42?task=t-1';
		$this->assertSame($expected, $this->notificationLink);
		$this->assertSame([['View', $expected]], $this->actionLinks);
	}//end testARouteNamingAPropertyIsFilledFromTheObject()

	public function testTheSameObjectIsReadOncePerNotifier(): void {
		$object = new ObjectEntity();
		$object->setObject(['project' => 'p-42']);
		$objects = $this->createMock(MagicObjectFinderInterface::class);
		$objects->expects($this->once())->method('findAcross')
			->willReturn(['object' => $object, 'register' => null, 'schema' => null]);

		$notifier = $this->makeNotifier($this->makePropertyRouteRegistry(), $objects);
		$notifier->prepare($this->makeNotification($this->taskParams()), 'en');
		$notifier->prepare($this->makeNotification($this->taskParams()), 'en');

		$this->assertSame(self::BASE . '/apps/planninq/projects/p-42?task=t-1', $this->notificationLink);
	}//end testTheSameObjectIsReadOncePerNotifier()

	public function testAnUnreadableObjectFallsBackToTheObjectViewNotALiteralPlaceholder(): void {
		$objects = $this->createMock(MagicObjectFinderInterface::class);
		$objects->method('findAcross')->willThrowException(new DoesNotExistException('gone'));

		$this->makeNotifier($this->makePropertyRouteRegistry(), $objects)->prepare($this->makeNotification($this->taskParams()), 'en');

		$this->assertSame(self::BASE . '/index.php/apps/openregister/objects/7/12/t-1', $this->notificationLink);
	}//end testAnUnreadableObjectFallsBackToTheObjectViewNotALiteralPlaceholder()

	public function testWithoutAnObjectReaderAPropertyRouteFallsBackToTheObjectView(): void {
		$this->makeNotifier($this->makePropertyRouteRegistry())->prepare($this->makeNotification($this->taskParams()), 'en');

		$this->assertSame(self::BASE . '/index.php/apps/openregister/objects/7/12/t-1', $this->notificationLink);
	}//end testWithoutAnObjectReaderAPropertyRouteFallsBackToTheObjectView()

	public function testAUuidOnlyRouteNeverReadsTheObject(): void {
		$registry = $this->makeRegistry();
		$registry->add(
			registration: new DeepLinkRegistration(appId: 'pipelinq', registerSlug: 'pipelinq', schemaSlug: 'client', urlTemplate: '/apps/pipelinq/clients/{uuid}')
		);
		$objects = $this->createMock(MagicObjectFinderInterface::class);
		$objects->expects($this->never())->method('findAcross');

		$this->makeNotifier($registry, $objects)->prepare($this->makeNotification($this->taskParams()), 'en');

		$this->assertSame(self::BASE . '/apps/pipelinq/clients/t-1', $this->notificationLink);
	}//end testAUuidOnlyRouteNeverReadsTheObject()
}//end class
