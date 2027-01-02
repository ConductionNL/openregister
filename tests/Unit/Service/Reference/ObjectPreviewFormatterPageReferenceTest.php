<?php

/**
 * Tests that ObjectPreviewFormatter gives a link into an app's page its page card
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Reference
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Reference;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AppDeepLinksInterface;
use OCA\OpenRegister\Service\Reference\AppRoute\AppRouteIndexes;
use OCA\OpenRegister\Service\Reference\AppRoute\AppRoutePageCards;
use OCA\OpenRegister\Service\Reference\ObjectPreviewFormatter;
use OCA\OpenRegister\Service\Reference\ObjectPreviewSources;
use OCP\App\IAppManager;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A list page link shows the page card, a page the viewer may not open shows "No access", and a foreign link shows nothing.
 */
#[CoversClass(ObjectPreviewFormatter::class)]
#[CoversClass(ObjectPreviewSources::class)]
final class ObjectPreviewFormatterPageReferenceTest extends TestCase {

	private const BASE = 'https://cloud.example.com';

	/**
	 * A temporary app directory holding src/manifest.json.
	 *
	 * @var string
	 */
	private string $appPath = '';

	/**
	 * Write a pipelinq manifest with a Leads list page.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->appPath = sys_get_temp_dir().'/or-formatter-pages-'.uniqid();
		mkdir($this->appPath.'/src', 0777, true);
		$manifest = ['pages' => [['id' => 'leads', 'type' => 'index', 'title' => 'Leads', 'route' => '/leads']]];
		file_put_contents($this->appPath.'/src/manifest.json', json_encode($manifest));
	}//end setUp()

	/**
	 * Remove the temporary app directory.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		@unlink($this->appPath.'/src/manifest.json');
		@rmdir($this->appPath.'/src');
		@rmdir($this->appPath);
	}//end tearDown()

	/**
	 * The formatter for a viewer who is signed in, or anonymous, with pipelinq enabled for them or not.
	 *
	 * @param bool $signedIn       Whether a user is signed in.
	 * @param bool $enabledForUser Whether pipelinq is enabled for that user.
	 *
	 * @return ObjectPreviewFormatter
	 */
	private function formatter(bool $signedIn=true, bool $enabledForUser=true): ObjectPreviewFormatter {
		$apps = $this->createStub(type: IAppManager::class);
		$apps->method('isEnabledForAnyone')->willReturnCallback(static fn (string $app): bool => $app === 'pipelinq');
		$apps->method('isEnabledForUser')->willReturn($enabledForUser);
		$apps->method('getAppPath')->willReturn($this->appPath);
		$apps->method('getAppVersion')->willReturn('1.0.0');
		$apps->method('getAppInfo')->willReturn(['name' => 'Pipelinq']);
		$factory = $this->createStub(type: ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($this->createStub(type: ICache::class));
		$l10n = $this->createStub(type: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $text);
		$l10nFactory = $this->createStub(type: IFactory::class);
		$l10nFactory->method('get')->willReturn($l10n);
		$urls = $this->createStub(type: IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturnCallback(static fn (string $url): string => self::BASE.$url);
		$urls->method('imagePath')->willReturnCallback(static fn (string $app, string $image): string => '/apps/'.$app.'/img/'.$image);
		$cards = new AppRoutePageCards(
			indexes: new AppRouteIndexes(appManager: $apps, cacheFactory: $factory, logger: $this->createStub(type: LoggerInterface::class)),
			appManager: $apps,
			l10nFactory: $l10nFactory,
			urlGenerator: $urls,
			groupManager: $this->createStub(type: IGroupManager::class),
		);
		$session = $this->createStub(type: IUserSession::class);
		$session->method('getUser')->willReturn(($signedIn === true) ? $this->createStub(type: IUser::class) : null);

		$container = new class ($cards, $session) implements ContainerInterface {
			/**
			 * Hold the services.
			 *
			 * @param AppRoutePageCards $cards   The page card builder.
			 * @param IUserSession      $session The session.
			 */
			public function __construct(private readonly AppRoutePageCards $cards, private readonly IUserSession $session) {
			}//end __construct()

			/**
			 * A held service, or a failure for anything else.
			 *
			 * @param string $id The service id.
			 *
			 * @return object
			 */
			public function get(string $id): object {
				return match ($id) {
					AppRoutePageCards::class => $this->cards,
					IUserSession::class => $this->session,
					default => throw new RuntimeException('No service '.$id),
				};
			}//end get()

			/**
			 * Whether the id is a held service.
			 *
			 * @param string $id The service id.
			 *
			 * @return bool
			 */
			public function has(string $id): bool {
				return $id === AppRoutePageCards::class || $id === IUserSession::class;
			}//end has()
		};

		return new ObjectPreviewFormatter(
			urlGenerator: $urls,
			l10n: $l10n,
			sources: new ObjectPreviewSources(
				container: $container,
				deepLinkRegistry: $this->createStub(type: AppDeepLinksInterface::class),
				schemaMapper: $this->createStub(type: SchemaMapperInterface::class),
				registerMapper: $this->createStub(type: RegisterMapperInterface::class),
			),
			logger: $this->createStub(type: LoggerInterface::class),
		);
	}//end formatter()

	/**
	 * A list page shows the page's title, the app's name and the app's icon, and keeps the link as given.
	 *
	 * @return void
	 */
	public function testAListPageShowsAPageCard(): void {
		$url       = self::BASE.'/apps/pipelinq/leads';
		$reference = $this->formatter()->buildPageReference($url);

		self::assertNotNull(actual: $reference);
		self::assertSame(expected: 'Leads', actual: $reference->getTitle());
		self::assertSame(expected: 'Pipelinq', actual: $reference->getDescription());
		self::assertSame(expected: $url, actual: $reference->getUrl());
		self::assertStringContainsString(needle: '/apps/pipelinq/img/app.svg', haystack: (string) $reference->getImageUrl());
	}//end testAListPageShowsAPageCard()

	/**
	 * A page of an app the viewer may not open shows the "No access" card.
	 *
	 * @return void
	 */
	public function testAPageTheViewerMayNotOpenShowsNoAccess(): void {
		$reference = $this->formatter(enabledForUser: false)->buildPageReference(self::BASE.'/apps/pipelinq/leads');

		self::assertSame(expected: 'conduction-no-access', actual: $reference?->getRichObjectType());
	}//end testAPageTheViewerMayNotOpenShowsNoAccess()

	/**
	 * An anonymous visitor gets the "No access" card, not the page card.
	 *
	 * @return void
	 */
	public function testAnAnonymousVisitorGetsNoAccess(): void {
		$reference = $this->formatter(signedIn: false)->buildPageReference(self::BASE.'/apps/pipelinq/leads');

		self::assertSame(expected: 'conduction-no-access', actual: $reference?->getRichObjectType());
	}//end testAnAnonymousVisitorGetsNoAccess()

	/**
	 * A public share answers as the anonymous visitor, even when a user is signed in.
	 *
	 * @return void
	 */
	public function testAPublicShareAnswersAsTheAnonymousVisitor(): void {
		$reference = $this->formatter(signedIn: true)->buildPageReference(self::BASE.'/apps/pipelinq/leads', anonymous: true);

		self::assertSame(expected: 'conduction-no-access', actual: $reference?->getRichObjectType());
	}//end testAPublicShareAnswersAsTheAnonymousVisitor()

	/**
	 * A link on another host, and a path that names no page, give no page card.
	 *
	 * @return void
	 */
	public function testForeignAndUnknownLinksGiveNoPageCard(): void {
		$formatter = $this->formatter();

		self::assertNull(actual: $formatter->buildPageReference('https://other.example.com/apps/pipelinq/leads'));
		self::assertNull(actual: $formatter->buildPageReference(self::BASE.'/apps/pipelinq/nowhere'));
	}//end testForeignAndUnknownLinksGiveNoPageCard()
}//end class
