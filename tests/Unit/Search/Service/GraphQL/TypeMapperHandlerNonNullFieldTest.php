<?php

/**
 * TypeMapperHandler: a required input field given as a field config.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\GraphQL
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\GraphQL;

use GraphQL\Type\Definition\NonNull;
use GraphQL\Type\Definition\Type;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\GraphQLNames;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\TypeMapperHandler;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\TypeMapperHandler::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\AggregationTypes::class)]
final class TypeMapperHandlerNonNullFieldTest extends TestCase {

	/**
	 * A field config has its type made non-null; a config without a type is left as it is.
	 *
	 * @return void
	 */
	public function testAFieldConfigHasItsTypeMadeNonNull(): void {
		$handler  = new TypeMapperHandler([], static fn () => null, $this->createMock(GraphQLNames::class), \OCA\OpenRegister\Tests\Support\PropertyRbacMocks::answeringVisibility($this->createMock(\OCA\OpenRegister\Service\PropertyRbacHandler::class)));
		$nonNull  = new ReflectionMethod(TypeMapperHandler::class, 'nonNullField');
		$string   = Type::string();

		$field = $nonNull->invoke($handler, ['type' => $string, 'description' => 'Title']);
		$this->assertInstanceOf(NonNull::class, $field['type']);
		$this->assertSame($string, $field['type']->getWrappedType());
		$this->assertSame('Title', $field['description']);

		$this->assertSame(['description' => 'no type'], $nonNull->invoke($handler, ['description' => 'no type']));
	}//end testAFieldConfigHasItsTypeMadeNonNull()
}//end class
