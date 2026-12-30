<?php

/**
 * Unit tests for GeneratedIdentifierIssuer, the create half of the generated identifier.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-property-declares-a-generated-identifier-from-a-sequence-and-a-format
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\RunningNumbersInterface;
use OCA\OpenRegister\Listener\GeneratedIdentifierDeclarations;
use OCA\OpenRegister\Listener\GeneratedIdentifierIssuer;
use OCA\OpenRegister\Service\Schemas\GeneratedIdentifierDeclaration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The issuer fills an empty declared property, keeps a supplied one and refuses a create it cannot number.
 */
#[CoversMethod(\OCA\OpenRegister\Listener\GeneratedIdentifierIssuer::class, 'fill')]
#[CoversClass(\OCA\OpenRegister\Listener\GeneratedIdentifierIssuer::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectCreatingEvent::class)]
#[UsesClass(\OCA\OpenRegister\Listener\GeneratedIdentifierDeclarations::class)]
class GeneratedIdentifierIssuerTest extends TestCase {

	/**
	 * The counter double.
	 *
	 * @var RunningNumbersInterface&MockObject
	 */
	private $sequences;

	/**
	 * The schema mapper double.
	 *
	 * @var SchemaMapper&MockObject
	 */
	private $schemaMapper;

	/**
	 * The issuer under test.
	 *
	 * @var GeneratedIdentifierIssuer
	 */
	private GeneratedIdentifierIssuer $issuer;

	/**
	 * Build fresh doubles for each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->sequences = $this->createMock(RunningNumbersInterface::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$logger = $this->createMock(LoggerInterface::class);
		$this->issuer = new GeneratedIdentifierIssuer(
			declarations: new GeneratedIdentifierDeclarations(schemaMapper: $this->schemaMapper, logger: $logger),
			sequences: $this->sequences,
			logger: $logger
		);

	}//end setUp()

	/**
	 * Give the schema one declared property.
	 *
	 * @param array<string, mixed> $annotation The generated-identifier annotation.
	 *
	 * @return void
	 */
	private function declare(array $annotation): void {
		$schema = new Schema();
		$schema->setProperties(
			[
				'caseNumber' => ['type' => 'string', GeneratedIdentifierDeclaration::ANNOTATION => $annotation],
				'title' => ['type' => 'string'],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

	}//end declare()

	/**
	 * An object of schema 777 with the given data.
	 *
	 * @param array<string, mixed> $data The object's data.
	 *
	 * @return ObjectEntity The object.
	 */
	private static function objectWith(array $data): ObjectEntity {
		$object = new ObjectEntity();
		$object->setSchema('777');
		$object->setObject($data);

		return $object;

	}//end objectWith()

	/**
	 * The object's data without the id the entity adds.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<string, mixed> The data.
	 */
	private static function dataOf(ObjectEntity $object): array {
		$data = $object->getObject();
		unset($data['id']);

		return $data;

	}//end dataOf()

	/**
	 * An empty declared property gets the next number in its format, and other data stays.
	 *
	 * @return void
	 */
	public function testAnEmptyPropertyGetsTheNextNumber(): void {
		$this->declare(annotation: ['sequence' => 'case', 'format' => 'Z-{seq:4}']);
		$this->sequences->expects($this->once())->method('reserveNext')->with('gen:case|')->willReturn(42);

		$object = self::objectWith(data: ['title' => 'Permit']);
		$event = new ObjectCreatingEvent($object);
		$this->issuer->fill(object: $object, event: $event);

		$this->assertSame(['title' => 'Permit', 'caseNumber' => 'Z-0042'], self::dataOf(object: $object));
		$this->assertSame([], $event->getErrors());

	}//end testAnEmptyPropertyGetsTheNextNumber()

	/**
	 * A supplied value is kept and the counter is pushed past it.
	 *
	 * @return void
	 */
	public function testASuppliedValueIsKeptAndTheCounterAdvanced(): void {
		$this->declare(annotation: ['sequence' => 'case', 'format' => 'Z-{seq:4}']);
		$this->sequences->expects($this->never())->method('reserveNext');
		$this->sequences->expects($this->once())->method('advanceTo')->with('gen:case|', reserved: 17);

		$object = self::objectWith(data: ['caseNumber' => 'Z-0017']);
		$this->issuer->fill(object: $object, event: new ObjectCreatingEvent($object));

		$this->assertSame(['caseNumber' => 'Z-0017'], self::dataOf(object: $object));

	}//end testASuppliedValueIsKeptAndTheCounterAdvanced()

	/**
	 * A counter that fails refuses the create, says which property and sequence, and writes nothing.
	 *
	 * @return void
	 */
	public function testAFailingCounterRefusesTheCreate(): void {
		$this->declare(annotation: ['sequence' => 'case', 'format' => 'Z-{seq:4}']);
		$this->sequences->method('reserveNext')->willThrowException(new RuntimeException('db down'));

		$object = self::objectWith(data: ['title' => 'Permit']);
		$event = new ObjectCreatingEvent($object);
		$this->issuer->fill(object: $object, event: $event);

		$this->assertSame(['title' => 'Permit'], self::dataOf(object: $object));
		$errors = $event->getErrors();
		$this->assertSame('generated-identifier-unavailable', $errors['code']);
		$this->assertSame('caseNumber', $errors['property']);
		$this->assertSame('case', $errors['sequence']);
		$this->assertTrue($event->isPropagationStopped());

	}//end testAFailingCounterRefusesTheCreate()

	/**
	 * A long partition value is hashed into a key that fits the scope_key column.
	 *
	 * @return void
	 */
	public function testALongPartitionValueGetsAKeyThatFits(): void {
		$this->declare(annotation: ['sequence' => 'case', 'format' => '{seq:3}', 'partitionBy' => 'unit']);
		$asked = [];
		$this->sequences->method('reserveNext')->willReturnCallback(
			static function (string $scope) use (&$asked): int {
				$asked[] = $scope;
				return 1;
			}
		);

		$object = self::objectWith(data: ['unit' => str_repeat('Department of long names ', 4)]);
		$this->issuer->fill(object: $object, event: new ObjectCreatingEvent($object));

		$this->assertCount(1, $asked);
		$this->assertLessThanOrEqual(64, strlen($asked[0]));
		$this->assertStringStartsWith('gen:#', $asked[0]);
		$this->assertSame('001', self::dataOf(object: $object)['caseNumber']);

	}//end testALongPartitionValueGetsAKeyThatFits()

	/**
	 * An object whose schema declares nothing is left alone and takes no number.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutDeclarationsIsLeftAlone(): void {
		$schema = new Schema();
		$schema->setProperties(['title' => ['type' => 'string']]);
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->sequences->expects($this->never())->method('reserveNext');

		$object = self::objectWith(data: ['title' => 'Permit']);
		$this->issuer->fill(object: $object, event: new ObjectCreatingEvent($object));

		$this->assertSame(['title' => 'Permit'], self::dataOf(object: $object));

	}//end testAnObjectWithoutDeclarationsIsLeftAlone()
}//end class
