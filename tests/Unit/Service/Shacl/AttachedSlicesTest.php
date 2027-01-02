<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Shacl\AttachedSlices;
use OCA\OpenRegister\Service\Shacl\SliceRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * One attached slice is read for download, as stored or rewritten (REQ-SHX-003).
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */
#[CoversClass(AttachedSlices::class)]
#[CoversClass(SliceRequest::class)]
final class AttachedSlicesTest extends TestCase {
	private const TURTLE = '<https://data.example/shapes#Adres> a <http://www.w3.org/ns/shacl#NodeShape> .
';

	private static function schema(array $shapes): Schema {
		$schema = new Schema();
		$schema->setConfiguration(['shacl' => ['shapes' => $shapes]]);

		return $schema;
	}//end schema()

	public function testTheStoredFormatIsReturnedAsStored(): void {
		$schema = self::schema(shapes: [['uuid' => 'a', 'format' => 'turtle', 'body' => self::TURTLE]]);

		$this->assertSame(expected: self::TURTLE, actual: (new AttachedSlices())->bodyOf(schema: $schema, request: new SliceRequest(uuid: 'a', format: 'turtle')));
	}//end testTheStoredFormatIsReturnedAsStored()

	public function testAnotherFormatIsRewrittenFromTheParsedSlice(): void {
		$schema = self::schema(shapes: [['uuid' => 'a', 'format' => 'turtle', 'body' => self::TURTLE]]);

		$body = (new AttachedSlices())->bodyOf(schema: $schema, request: new SliceRequest(uuid: 'a', format: 'jsonld'));

		$decoded = json_decode((string) $body, true);
		$this->assertIsArray(actual: $decoded);
		$this->assertStringContainsString(needle: 'https://data.example/shapes#Adres', haystack: (string) $body);
		$this->assertStringContainsString(needle: 'http://www.w3.org/ns/shacl#NodeShape', haystack: (string) $body);
	}//end testAnotherFormatIsRewrittenFromTheParsedSlice()

	public function testAnUnknownUuidASliceWithoutBodyAndNoShapesGiveNull(): void {
		$slices = new AttachedSlices();

		$this->assertNull(actual: $slices->bodyOf(schema: self::schema(shapes: [['uuid' => 'a', 'body' => self::TURTLE]]), request: new SliceRequest(uuid: 'b', format: 'turtle')));
		$this->assertNull(actual: $slices->bodyOf(schema: self::schema(shapes: [['uuid' => 'a', 'format' => 'turtle']]), request: new SliceRequest(uuid: 'a', format: 'turtle')));
		$this->assertNull(actual: $slices->bodyOf(schema: new Schema(), request: new SliceRequest(uuid: 'a', format: 'turtle')));
	}//end testAnUnknownUuidASliceWithoutBodyAndNoShapesGiveNull()

	/**
	 * A slice that does not parse cannot be rewritten into another format: none is offered.
	 *
	 * @return void
	 */
	public function testASliceThatDoesNotParseHasNoOtherFormat(): void {
		$schema = self::schema(shapes: [['uuid' => 'a', 'format' => 'turtle', 'body' => '<unclosed']]);

		$this->assertNull(actual: (new AttachedSlices())->bodyOf(schema: $schema, request: new SliceRequest(uuid: 'a', format: 'jsonld')));
		$this->assertSame(expected: '<unclosed', actual: (new AttachedSlices())->bodyOf(schema: $schema, request: new SliceRequest(uuid: 'a', format: 'turtle')));
	}//end testASliceThatDoesNotParseHasNoOtherFormat()

	public function testAnUndeclaredFormatIsReadAsTurtle(): void {
		$schema = self::schema(shapes: [['uuid' => 'a', 'body' => self::TURTLE]]);

		$this->assertSame(expected: self::TURTLE, actual: (new AttachedSlices())->bodyOf(schema: $schema, request: new SliceRequest(uuid: 'a', format: 'turtle')));
	}//end testAnUndeclaredFormatIsReadAsTurtle()
}//end class
