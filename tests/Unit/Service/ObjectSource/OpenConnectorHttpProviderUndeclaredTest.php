<?php

/**
 * OpenConnectorHttpProvider when the config declares no list path (nothing is
 * asked), and when a record carries no id (it is keyed by what it was read by).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectSource
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Db\MappingMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Integration\ExternalIntegrationRouterInterface;
use OCA\OpenRegister\Service\MappingService;
use OCA\OpenRegister\Service\ObjectSource\OpenConnectorHttpProvider;
use OCA\OpenRegister\Service\ObjectSource\SourcedTable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Integration\UpstreamRequest;
use OCA\OpenRegister\Service\ObjectSource\ConfiguredSourceUpstream;
use OCA\OpenRegister\Service\ObjectSource\SourcedObjectBinding;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(OpenConnectorHttpProvider::class)]
#[UsesClass(SourcedObjectBinding::class)]
#[UsesClass(ConfiguredSourceUpstream::class)]
#[UsesClass(UpstreamRequest::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(SourcedTable::class)]
#[UsesClass(Schema::class)]
#[UsesClass(RegisterSchema::class)]
#[UsesClass(Register::class)]
final class OpenConnectorHttpProviderUndeclaredTest extends TestCase {

	/**
	 * A sourced table over register 4, schema 9.
	 *
	 * @param array<string, mixed> $config The object-source config.
	 *
	 * @return SourcedTable
	 */
	private static function source(array $config): SourcedTable {
		$register = new Register();
		$register->setId(4);
		$schema = new Schema();
		$schema->setId(9);
		return new SourcedTable(new RegisterSchema($register, $schema), $config);
	}//end source()

	/**
	 * The provider over a router answering this body.
	 *
	 * @param ExternalIntegrationRouterInterface $router The router.
	 *
	 * @return OpenConnectorHttpProvider
	 */
	private function provider(ExternalIntegrationRouterInterface $router): OpenConnectorHttpProvider {
		return new OpenConnectorHttpProvider($router, $this->createMock(MappingMapperInterface::class), $this->createMock(MappingService::class), new NullLogger());
	}//end provider()

	public function testWithoutAListPathFindAllAsksNothing(): void {
		$router = $this->createMock(ExternalIntegrationRouterInterface::class);
		$router->expects($this->never())->method('call');

		$this->assertSame([], $this->provider($router)->findAll(self::source(['source' => 'bag', 'findAll' => '  ']), ['postcode' => '1012']));
	}//end testWithoutAListPathFindAllAsksNothing()

	public function testARecordWithoutAnIdIsKeyedByWhatItWasReadBy(): void {
		$router = $this->createMock(ExternalIntegrationRouterInterface::class);
		$router->method('call')->willReturn(['identificatie' => '', 'straat' => 'Dam']);

		$entity = $this->provider($router)->find(self::source(['source' => 'bag', 'find' => '/adressen/{key}', 'id' => 'identificatie']), '0363');

		$this->assertSame('0363', $entity->getUuid());
		$this->assertSame('Dam', $entity->getObject()['straat']);
	}//end testARecordWithoutAnIdIsKeyedByWhatItWasReadBy()
}//end class
