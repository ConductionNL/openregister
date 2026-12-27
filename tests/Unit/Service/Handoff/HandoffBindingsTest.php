<?php

/**
 * HandoffBindings: which schema provides a handoff kind, and how its fields map.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Handoff
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the handoff binding helpers.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Handoff;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\SemanticTypeResolverInterface;
use OCA\OpenRegister\Service\Handoff\HandoffBindings;
use OCA\OpenRegister\Service\Handoff\HandoffKindContracts;
use OCA\OpenRegister\Service\Handoff\HandoffMappingEvaluator;
use OCA\OpenRegister\Service\Handoff\HandoffProviders;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Tests for HandoffBindings.
 */
class HandoffBindingsTest extends TestCase {

	private const INVOICE = HandoffKindContracts::NAMESPACE_URI . 'Invoice';

	/**
	 * The semantic type resolver.
	 *
	 * @var SemanticTypeResolverInterface&MockObject
	 */
	private SemanticTypeResolverInterface&MockObject $resolver;

	/**
	 * The unit under test.
	 *
	 * @var HandoffBindings
	 */
	private HandoffBindings $bindings;

	/**
	 * Wire the bindings over a mocked semantic type resolver.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->resolver = $this->createMock(SemanticTypeResolverInterface::class);
		$evaluator      = (new ReflectionClass(HandoffMappingEvaluator::class))->newInstanceWithoutConstructor();
		$this->bindings = new HandoffBindings(
			providers: new HandoffProviders(semanticTypeResolver: $this->resolver, mappingEvaluator: $evaluator)
		);
	}

	/**
	 * A schema with this configuration and these own properties.
	 *
	 * @param array|null $configuration The schema configuration.
	 * @param array      $properties    The schema's own properties.
	 *
	 * @return Schema
	 */
	private function schema(?array $configuration, array $properties=[]): Schema {
		$schema = $this->createMock(Schema::class);
		$schema->method('getConfiguration')->willReturn($configuration);
		$schema->method('getProperties')->willReturn($properties);
		return $schema;
	}

	/**
	 * A complete invoice field map onto own properties.
	 *
	 * @return array
	 */
	private function invoiceMap(): array {
		return ['counterparty' => 'klant', 'currency' => 'valuta', 'totalAmount' => 'bedrag', 'source' => 'bron', 'dueDate' => 'vervaldatum'];
	}

	/**
	 * Own properties for every target of the invoice map.
	 *
	 * @return array
	 */
	private function invoiceProperties(): array {
		return array_fill_keys(array_values($this->invoiceMap()), ['type' => 'string']);
	}

	/**
	 * A schema implementing the kind with a complete binding provides it.
	 *
	 * @return void
	 */
	public function testACompletelyBoundSchemaProvidesTheKind(): void {
		$schema = $this->schema(['handoffContract' => [self::INVOICE => $this->invoiceMap()]], $this->invoiceProperties());
		$this->resolver->expects($this->once())->method('resolveSchemaByImplements')
			->with(self::INVOICE, 7)->willReturn($schema);
		$this->assertSame($schema, $this->bindings->resolveProvider(self::INVOICE, 7));
	}

	/**
	 * An empty kind is never resolved.
	 *
	 * @return void
	 */
	public function testAnEmptyKindHasNoProvider(): void {
		$this->resolver->expects($this->never())->method('resolveSchemaByImplements');
		$this->assertNull($this->bindings->resolveProvider(''));
	}

	/**
	 * No implementing schema, or one without a binding block, provides nothing.
	 *
	 * @return void
	 */
	public function testNoSchemaOrNoBindingHasNoProvider(): void {
		$this->resolver->method('resolveSchemaByImplements')->willReturnOnConsecutiveCalls(
			null,
			$this->schema(null),
			$this->schema(['handoffContract' => 'not a map'])
		);
		$this->assertNull($this->bindings->resolveProvider(self::INVOICE));
		$this->assertNull($this->bindings->resolveProvider(self::INVOICE));
		$this->assertNull($this->bindings->resolveProvider(self::INVOICE));
	}

	/**
	 * A binding missing a mandatory field, or pointing at a missing property, is incomplete.
	 *
	 * @return void
	 */
	public function testAnIncompleteBindingHasNoProvider(): void {
		$missingField = $this->invoiceMap();
		unset($missingField['currency']);
		$properties = $this->invoiceProperties();
		unset($properties['bedrag']);
		$this->resolver->method('resolveSchemaByImplements')->willReturnOnConsecutiveCalls(
			$this->schema(['handoffContract' => [self::INVOICE => $missingField]], $this->invoiceProperties()),
			$this->schema(['handoffContract' => [self::INVOICE => $this->invoiceMap()]], $properties),
			$this->schema(['handoffContract' => [self::INVOICE => $this->invoiceMap() + ['title' => 'klant']]], $this->invoiceProperties())
		);
		$this->assertNull($this->bindings->resolveProvider(self::INVOICE));
		$this->assertNull($this->bindings->resolveProvider(self::INVOICE));
		$this->assertNull($this->bindings->resolveProvider(self::INVOICE));
	}

	/**
	 * Contract data is renamed onto own properties; unmapped or blank-mapped fields are dropped.
	 *
	 * @return void
	 */
	public function testTranslateThroughBinding(): void {
		$this->assertSame(
			['klant' => 'ACME', 'bedrag' => 10],
			$this->bindings->translateThroughBinding(
				['counterparty' => 'klant', 'totalAmount' => 'bedrag', 'currency' => '', 'source' => 5],
				['counterparty' => 'ACME', 'totalAmount' => 10, 'currency' => 'EUR', 'source' => 'x', 'extra' => 1]
			)
		);
	}

	/**
	 * The field map is the kind's entry of the handoff contract, or empty.
	 *
	 * @return void
	 */
	public function testBindingFieldMap(): void {
		$schema = $this->schema(['handoffContract' => [self::INVOICE => ['currency' => 'valuta']]]);
		$this->assertSame(['currency' => 'valuta'], $this->bindings->bindingFieldMap($schema, self::INVOICE));
		$this->assertSame([], $this->bindings->bindingFieldMap($schema, 'other'));
		$this->assertSame([], $this->bindings->bindingFieldMap($this->schema(null), self::INVOICE));
	}

	/**
	 * Provenance names the source app, register, schema and uuid.
	 *
	 * @return void
	 */
	public function testBuildProvenance(): void {
		$source = $this->createMock(ObjectEntity::class);
		$source->method('getRegister')->willReturn('3');
		$source->method('getSchema')->willReturn('8');
		$source->method('getUuid')->willReturn('u-1');
		$schema = new Schema();
		$schema->setApplication('pipelinq');
		$this->assertSame(
			['app' => 'pipelinq', 'register' => 3, 'schema' => 8, 'uuid' => 'u-1'],
			$this->bindings->buildProvenance($source, $schema)
		);
		$this->assertSame('', $this->bindings->buildProvenance($source, new Schema())['app']);
	}
}
