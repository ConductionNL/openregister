<?php

/**
 * Tests that ObjectPreviewFormatter parses links into app routes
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
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Reference\AppRoute\AppRouteIndexes;
use OCA\OpenRegister\Service\Reference\AppRoute\AppRouteObjects;
use OCA\OpenRegister\Service\Reference\ObjectPreviewFormatter;
use OCA\OpenRegister\Service\Reference\ObjectPreviewSources;
use OCA\OpenRegister\Tests\Unit\Support\OneServiceContainer;
use OCP\App\IAppManager;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A link into a fleet app's deep link parses to the object it names, after the OpenRegister shapes.
 */
#[CoversClass(ObjectPreviewFormatter::class)]
#[CoversClass(ObjectPreviewSources::class)]
final class ObjectPreviewFormatterAppRouteTest extends TestCase {

	private const UUID = '550e8400-e29b-41d4-a716-446655440000';

	/**
	 * A temporary app directory holding src/manifest.json.
	 *
	 * @var string
	 */
	private string $appPath = '';

	/**
	 * Write a dossiq manifest with one deep link.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->appPath = sys_get_temp_dir().'/or-formatter-routes-'.uniqid();
		mkdir($this->appPath.'/src', 0777, true);
		$manifest = ['deepLinks' => [['registerSlug' => 'dossiq', 'schemaSlug' => 'case', 'urlTemplate' => '/apps/dossiq/cases/{uuid}']]];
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
	 * The formatter over a container that holds the app route resolver.
	 *
	 * @return ObjectPreviewFormatter
	 */
	private function formatter(): ObjectPreviewFormatter {
		$apps = $this->createStub(type: IAppManager::class);
		$apps->method('isEnabledForAnyone')->willReturnCallback(static fn (string $app): bool => $app === 'dossiq');
		$apps->method('getAppPath')->willReturn($this->appPath);
		$apps->method('getAppVersion')->willReturn('1.0.0');
		$factory = $this->createStub(type: ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($this->createStub(type: ICache::class));
		$registers = $this->createStub(type: RegisterMapperInterface::class);
		$registers->method('findIdsBySlugs')->willReturn(['dossiq' => [4]]);
		$schemas = $this->createStub(type: SchemaMapperInterface::class);
		$schemas->method('findIdsBySlugs')->willReturn(['case' => [12]]);
		$routes = new AppRouteObjects(
			indexes: new AppRouteIndexes(appManager: $apps, cacheFactory: $factory, logger: $this->createStub(type: LoggerInterface::class)),
			registers: $registers,
			schemas: $schemas,
		);

		$container = new class ($routes) implements ContainerInterface {
			/**
			 * Hold the resolver.
			 *
			 * @param AppRouteObjects $routes The resolver.
			 */
			public function __construct(private readonly AppRouteObjects $routes) {
			}//end __construct()

			/**
			 * The resolver, or a failure for anything else.
			 *
			 * @param string $id The service id.
			 *
			 * @return object
			 */
			public function get(string $id): object {
				if ($id !== AppRouteObjects::class) {
					throw new RuntimeException('No service '.$id);
				}

				return $this->routes;
			}//end get()

			/**
			 * Whether the id is the resolver.
			 *
			 * @param string $id The service id.
			 *
			 * @return bool
			 */
			public function has(string $id): bool {
				return $id === AppRouteObjects::class;
			}//end has()
		};

		$urls = $this->createStub(type: IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturn('https://cloud.example.com/');

		return new ObjectPreviewFormatter(
			urlGenerator: $urls,
			l10n: $this->createStub(type: IL10N::class),
			sources: new ObjectPreviewSources(
				container: $container,
				deepLinkRegistry: $this->createStub(type: AppDeepLinksInterface::class),
				schemaMapper: $schemas,
				registerMapper: $registers,
			),
			logger: $this->createStub(type: LoggerInterface::class),
		);
	}//end formatter()

	/**
	 * A dossiq case link parses to the case's register, schema and uuid, with or without index.php.
	 *
	 * @return void
	 */
	public function testADeepLinkParsesToItsObject(): void {
		$expected  = ['registerId' => 4, 'schemaId' => 12, 'uuid' => self::UUID];
		$formatter = $this->formatter();

		self::assertSame(expected: $expected, actual: $formatter->parseReference('https://cloud.example.com/apps/dossiq/cases/'.self::UUID));
		self::assertSame(
			expected: $expected,
			actual: $formatter->parseReference('https://cloud.example.com/index.php/apps/dossiq/cases/'.self::UUID)
		);
	}//end testADeepLinkParsesToItsObject()

	/**
	 * A case link and the case's OpenRegister URL share one cache prefix, so the invalidation a save sends
	 * under `{registerId}/{schemaId}/{uuid}` refreshes the app-route card too.
	 *
	 * @return void
	 */
	public function testAnAppRouteLinkSharesTheObjectCachePrefix(): void {
		$formatter = $this->formatter();
		$prefix    = '4/12/'.self::UUID;

		self::assertSame(expected: $prefix, actual: $formatter->resolveCachePrefix('https://cloud.example.com/apps/dossiq/cases/'.self::UUID));
		self::assertSame(
			expected: $prefix,
			actual: $formatter->resolveCachePrefix('https://cloud.example.com/index.php/apps/openregister/objects/4/12/'.self::UUID)
		);
	}//end testAnAppRouteLinkSharesTheObjectCachePrefix()

	/**
	 * A link on another host is not looked up.
	 *
	 * @return void
	 */
	public function testALinkOnAnotherHostIsNotLookedUp(): void {
		self::assertNull(actual: $this->formatter()->parseReference('https://other.example.com/apps/dossiq/cases/'.self::UUID));
	}//end testALinkOnAnotherHostIsNotLookedUp()

	/**
	 * A link on this instance into a fleet app that matches none of its routes parses to nothing.
	 *
	 * @return void
	 */
	public function testASameHostLinkThatMatchesNoRouteIsNotAnObject(): void {
		self::assertNull(actual: $this->formatter()->parseReference('https://cloud.example.com/apps/dossiq/unknown/'.self::UUID));
	}//end testASameHostLinkThatMatchesNoRouteIsNotAnObject()

	/**
	 * Without the app route resolver in the container, an app link parses to nothing instead of failing.
	 *
	 * @return void
	 */
	public function testNoResolverInTheContainerParsesToNothing(): void {
		$urls = $this->createStub(type: IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturn('https://cloud.example.com/');
		$formatter = new ObjectPreviewFormatter(
			urlGenerator: $urls,
			l10n: $this->createStub(type: IL10N::class),
			sources: new ObjectPreviewSources(
				container: new OneServiceContainer(id: ObjectOperationsInterface::class, service: $this->createStub(type: ObjectOperationsInterface::class)),
				deepLinkRegistry: $this->createStub(type: AppDeepLinksInterface::class),
				schemaMapper: $this->createStub(type: SchemaMapperInterface::class),
				registerMapper: $this->createStub(type: RegisterMapperInterface::class),
			),
			logger: $this->createStub(type: LoggerInterface::class),
		);

		self::assertNull(actual: $formatter->parseReference('https://cloud.example.com/apps/dossiq/cases/'.self::UUID));
	}//end testNoResolverInTheContainerParsesToNothing()
}//end class
