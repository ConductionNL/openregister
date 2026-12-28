<?php

/**
 * The platform search provider reads a schema's declared ordering date through Core's port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/archive/2026-12-05-platform-search-provider/specs/unified-search-provider/spec.md#requirement-a-schema-declares-its-result-title-subline-and-ordering-date-req-psp-002
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SearchResultOrderDateInterface;
use OCA\OpenRegister\Search\ObjectsProviderOutput;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Search\SearchResultDeclaration;
use OCA\OpenRegister\Service\Search\SearchResultDeclarations;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionClass;
use ReflectionNamedType;

/**
 * Core binds the port to its declarations; the provider's output bundle holds the port.
 */
class SearchResultOrderDatePortTest extends TestCase {

	public function testCoresMapBindsThePortToTheDeclarations(): void {
		$this->assertTrue(is_subclass_of(SearchResultDeclarations::class, SearchResultOrderDateInterface::class));
		$this->assertSame(SearchResultDeclarations::class, CoreServiceBindings::bindings()[SearchResultOrderDateInterface::class] ?? null);
	}//end testCoresMapBindsThePortToTheDeclarations()

	public function testTheProviderOutputHoldsThePort(): void {
		$type = null;
		foreach ((new ReflectionClass(ObjectsProviderOutput::class))->getConstructor()?->getParameters() ?? [] as $parameter) {
			if ($parameter->getName() === 'declarations') {
				$type = $parameter->getType();
			}
		}

		$this->assertInstanceOf(ReflectionNamedType::class, $type);
		$this->assertSame(SearchResultOrderDateInterface::class, $type->getName());
		$this->assertTrue($type->allowsNull());
	}//end testTheProviderOutputHoldsThePort()

	public function testTheOrderDateIsTheDeclarationsOrderDate(): void {
		$schema = new Schema();
		$schema->setConfiguration([SearchResultDeclaration::ANNOTATION => ['orderDateProperty' => 'receivedAt']]);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(
			static function (int|string $id) use ($schema): Schema {
				if ((int) $id !== 7) {
					throw new \RuntimeException('no schema '.$id);
				}

				return $schema;
			}
		);

		$declarations = new SearchResultDeclarations($schemas, new NullLogger());

		$this->assertSame(1789200000, $declarations->orderDate(schemaId: 7, object: ['receivedAt' => '2026-09-12T08:00:00+00:00']));
		$this->assertNull($declarations->orderDate(schemaId: 7, object: []));
		$this->assertNull($declarations->orderDate(schemaId: 8, object: ['receivedAt' => '2026-09-12T08:00:00+00:00']));
	}//end testTheOrderDateIsTheDeclarationsOrderDate()
}//end class
