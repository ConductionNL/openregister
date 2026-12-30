<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Object\SaveObject\RelationCascadeHandler;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Every reference format the spec names (numeric id, UUID, slug, JSON Schema
 * path, URL) resolves to the one schema it names, slugs case-insensitively.
 *
 * @spec openspec/specs/referential-integrity/spec.md#scenario-resolve-schema-reference-via-multiple-formats
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject\RelationCascadeHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\EntityLookup::class)]
class RelationCascadeSchemaReferenceFormatsTest extends TestCase {
	private const UUID = '9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d';

	/**
	 * @return array<string, array{string}>
	 */
	public static function referencesToNote(): array {
		return [
			'numeric id' => ['12'],
			'uuid' => [self::UUID],
			'slug' => ['note'],
			'slug, other case' => ['NOTE'],
			'json schema path' => ['#/components/schemas/Note'],
			'url' => ['https://register.example/api/schemas/Note'],
			'url with query' => ['https://register.example/api/schemas/note?version=2'],
		];
	}//end referencesToNote()

	#[DataProvider('referencesToNote')]
	public function testEachFormatResolvesToTheNamedSchema(string $reference): void {
		$this->assertSame('12', $this->handler()->resolveSchemaReference($reference));
	}//end testEachFormatResolvesToTheNamedSchema()

	public function testAReferenceToNoSchemaResolvesToNothing(): void {
		$handler = $this->handler();
		$this->assertNull($handler->resolveSchemaReference('#/components/schemas/Unknown'));
		$this->assertNull($handler->resolveSchemaReference('404'));
		$this->assertNull($handler->resolveSchemaReference(''));
	}//end testAReferenceToNoSchemaResolvesToNothing()

	public function testTheSlugMatchPicksTheNamedSchemaAmongOthers(): void {
		$this->assertSame('13', $this->handler()->resolveSchemaReference('#/components/schemas/person'));
	}//end testTheSlugMatchPicksTheNamedSchemaAmongOthers()

	private function handler(): RelationCascadeHandler {
		$note = new Schema();
		$note->setId(12);
		$note->setUuid(self::UUID);
		$note->setSlug('Note');
		$person = new Schema();
		$person->setId(13);
		$person->setSlug('Person');

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(
			function (...$args) use ($note) {
				$id = (string)($args['id'] ?? $args[0] ?? '');
				if ($id === '12' || $id === self::UUID) {
					return $note;
				}

				throw new DoesNotExistException('no schema ' . $id);
			}
		);
		$schemas->method('findAll')->willReturn([$person, $note]);

		return new RelationCascadeHandler(
			catalog: new SchemaCatalog(registers: $this->createMock(RegisterMapperInterface::class), schemas: $schemas, tables: $this->createMock(MagicMapperInterface::class)),
			logger: new NullLogger()
		);
	}//end handler()
}//end class
