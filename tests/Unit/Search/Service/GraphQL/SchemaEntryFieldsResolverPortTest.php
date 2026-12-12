<?php

/**
 * The GraphQL schema fields answer through the Core resolver port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\GraphQL
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\GraphQL;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\GraphQLObjectResolverInterface;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\SchemaEntryFields;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\TypeMapperHandler;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\GraphQL\GraphQLResolver;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Pins that every query and mutation resolver of a schema calls the Core port, and that Core binds it.
 *
 * @covers \OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\SchemaEntryFields
 */
final class SchemaEntryFieldsResolverPortTest extends TestCase {

	/**
	 * Core binds the port to the resolver it already had, which implements it.
	 *
	 * @return void
	 */
	public function testCoreBindsThePortToItsResolver(): void {
		self::assertSame(GraphQLResolver::class, CoreServiceBindings::BINDINGS[GraphQLObjectResolverInterface::class]);
		self::assertContains(GraphQLObjectResolverInterface::class, class_implements(GraphQLResolver::class));
	}//end testCoreBindsThePortToItsResolver()

	/**
	 * Each field resolver hands the schema and the arguments to the port, and answers what it answers.
	 *
	 * @return void
	 */
	public function testEveryFieldResolverCallsThePort(): void {
		$schema   = new Schema();
		$resolver = $this->createMock(GraphQLObjectResolverInterface::class);
		$resolver->expects(self::once())->method('resolveSingle')->with($schema, ['id' => 'a'])->willReturn(['id' => 'a']);
		$resolver->expects(self::once())->method('resolveList')->with($schema, ['first' => 2], ['run' => 1])->willReturn(['edges' => []]);
		$resolver->expects(self::once())->method('resolveCreate')->with($schema, ['input' => []])->willReturn(['id' => 'b']);
		$resolver->expects(self::once())->method('resolveUpdate')->with($schema, ['id' => 'b'])->willReturn(['id' => 'b']);
		$resolver->expects(self::once())->method('resolveDelete')->with($schema, ['id' => 'b'])->willReturn(true);

		$fields = new SchemaEntryFields(typeMapper: $this->createMock(TypeMapperHandler::class), resolver: $resolver);

		self::assertSame(['id' => 'a'], $this->resolverOf($fields, 'singleResolver', $schema)(null, ['id' => 'a']));
		self::assertSame(['edges' => []], $this->resolverOf($fields, 'listResolver', $schema)(null, ['first' => 2], ['run' => 1]));
		self::assertSame(['id' => 'b'], $this->resolverOf($fields, 'createResolver', $schema)(null, ['input' => []]));
		self::assertSame(['id' => 'b'], $this->resolverOf($fields, 'updateResolver', $schema)(null, ['id' => 'b']));
		self::assertTrue($this->resolverOf($fields, 'deleteResolver', $schema)(null, ['id' => 'b']));
	}//end testEveryFieldResolverCallsThePort()

	/**
	 * Without a resolver every field answers null.
	 *
	 * @return void
	 */
	public function testWithoutAResolverAFieldAnswersNull(): void {
		$fields = new SchemaEntryFields(typeMapper: $this->createMock(TypeMapperHandler::class), resolver: null);

		self::assertNull($this->resolverOf($fields, 'singleResolver', new Schema())(null, ['id' => 'a']));
	}//end testWithoutAResolverAFieldAnswersNull()

	/**
	 * One private resolver factory of the fields, for one schema.
	 *
	 * @param SchemaEntryFields $fields  The fields.
	 * @param string            $factory The factory method.
	 * @param Schema            $schema  The schema.
	 *
	 * @return callable The field resolver.
	 */
	private function resolverOf(SchemaEntryFields $fields, string $factory, Schema $schema): callable {
		return (new ReflectionMethod($fields, $factory))->invoke($fields, $schema);
	}//end resolverOf()
}//end class
