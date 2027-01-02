<?php

/**
 * Tests for AppRouteObjects
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Reference\AppRoute
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Reference\AppRoute;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Reference\AppRoute\AppRouteIndexes;
use OCA\OpenRegister\Service\Reference\AppRoute\AppRouteObjects;
use OCP\App\IAppManager;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins how a link into an app route becomes the register, schema and object it names.
 */
#[CoversClass(AppRouteObjects::class)]
final class AppRouteObjectsTest extends TestCase {

	private const UUID = '0b6f2c1e-3c2d-4a8f-9d2e-1f3a4b5c6d7e';

	/**
	 * A temporary app directory holding src/manifest.json.
	 *
	 * @var string
	 */
	private string $appPath = '';

	/**
	 * Write a manifest with a deep link, a detail page taking register and schema from the path, and a list page.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->appPath = sys_get_temp_dir().'/or-app-objects-'.uniqid();
		mkdir($this->appPath.'/src', 0777, true);
		$manifest = [
			'deepLinks' => [['registerSlug' => 'dossiq', 'schemaSlug' => 'case', 'urlTemplate' => '/apps/dossiq/cases/{uuid}']],
			'pages'     => [
				['id' => 'publication', 'type' => 'detail', 'route' => '/publications/:register/:schema/:id'],
				['id' => 'cases', 'type' => 'index', 'title' => 'Cases', 'route' => '/cases'],
			],
		];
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
	 * The resolver over the dossiq manifest and the given slug lookups.
	 *
	 * @param array<string, array<int>> $registerIds Lower-cased register slug => ids.
	 * @param array<string, array<int>> $schemaIds   Lower-cased schema slug => ids.
	 * @param array<int, array<int>>    $holders     Schema id => ids of the registers holding it.
	 *
	 * @return AppRouteObjects
	 */
	private function objects(array $registerIds, array $schemaIds, array $holders=[]): AppRouteObjects {
		$apps = $this->createStub(type: IAppManager::class);
		$apps->method('isEnabledForAnyone')->willReturnCallback(static fn (string $app): bool => $app === 'dossiq');
		$apps->method('getAppPath')->willReturn($this->appPath);
		$apps->method('getAppVersion')->willReturn('1.0.0');
		$cache = $this->createStub(type: ICache::class);
		$cache->method('get')->willReturn(null);
		$factory = $this->createStub(type: ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($cache);
		$indexes = new AppRouteIndexes(appManager: $apps, cacheFactory: $factory, logger: $this->createStub(type: LoggerInterface::class));

		$registers = $this->createStub(type: RegisterMapperInterface::class);
		$registers->method('findIdsBySlugs')->willReturnCallback(
			static fn (array $slugs): array => array_intersect_key($registerIds, array_flip(array_map('strtolower', $slugs)))
		);
		$registers->method('getAllRegisterIdsWithSchema')->willReturnCallback(static fn (int $schemaId): array => ($holders[$schemaId] ?? []));
		$schemas = $this->createStub(type: SchemaMapperInterface::class);
		$schemas->method('findIdsBySlugs')->willReturnCallback(
			static fn (array $slugs): array => array_intersect_key($schemaIds, array_flip(array_map('strtolower', $slugs)))
		);

		return new AppRouteObjects(indexes: $indexes, registers: $registers, schemas: $schemas);
	}//end objects()

	/**
	 * A deep link resolves to the declared register and schema.
	 *
	 * @return void
	 */
	public function testADeepLinkResolvesToItsRegisterAndSchema(): void {
		$resolved = $this->objects(registerIds: ['dossiq' => [4]], schemaIds: ['case' => [12]])->resolve(path: '/apps/dossiq/cases/'.self::UUID);

		self::assertSame(expected: ['registerId' => 4, 'schemaId' => 12, 'uuid' => self::UUID], actual: $resolved);
	}//end testADeepLinkResolvesToItsRegisterAndSchema()

	/**
	 * Register and schema are taken from the path of a detail page, and a shared schema slug is narrowed by register.
	 *
	 * @return void
	 */
	public function testRegisterAndSchemaComeFromThePath(): void {
		$objects  = $this->objects(registerIds: ['woo' => [7]], schemaIds: ['publication' => [30, 31]], holders: [30 => [2], 31 => [7]]);
		$resolved = $objects->resolve(path: '/apps/dossiq/publications/woo/publication/'.self::UUID);

		self::assertSame(expected: ['registerId' => 7, 'schemaId' => 31, 'uuid' => self::UUID], actual: $resolved);
	}//end testRegisterAndSchemaComeFromThePath()

	/**
	 * An unknown slug, a page link and a link into another app resolve to nothing.
	 *
	 * @return void
	 */
	public function testAnythingElseResolvesToNothing(): void {
		$objects = $this->objects(registerIds: ['dossiq' => [4]], schemaIds: []);

		self::assertNull(actual: $objects->resolve(path: '/apps/dossiq/cases/'.self::UUID));
		self::assertNull(actual: $objects->resolve(path: '/apps/dossiq/cases'));
		self::assertNull(actual: $objects->resolve(path: '/apps/pipelinq/leads/'.self::UUID));
	}//end testAnythingElseResolvesToNothing()
}//end class
