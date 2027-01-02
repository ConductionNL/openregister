<?php

/**
 * Tests for SchemaMapperOptions and how SchemaMapperServices carries it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\SchemaMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

use OCA\OpenRegister\Db\Schema\DeclarationChecks;
use OCA\OpenRegister\Db\SchemaMapper\SchemaMapperOptions;
use OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices;
use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandlerInterface;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The optional collaborators reach the SchemaMapper through one value object.
 */
#[CoversClass(SchemaMapperOptions::class)]
#[CoversClass(SchemaMapperServices::class)]
final class SchemaMapperOptionsTest extends TestCase {

	/**
	 * Without options the mapper has no cache factory and no declaration checks.
	 *
	 * @return void
	 */
	public function testServicesWithoutOptionsCarryNone(): void {
		$services = new SchemaMapperServices(
			eventDispatcher: $this->createStub(IEventDispatcher::class),
			validator: $this->createStub(PropertyValidatorHandlerInterface::class),
			logger: new NullLogger()
		);

		$this->assertNull($services->options->cacheFactory);
		$this->assertNull($services->options->checks);
	}//end testServicesWithoutOptionsCarryNone()

	/**
	 * The cache factory and the checks given are the ones the services carry.
	 *
	 * @return void
	 */
	public function testServicesCarryTheGivenOptions(): void {
		$factory = $this->createStub(ICacheFactory::class);
		$checks  = new DeclarationChecks();

		$services = new SchemaMapperServices(
			eventDispatcher: $this->createStub(IEventDispatcher::class),
			validator: $this->createStub(PropertyValidatorHandlerInterface::class),
			logger: new NullLogger(),
			options: new SchemaMapperOptions(cacheFactory: $factory, checks: $checks)
		);

		$this->assertSame($factory, $services->options->cacheFactory);
		$this->assertSame($checks, $services->options->checks);
	}//end testServicesCarryTheGivenOptions()
}//end class
