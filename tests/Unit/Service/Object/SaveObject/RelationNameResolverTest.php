<?php

declare(strict_types=1);

/*
 * RelationNameResolver Unit Tests
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\CacheHandlerInterface;
use OCA\OpenRegister\Service\Object\SaveObject\FieldValue;
use OCA\OpenRegister\Service\Object\SaveObject\RelationNameResolver;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A relation field resolves to the related object's name; anything else passes through or falls back to the uuid.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class RelationNameResolverTest extends TestCase {

	private const UUID = '11111111-2222-4333-8444-555555555555';

	/**
	 * @var CacheHandlerInterface&MockObject
	 */
	private $cache;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private $logger;

	/**
	 * @var RelationNameResolver
	 */
	private RelationNameResolver $resolver;

	/**
	 * Fresh mocks for every test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->cache    = $this->createMock(CacheHandlerInterface::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
		$this->resolver = new RelationNameResolver(logger: $this->logger, cacheHandler: $this->cache);
	}//end setUp()

	/**
	 * An object with a uuid and a name.
	 *
	 * @param string $uuid The uuid.
	 * @param string $name The name.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid, string $name): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setName($name);
		return $object;
	}//end object()

	/**
	 * A plain string field is not a relation and comes back as it is.
	 *
	 * @return void
	 */
	public function testANonRelationStringPassesThrough(): void {
		$this->cache->expects($this->never())->method('getMultipleObjectNames');

		$name = $this->resolver->resolve(new FieldValue(name: 'title', value: 'Hello'), ['title' => ['type' => 'string']]);

		$this->assertSame('Hello', $name);
	}//end testANonRelationStringPassesThrough()

	/**
	 * A null or non-string non-relation value gives null.
	 *
	 * @return void
	 */
	public function testNullAndNonStringValuesGiveNull(): void {
		$props = ['title' => ['type' => 'string'], 'count' => ['type' => 'integer']];

		$this->assertNull($this->resolver->resolve(new FieldValue(name: 'title', value: null), $props));
		$this->assertNull($this->resolver->resolve(new FieldValue(name: 'count', value: 5), $props));
		$this->assertNull($this->resolver->resolve(new FieldValue(name: 'unknown', value: ['a']), $props));
	}//end testNullAndNonStringValuesGiveNull()

	/**
	 * A uuid-format field is read from the name cache across every table when no schema is named.
	 *
	 * @return void
	 */
	public function testAUuidFieldResolvesThroughTheNameCache(): void {
		$this->cache->expects($this->never())->method('preloadObjects');
		$this->cache->expects($this->once())->method('getMultipleObjectNames')->with([self::UUID])->willReturn([self::UUID => 'Acme BV']);

		$name = $this->resolver->resolve(new FieldValue(name: 'client', value: self::UUID), ['client' => ['type' => 'string', 'format' => 'uuid']]);

		$this->assertSame('Acme BV', $name);
	}//end testAUuidFieldResolvesThroughTheNameCache()

	/**
	 * A relation naming its schema is read from that schema first, without the all-tables lookup.
	 *
	 * @return void
	 */
	public function testARelationWithASchemaIsReadFromItsOwnSchemaFirst(): void {
		$this->cache->expects($this->once())->method('preloadObjects')
			->with([self::UUID], null, [7])
			->willReturn([$this->object('other', 'Wrong'), $this->object(self::UUID, 'Acme BV')]);
		$this->cache->expects($this->never())->method('getMultipleObjectNames');

		$name = $this->resolver->resolve(new FieldValue(name: 'client', value: self::UUID), ['client' => ['$ref' => '7']]);

		$this->assertSame('Acme BV', $name);
	}//end testARelationWithASchemaIsReadFromItsOwnSchemaFirst()

	/**
	 * The uuid is found inside an array value, and an array relation takes its schema from items.
	 *
	 * @return void
	 */
	public function testAnArrayRelationTakesItsSchemaFromItems(): void {
		$this->cache->expects($this->once())->method('preloadObjects')
			->with([self::UUID], null, [9])
			->willReturn([$this->object(self::UUID, 'Beta')]);

		$props = ['clients' => ['type' => 'array', 'items' => ['$ref' => 9]]];
		$name  = $this->resolver->resolve(new FieldValue(name: 'clients', value: ['id' => self::UUID]), $props);

		$this->assertSame('Beta', $name);
	}//end testAnArrayRelationTakesItsSchemaFromItems()

	/**
	 * An unnamed object in its own schema falls through to the name cache.
	 *
	 * @return void
	 */
	public function testAnUnnamedObjectFallsBackToTheNameCache(): void {
		$this->cache->method('preloadObjects')->willReturn([$this->object(self::UUID, '')]);
		$this->cache->expects($this->once())->method('getMultipleObjectNames')->willReturn([self::UUID => 'From cache']);

		$name = $this->resolver->resolve(new FieldValue(name: 'client', value: self::UUID), ['client' => ['$ref' => 7]]);

		$this->assertSame('From cache', $name);
	}//end testAnUnnamedObjectFallsBackToTheNameCache()

	/**
	 * With no name anywhere the uuid itself is the answer.
	 *
	 * @return void
	 */
	public function testNoNameAnywhereGivesTheUuid(): void {
		$this->cache->method('getMultipleObjectNames')->willReturn([]);

		$name = $this->resolver->resolve(new FieldValue(name: 'client', value: self::UUID), ['client' => ['format' => 'uuid']]);

		$this->assertSame(self::UUID, $name);
	}//end testNoNameAnywhereGivesTheUuid()

	/**
	 * Failures in either lookup are logged and the uuid is still returned.
	 *
	 * @return void
	 */
	public function testLookupFailuresAreLoggedAndTheUuidReturned(): void {
		$this->cache->method('preloadObjects')->willThrowException(new \Exception('db'));
		$this->cache->method('getMultipleObjectNames')->willThrowException(new \Exception('cache'));
		$this->logger->expects($this->exactly(2))->method('warning');

		$name = $this->resolver->resolve(new FieldValue(name: 'client', value: self::UUID), ['client' => ['$ref' => 7]]);

		$this->assertSame(self::UUID, $name);
	}//end testLookupFailuresAreLoggedAndTheUuidReturned()

	/**
	 * A failed read in the relation's own schema is logged with the field, the uuid, the schema and the error.
	 *
	 * @return void
	 */
	public function testAnOwnSchemaReadFailureLogsWhatWasRead(): void {
		$this->cache->method('preloadObjects')->willThrowException(new \Exception('db down'));
		$this->cache->method('getMultipleObjectNames')->willReturn([]);
		$logged = [];
		$this->logger->method('warning')->willReturnCallback(
			static function (string $message, array $context) use (&$logged): void {
				$logged[] = ['message' => $message, 'context' => $context];
			}
		);

		$this->resolver->resolve(new FieldValue(name: 'client', value: self::UUID), ['client' => ['$ref' => 7]]);

		$this->assertCount(1, $logged);
		$this->assertSame('[MetadataHydrationHandler] Failed to read a related object in its own schema', $logged[0]['message']);
		$context = $logged[0]['context'];
		unset($context['file'], $context['line']);
		$this->assertSame(['field' => 'client', 'uuid' => self::UUID, 'schema' => 7, 'error' => 'db down'], $context);
	}//end testAnOwnSchemaReadFailureLogsWhatWasRead()
}//end class
