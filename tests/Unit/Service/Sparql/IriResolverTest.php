<?php

/**
 * Tests of the IRI resolver: thing, skolem and register IRIs to rows and back.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sparql
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sparql;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Sparql\IriResolver;
use OCA\OpenRegister\Service\Sparql\ObjectRef;
use OCA\OpenRegister\Service\Sparql\SchemaRef;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins REQ-SEA-002: IriResolver turns thing, skolem and register IRIs into rows and back.
 */
#[CoversClass(\OCA\OpenRegister\Service\Sparql\IriResolver::class)]
#[CoversClass(\OCA\OpenRegister\Service\Sparql\IriTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sparql\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sparql\SchemaRef::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sparql\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sparql\SchemaRef::class)]
final class IriResolverTest extends TestCase {

	private const BASE = 'https://or.example/index.php/apps/openregister';

	/**
	 * A resolver whose router answers like the Nextcloud router for `objects.show`.
	 *
	 * @return IriResolver
	 */
	private function resolver(): IriResolver {
		$urls = $this->createMock(IURLGenerator::class);
		$urls->expects($this->once())->method('linkToRouteAbsolute')
			->with('openregister.objects.show', $this->anything())
			->willReturnCallback(
				static fn (string $route, array $args): string => self::BASE . '/api/objects/' . $args['register'] . '/' . $args['schema'] . '/' . $args['id']
			);
		return new IriResolver($urls);
	}//end resolver()

	/**
	 * An object reference.
	 *
	 * @param string $register The register.
	 * @param string $schema   The schema.
	 * @param string $uuid     The uuid.
	 *
	 * @return ObjectRef
	 */
	private static function object(string $register, string $schema, string $uuid): ObjectRef {
		return new ObjectRef(new SchemaRef($register, $schema), $uuid);
	}//end object()

	/**
	 * Scenario "Skolem resolves to a nested node": `{doc}#this/adres` is the row of `{doc}#this` and pointer `/adres`.
	 *
	 * @return void
	 */
	public function testSkolemResolvesToTheRowAndPointer(): void {
		$resolver = $this->resolver();
		$doc = $resolver->documentIri(self::object('bag', 'persoon', 'a1b2'));

		$thing = $resolver->resolveObject($doc . '#this');
		$node = $resolver->resolveObject($doc . '#this/adres');

		$this->assertFalse($thing?->isSkolem());
		$this->assertTrue($node?->isSkolem());
		$this->assertEquals($thing->object, $node->object);
		$this->assertSame(['bag', 'persoon', 'a1b2'], [$node->object->table->register, $node->object->table->schema, $node->object->uuid]);
		$this->assertSame('/adres', $node->pointer);
	}//end testSkolemResolvesToTheRowAndPointer()

	/**
	 * A skolem IRI round-trips, array indexes and encoded keys included.
	 *
	 * @return void
	 */
	public function testSkolemIriRoundTrips(): void {
		$resolver = $this->resolver();
		$iri = $resolver->skolemIri(self::object('bag', 'persoon', 'a1b2'), '/contacten/0/e mail');

		$this->assertSame(self::BASE . '/api/objects/bag/persoon/a1b2#this/contacten/0/e%20mail', $iri);
		$this->assertSame('/contacten/0/e mail', $resolver->resolveObject($iri)?->pointer);
		$this->assertSame(1, substr_count($iri, '#'));
	}//end testSkolemIriRoundTrips()

	/**
	 * The thing IRI follows the json-ld-output `@id` rule and resolves back to its row.
	 *
	 * @return void
	 */
	public function testThingIriRoundTrips(): void {
		$resolver = $this->resolver();
		$object = self::object('bag', 'pand', '0363-uuid');
		$iri = $resolver->thingIri($object);

		$this->assertSame(self::BASE . '/api/objects/bag/pand/0363-uuid' . IriResolver::THING_FRAGMENT, $iri);
		$target = $resolver->resolveObject($iri);
		$this->assertEquals($object, $target?->object);
		$this->assertSame('', $target->pointer);
	}//end testThingIriRoundTrips()

	/**
	 * A register IRI is `/api/ld/{register}` and resolves to that register, not to an object.
	 *
	 * @return void
	 */
	public function testRegisterIriRoundTrips(): void {
		$resolver = $this->resolver();
		$iri = $resolver->registerIri('bag');

		$this->assertSame(self::BASE . '/api/ld/bag', $iri);
		$this->assertSame('bag', $resolver->resolveRegister($iri));
		$this->assertNull($resolver->resolveObject($iri));
	}//end testRegisterIriRoundTrips()

	/**
	 * IRIs of other hosts, other paths or malformed IRIs name nothing here.
	 *
	 * @param string $iri The IRI.
	 *
	 * @return void
	 */
	#[DataProvider('foreignIris')]
	public function testForeignOrMalformedIriResolvesToNull(string $iri): void {
		$resolver = $this->resolver();

		$this->assertNull($resolver->resolveObject($iri));
		$this->assertNull($resolver->resolveRegister($iri));
	}//end testForeignOrMalformedIriResolvesToNull()

	/**
	 * IRIs the resolver must refuse.
	 *
	 * @return array<string, array{string}>
	 */
	public static function foreignIris(): array {
		return [
			'other host' => ['https://elders.example/index.php/apps/openregister/api/objects/bag/pand/1'],
			'schema.org term' => ['https://schema.org/name'],
			'two path segments' => [self::BASE . '/api/objects/bag/pand'],
			'four path segments' => [self::BASE . '/api/objects/bag/pand/1/extra'],
			'empty segment' => [self::BASE . '/api/objects/bag//1'],
			'other fragment' => [self::BASE . '/api/objects/bag/pand/1#that'],
			'empty skolem path' => [self::BASE . '/api/objects/bag/pand/1#this/'],
			'versioned document' => [self::BASE . '/api/objects/bag/pand/1?_version=2'],
			'register with a path' => [self::BASE . '/api/ld/bag/pand'],
			'empty register' => [self::BASE . '/api/ld/'],
		];
	}//end foreignIris()
}//end class
