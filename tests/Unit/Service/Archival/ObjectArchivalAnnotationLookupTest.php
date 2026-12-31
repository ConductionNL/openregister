<?php

/**
 * ObjectArchivalAnnotation derives an object's archival facts from its schema, and loses only those
 * facts (never the caller's work) when the schema says nothing or cannot be read.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Archival\ArchivalSchemaLookup;
use OCA\OpenRegister\Service\Archival\ObjectArchivalAnnotation;
use OCA\OpenRegister\Service\Archival\RetentionEvaluator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;
use RuntimeException;
use Stringable;

#[CoversClass(\OCA\OpenRegister\Service\Archival\ObjectArchivalAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchivalSchemaLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\RetentionEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\RetentionClock::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\AnnotatedRow::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchivalContainment::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchivalParties::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ObjectArchivalAnnotationLookupTest extends TestCase {

	/**
	 * Debug lines the lookup logged.
	 *
	 * @var array<int, string>
	 */
	private array $debug = [];

	/**
	 * The annotation over a schema mapper.
	 *
	 * @param SchemaMapperInterface $schemas The schema source.
	 *
	 * @return ObjectArchivalAnnotation The annotation.
	 */
	private function annotation(SchemaMapperInterface $schemas): ObjectArchivalAnnotation {
		$logger = new class($this->debug) extends AbstractLogger {
			/**
			 * @param array<int, string> $lines Where the lines go.
			 */
			public function __construct(private array &$lines) {
			}

			/**
			 * @param mixed                $level   The level.
			 * @param string|Stringable    $message The message.
			 * @param array<string, mixed> $context The context.
			 *
			 * @return void
			 */
			public function log($level, string|Stringable $message, array $context = []): void {
				$this->lines[] = $level . ': ' . $message;
			}
		};

		return new ObjectArchivalAnnotation(
			lookup: new ArchivalSchemaLookup(schemaMapper: $schemas, logger: $logger),
			evaluator: new RetentionEvaluator(logger: new NullLogger())
		);
	}//end annotation()

	/**
	 * An object of schema 22 without a stored annotation block.
	 *
	 * @param string $uuid The object uuid.
	 *
	 * @return ObjectEntity The object.
	 */
	private function object(string $uuid = 'obj-1'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setSchema('22');
		$object->setObject(['title' => 'Besluit']);
		$object->setCreated(new DateTime('2026-01-01T00:00:00+00:00'));
		$object->setRetention(['archiefnominatie' => 'bewaren']);

		return $object;
	}//end object()

	/**
	 * A schema without an x-openregister-archival block yields no facts.
	 *
	 * @return void
	 */
	public function testASchemaWithoutAnAnnotationYieldsNothing(): void {
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-archival' => 'not a block']);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->once())->method('find')->with('22')->willReturn($schema);

		$this->assertSame([], $this->annotation(schemas: $schemas)->forObject($this->object()));
		$this->assertSame([], $this->debug);
	}//end testASchemaWithoutAnAnnotationYieldsNothing()

	/**
	 * A schema that cannot be read yields no facts and is logged with the object's uuid.
	 *
	 * @return void
	 */
	public function testAnUnreadableSchemaYieldsNothingAndIsLogged(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willThrowException(new RuntimeException('schema 22 is gone'));

		$this->assertSame([], $this->annotation(schemas: $schemas)->forObject($this->object(uuid: 'obj-gone')));
		$this->assertSame(
			['debug: [ObjectArchivalAnnotation] could not evaluate the archival annotation for obj-gone: schema 22 is gone'],
			$this->debug
		);
	}//end testAnUnreadableSchemaYieldsNothingAndIsLogged()

	/**
	 * Asking twice for one object looks the schema up once; another object looks it up again.
	 *
	 * @return void
	 */
	public function testOneObjectCostsOneLookup(): void {
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-archival' => ['retention' => ['default' => 'P10Y'], 'aggregationLevel' => 'Dossier']]);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->exactly(2))->method('find')->willReturn($schema);

		$annotation = $this->annotation(schemas: $schemas);
		$first = $annotation->forObject($this->object(uuid: 'obj-a'));
		$again = $annotation->forObject($this->object(uuid: 'obj-a'));
		$other = $annotation->forObject($this->object(uuid: 'obj-b'));

		$this->assertNotSame([], $first);
		$this->assertSame($first, $again);
		$this->assertSame($first, $other);
	}//end testOneObjectCostsOneLookup()

	/**
	 * A schema that declares the three MDTO facts hands all three to the row's evaluation, the
	 * temporal coverage resolved from the row's own properties.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md#requirement-a-schema-may-declare-the-archival-facts-mdto-asks-for
	 */
	public function testASchemaDeclaringTheThreeFactsCarriesThemResolvedFromTheRow(): void {
		$schema = new Schema();
		$schema->setConfiguration(
			[
				'x-openregister-archival' => [
					'retention' => ['default' => 'P10Y'],
					'aggregationLevel' => 'Dossier',
					'useRestriction' => ['type' => 'Geen beperking'],
					'temporalCoverage' => ['type' => 'Looptijd', 'startProperty' => 'opened', 'endProperty' => 'closed'],
				],
			]
		);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);
		$object = $this->object();
		$object->setObject(['title' => 'Besluit', 'opened' => '2021-03-04T10:00:00+00:00', 'closed' => '2024-05-06']);

		$facts = $this->annotation(schemas: $schemas)->forObject($object);

		$this->assertSame('Dossier', $facts['aggregationLevel']);
		$this->assertSame(['type' => 'Geen beperking'], $facts['useRestriction']);
		$this->assertSame(['type' => 'Looptijd', 'start' => '2021-03-04', 'end' => '2024-05-06'], $facts['temporalCoverage']);
	}//end testASchemaDeclaringTheThreeFactsCarriesThemResolvedFromTheRow()

	/**
	 * A schema that declares none of the three facts leaves them out of the evaluation entirely.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md#requirement-a-schema-may-declare-the-archival-facts-mdto-asks-for
	 */
	public function testAnUndeclaredFactIsAbsentNotDefaulted(): void {
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-archival' => ['retention' => ['default' => 'P10Y']]]);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);

		$facts = $this->annotation(schemas: $schemas)->forObject($this->object());

		$this->assertNotSame([], $facts);
		$this->assertArrayNotHasKey('aggregationLevel', $facts);
		$this->assertArrayNotHasKey('useRestriction', $facts);
		$this->assertArrayNotHasKey('temporalCoverage', $facts);
	}//end testAnUndeclaredFactIsAbsentNotDefaulted()
}//end class
