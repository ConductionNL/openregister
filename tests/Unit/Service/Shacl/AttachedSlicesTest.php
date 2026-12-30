<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Shacl\AttachedSlices;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * One attached slice is read for download, as stored or rewritten (REQ-SHX-003).
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */
#[CoversClass(AttachedSlices::class)]
final class AttachedSlicesTest extends TestCase {
	private const TURTLE = '<https://data.example/shapes#Adres> a <http://www.w3.org/ns/shacl#NodeShape> .
';

	private static function schema(array $shapes): Schema {
		$schema = new Schema();
		$schema->setConfiguration(['shacl' => ['shapes' => $shapes]]);

		return $schema;
	}//end schema()

	public function testTheStoredFormatIsReturnedAsStored(): void {
		$schema = self::schema([['uuid' => 'a', 'format' => 'turtle', 'body' => self::TURTLE]]);

		$this->assertSame(self::TURTLE, (new AttachedSlices())->bodyOf(schema: $schema, uuid: 'a', format: 'turtle'));
	}//end testTheStoredFormatIsReturnedAsStored()

	public function testAnotherFormatIsRewrittenFromTheParsedSlice(): void {
		$schema = self::schema([['uuid' => 'a', 'format' => 'turtle', 'body' => self::TURTLE]]);

		$body = (new AttachedSlices())->bodyOf(schema: $schema, uuid: 'a', format: 'jsonld');

		$decoded = json_decode((string) $body, true);
		$this->assertIsArray($decoded);
		$this->assertStringContainsString('https://data.example/shapes#Adres', (string) $body);
		$this->assertStringContainsString('http://www.w3.org/ns/shacl#NodeShape', (string) $body);
	}//end testAnotherFormatIsRewrittenFromTheParsedSlice()

	public function testAnUnknownUuidASliceWithoutBodyAndNoShapesGiveNull(): void {
		$slices = new AttachedSlices();

		$this->assertNull($slices->bodyOf(schema: self::schema([['uuid' => 'a', 'body' => self::TURTLE]]), uuid: 'b', format: 'turtle'));
		$this->assertNull($slices->bodyOf(schema: self::schema([['uuid' => 'a', 'format' => 'turtle']]), uuid: 'a', format: 'turtle'));
		$this->assertNull($slices->bodyOf(schema: new Schema(), uuid: 'a', format: 'turtle'));
	}//end testAnUnknownUuidASliceWithoutBodyAndNoShapesGiveNull()

	public function testAnUndeclaredFormatIsReadAsTurtle(): void {
		$schema = self::schema([['uuid' => 'a', 'body' => self::TURTLE]]);

		$this->assertSame(self::TURTLE, (new AttachedSlices())->bodyOf(schema: $schema, uuid: 'a', format: 'turtle'));
	}//end testAnUndeclaredFormatIsReadAsTurtle()
}//end class
