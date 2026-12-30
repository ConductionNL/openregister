<?php

/**
 * SemanticProviderCatalogue: no distributed cache, junk register rows, and an app check that cannot run.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Service\JsonLd\JsonLdContextService;
use OCA\OpenRegister\Service\SemanticProviderCatalogue;
use OCA\OpenRegister\Service\SemanticProviderViewer;
use OCA\OpenRegister\Service\SemanticTypeResolver;
use OCP\App\IAppManager;
use OCP\ICacheFactory;
use OCP\IURLGenerator;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\SemanticProviderCatalogue::class)]
#[CoversClass(\OCA\OpenRegister\Service\SemanticProviderViewer::class)]
#[UsesClass(\OCA\OpenRegister\Service\SemanticTypeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\JsonLd\JsonLdContextService::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class SemanticProviderCatalogueEdgesTest extends TestCase {

	/**
	 * A catalogue whose cache factory cannot make a distributed cache.
	 *
	 * @param IAppManager $apps The app manager
	 *
	 * @return SemanticProviderCatalogue
	 */
	private function catalogue(IAppManager $apps): SemanticProviderCatalogue {
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$caches  = $this->createMock(ICacheFactory::class);
		$caches->expects($this->once())->method('createDistributed')->willThrowException(new RuntimeException('no memcache'));

		return new SemanticProviderCatalogue(
			$catalog,
			new SemanticTypeResolver(catalog: $catalog, jsonLdContextService: new JsonLdContextService($this->createMock(IURLGenerator::class)), logger: new NullLogger()),
			new SemanticProviderViewer($apps, $this->createMock(IUserSession::class), $caches),
			new NullLogger()
		);
	}//end catalogue()

	/**
	 * Without a distributed cache the catalogue runs uncached.
	 *
	 * @return void
	 */
	public function testNoDistributedCacheMeansNoCache(): void {
		$catalogue = $this->catalogue($this->createMock(IAppManager::class));

		$viewer = (new \ReflectionProperty(SemanticProviderCatalogue::class, 'viewer'))->getValue($catalogue);
		$this->assertFalse($viewer->caches());
	}//end testNoDistributedCacheMeansNoCache()

	/**
	 * Rows that are no register are passed over; the register listing the schema is found.
	 *
	 * @return void
	 */
	public function testJunkRegisterRowsArePassedOver(): void {
		$schema = new Schema();
		$schema->setId(5);
		$register = new Register();
		$register->setSchemas([3, 5]);

		$found = (new \ReflectionMethod(SemanticProviderCatalogue::class, 'registerOf'))
			->invoke($this->catalogue($this->createMock(IAppManager::class)), $schema, ['junk', $register]);

		$this->assertSame($register, $found);
	}//end testJunkRegisterRowsArePassedOver()

	/**
	 * An app check that throws does not hide the provider.
	 *
	 * @return void
	 */
	public function testAFailingAppCheckHidesNothing(): void {
		$apps = $this->createMock(IAppManager::class);
		$apps->expects($this->once())->method('isEnabledForUser')->with('decidesk')->willThrowException(new RuntimeException('app store down'));

		$reason = (new \ReflectionMethod(SemanticProviderCatalogue::class, 'unavailableReason'))->invoke($this->catalogue($apps), 'decidesk');

		$this->assertNull($reason);
	}//end testAFailingAppCheckHidesNothing()
}//end class
