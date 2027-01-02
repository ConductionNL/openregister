<?php

/**
 * GraphQLResolverPortTest: the GraphQL schema services reach Core's resolver only through its Kernel port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\GraphQL
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\GraphQL;

use OCA\OpenRegister\Kernel\Contracts\Core\GraphQLObjectResolverInterface;
use OCA\OpenRegister\Search\Service\GraphQL\GraphQLSchemaServices;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\SchemaEntryFields;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\GraphQL\GraphQLResolver;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;

/**
 * Pins the port's implementation, its binding and the types the Search side declares.
 */
final class GraphQLResolverPortTest extends TestCase {

	/**
	 * Core's resolver implements the port and Core's map binds it.
	 *
	 * @return void
	 */
	public function testCoreImplementsAndBindsThePort(): void {
		$this->assertTrue(is_subclass_of(GraphQLResolver::class, GraphQLObjectResolverInterface::class));
		$this->assertSame(GraphQLResolver::class, CoreServiceBindings::bindings()[GraphQLObjectResolverInterface::class]);
	}//end testCoreImplementsAndBindsThePort()

	/**
	 * The schema services, the generator and the entry fields type the resolver as the port.
	 *
	 * @return void
	 */
	public function testSearchTypesTheResolverAsThePort(): void {
		$types = [
			(new ReflectionProperty(GraphQLSchemaServices::class, 'resolver'))->getType(),
			(new ReflectionMethod(SchemaGenerator::class, 'setResolver'))->getParameters()[0]->getType(),
			(new ReflectionMethod(SchemaEntryFields::class, '__construct'))->getParameters()[1]->getType(),
		];
		foreach ($types as $type) {
			$this->assertInstanceOf(ReflectionNamedType::class, $type);
			$this->assertSame(GraphQLObjectResolverInterface::class, $type->getName());
		}
	}//end testSearchTypesTheResolverAsThePort()

	/**
	 * A port double is enough to build the schema services.
	 *
	 * @return void
	 */
	public function testTheSchemaServicesAcceptAPortDouble(): void {
		$resolver = $this->createMock(GraphQLObjectResolverInterface::class);
		$services = new GraphQLSchemaServices(
			schemaGenerator: $this->createMock(SchemaGenerator::class),
			resolver: $resolver,
			complexityAnalyzer: $this->createMock(\OCA\OpenRegister\Search\Service\GraphQL\QueryComplexityAnalyzer::class),
			errorFormatter: $this->createMock(\OCA\OpenRegister\Search\Service\GraphQL\GraphQLErrorFormatter::class),
		);

		$this->assertSame($resolver, $services->resolver);
	}//end testTheSchemaServicesAcceptAPortDouble()
}//end class
