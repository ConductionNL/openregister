<?php

/**
 * OpenRegister - SchemaCacheCodec turns a schema into its cache array and back.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schemas
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use DateTime;
use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Schemas\SchemaCacheCodec;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Schemas\SchemaCacheCodec::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\AnnotationVocabulary::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
final class SchemaCacheCodecTest extends TestCase {

	/**
	 * A schema encodes to every cached field, dates as `Y-m-d H:i:s`, and nothing Schema does not declare.
	 *
	 * @return void
	 */
	public function testASchemaEncodesToItsCachedFields(): void {
		$schema = $this->schema(100);
		$schema->setCreated(new DateTime('2025-06-01 12:00:00'));
		$schema->setUpdated(new DateTime('2025-06-15 14:30:00'));

		$result = (new SchemaCacheCodec())->encode($schema);

		$this->assertSame(100, $result['id']);
		$this->assertSame('test-uuid-100', $result['uuid']);
		$this->assertSame('Test Schema 100', $result['title']);
		$this->assertSame('1.0.0', $result['version']);
		$this->assertSame('Test description', $result['description']);
		$this->assertSame('Test summary', $result['summary']);
		$this->assertSame(['name'], $result['required']);
		$this->assertSame(['facetable' => true], $result['configuration']);
		$this->assertSame('test-org', $result['organisation']);
		$this->assertSame('2025-06-01 12:00:00', $result['created']);
		$this->assertSame('2025-06-15 14:30:00', $result['updated']);
		// `tags` and `register` are not Schema fields; reading them used to throw.
		$this->assertArrayNotHasKey('tags', $result);
		$this->assertArrayNotHasKey('register', $result);
	}

	/**
	 * A schema without dates encodes them as null.
	 *
	 * @return void
	 */
	public function testMissingDatesEncodeAsNull(): void {
		$result = (new SchemaCacheCodec())->encode($this->schema(101));

		$this->assertNull($result['created']);
		$this->assertNull($result['updated']);
	}

	/**
	 * What encode() writes, decode() rebuilds field for field.
	 *
	 * @return void
	 */
	public function testDecodeRebuildsWhatEncodeWrote(): void {
		$codec  = new SchemaCacheCodec();
		$schema = $this->schema(102);
		$schema->setCreated(new DateTime('2025-01-02 03:04:05'));
		$schema->setUpdated(new DateTime('2025-02-03 04:05:06'));

		$rebuilt = $codec->decode(json_decode(json_encode($codec->encode($schema)), true));

		$this->assertSame($codec->encode($schema), $codec->encode($rebuilt));
		$this->assertSame('2025-02-03 04:05:06', $rebuilt->getUpdated()->format('Y-m-d H:i:s'));
	}

	/**
	 * Null and empty cached dates leave the schema's dates unset.
	 *
	 * @return void
	 */
	public function testEmptyCachedDatesAreNotSet(): void {
		$codec = new SchemaCacheCodec();
		$data  = $codec->encode($this->schema(103));
		$data['updated'] = '';

		$rebuilt = $codec->decode($data);

		$this->assertNull($rebuilt->getCreated());
		$this->assertNull($rebuilt->getUpdated());
	}

	/**
	 * A cached date that does not parse throws, so the handler can treat the row as unreadable.
	 *
	 * @return void
	 */
	public function testAnUnparsableDateThrows(): void {
		$codec = new SchemaCacheCodec();
		$data  = $codec->encode($this->schema(104));
		$data['created'] = 'not a date';

		$this->expectException(Exception::class);
		$codec->decode($data);
	}

	/**
	 * A schema with every cached field set, apart from its dates.
	 *
	 * @param int $id The schema id.
	 *
	 * @return Schema The schema.
	 */
	private function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setUuid('test-uuid-' . $id);
		$schema->setTitle('Test Schema ' . $id);
		$schema->setVersion('1.0.0');
		$schema->setDescription('Test description');
		$schema->setSummary('Test summary');
		$schema->setProperties(['name' => ['type' => 'string']]);
		$schema->setRequired(['name']);
		$schema->setArchive([]);
		$schema->setConfiguration(['facetable' => true]);
		$schema->setSource('test-source');
		$schema->setOrganisation('test-org');
		$schema->setOwner('admin');

		return $schema;
	}
}
