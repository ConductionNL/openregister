<?php

/**
 * RelationNameResolver: a relation field is shown as the name of the object it points at.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the relation name resolver.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\CacheHandlerInterface;
use OCA\OpenRegister\Service\Object\SaveObject\FieldValue;
use OCA\OpenRegister\Service\Object\SaveObject\RelationNameResolver;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Covers the lookup order: the target schema, then the name cache, then the bare uuid.
 */
class RelationNameResolverTest extends TestCase {

	private const UUID = '0b6a1c2e-1111-4222-8333-444455556666';

	private CacheHandlerInterface&MockObject $cache;

	private LoggerInterface&MockObject $logger;

	private RelationNameResolver $resolver;

	protected function setUp(): void {
		$this->cache    = $this->createMock(CacheHandlerInterface::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
		$this->resolver = new RelationNameResolver(logger: $this->logger, cacheHandler: $this->cache);
	}

	private function object(string $uuid, ?string $name): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setName($name);
		return $object;
	}

	public function testAFieldWithoutAPropertyKeepsItsStringValue(): void {
		$this->cache->expects($this->never())->method('getMultipleObjectNames');

		$this->assertSame('plain text', $this->resolver->resolve(new FieldValue(name: 'title', value: 'plain text'), []));
	}

	public function testANonStringValueWithoutARelationResolvesToNull(): void {
		$this->assertNull($this->resolver->resolve(new FieldValue(name: 'count', value: 42), ['count' => ['type' => 'integer']]));
		$this->assertNull($this->resolver->resolve(new FieldValue(name: 'owner', value: null), ['owner' => ['$ref' => '7']]));
	}

	public function testANonRelationPropertyKeepsItsValue(): void {
		$this->cache->expects($this->never())->method('preloadObjects');

		$this->assertSame(self::UUID, $this->resolver->resolve(new FieldValue(name: 'code', value: self::UUID), ['code' => ['type' => 'string']]));
	}

	public function testARelationToANumberedSchemaIsNamedFromThatSchema(): void {
		$this->cache->expects($this->once())->method('preloadObjects')
			->with([self::UUID], null, [7])
			->willReturn([$this->object('other', 'Wrong'), $this->object(self::UUID, 'Gemeente Utrecht')]);
		$this->cache->expects($this->never())->method('getMultipleObjectNames');

		$name = $this->resolver->resolve(new FieldValue(name: 'organisation', value: self::UUID), ['organisation' => ['$ref' => '7']]);

		$this->assertSame('Gemeente Utrecht', $name);
	}

	public function testAnArrayRelationReadsTheSchemaFromItsItemsAndTheUuidFromTheValue(): void {
		$this->cache->expects($this->once())->method('preloadObjects')
			->with([self::UUID], null, [9])
			->willReturn([$this->object(self::UUID, 'Zaak 12')]);

		$name = $this->resolver->resolve(
			new FieldValue(name: 'cases', value: ['id' => self::UUID]),
			['cases' => ['type' => 'array', 'items' => ['$ref' => 9]]]
		);

		$this->assertSame('Zaak 12', $name);
	}

	public function testAnUnnamedObjectInItsSchemaFallsBackToTheNameCache(): void {
		$this->cache->method('preloadObjects')->willReturn([$this->object(self::UUID, '')]);
		$this->cache->expects($this->once())->method('getMultipleObjectNames')
			->with([self::UUID])
			->willReturn([self::UUID => 'Cached name']);

		$this->assertSame('Cached name', $this->resolver->resolve(new FieldValue(name: 'org', value: self::UUID), ['org' => ['$ref' => '7']]));
	}

	public function testAUuidFormattedPropertyWithoutSchemaUsesTheNameCache(): void {
		$this->cache->expects($this->never())->method('preloadObjects');
		$this->cache->method('getMultipleObjectNames')->willReturn([self::UUID => 'Cached name']);

		$this->assertSame('Cached name', $this->resolver->resolve(new FieldValue(name: 'ref', value: self::UUID), ['ref' => ['format' => 'uuid']]));
	}

	public function testAnUnknownObjectResolvesToItsUuid(): void {
		$this->cache->method('preloadObjects')->willReturn([]);
		$this->cache->method('getMultipleObjectNames')->willReturn([self::UUID => '']);

		$this->assertSame(self::UUID, $this->resolver->resolve(new FieldValue(name: 'org', value: self::UUID), ['org' => ['$ref' => '7']]));
	}

	public function testFailingLookupsAreLoggedAndFallBackToTheUuid(): void {
		$this->cache->method('preloadObjects')->willThrowException(new RuntimeException('db down'));
		$this->cache->method('getMultipleObjectNames')->willThrowException(new RuntimeException('cache down'));
		$messages = [];
		$this->logger->expects($this->exactly(2))->method('warning')->willReturnCallback(
			static function (string $message, array $context) use (&$messages): void {
				$messages[] = $message . ' / ' . $context['error'];
			}
		);

		$name = $this->resolver->resolve(new FieldValue(name: 'org', value: self::UUID), ['org' => ['$ref' => '7']]);

		$this->assertSame(self::UUID, $name);
		$this->assertSame(
			[
				'[MetadataHydrationHandler] Failed to read a related object in its own schema / db down',
				'[MetadataHydrationHandler] Failed to resolve UUID to name / cache down',
			],
			$messages
		);
	}

	public function testANonNumericSchemaReferenceSkipsTheSchemaLookup(): void {
		$this->cache->expects($this->never())->method('preloadObjects');
		$this->cache->method('getMultipleObjectNames')->willReturn([self::UUID => 'By cache']);

		$this->assertSame('By cache', $this->resolver->resolve(new FieldValue(name: 'org', value: self::UUID), ['org' => ['$ref' => '#/components/schemas/Org']]));
	}
}
