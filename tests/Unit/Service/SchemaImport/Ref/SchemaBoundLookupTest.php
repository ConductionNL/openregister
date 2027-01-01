<?php

declare(strict_types=1);

/**
 * Which local schema an upstream schema url is bound to: the import binding first, the `source` column second.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Ref
 *
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Ref;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\SchemaImport\Ref\SchemaBoundLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(SchemaBoundLookup::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class SchemaBoundLookupTest extends TestCase {

	private const URL = 'https://example.org/schemas/person.json';

	private function schema(?string $slug, ?array $configuration = null): Schema {
		$schema = new Schema();
		$schema->setSlug($slug);
		$schema->setConfiguration($configuration);
		return $schema;
	}

	private function bound(?string $slug, mixed $url): Schema {
		return $this->schema(slug: $slug, configuration: ['importSource' => ['upstream' => ['url' => $url]]]);
	}

	public function testAnImportBindingAnswersWithoutReadingTheSourceColumn(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findAllWithConfigurationKey')->with('importSource')->willReturn([$this->bound('person', self::URL)]);
		$schemas->expects($this->never())->method('findAll');

		$this->assertSame('person', (new SchemaBoundLookup($schemas))->slugForUpstreamUrl(url: self::URL));
	}

	public function testWithoutABindingTheSchemaWhoseSourceIsTheUrlAnswers(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findAllWithConfigurationKey')->willReturn([$this->bound('other', 'https://example.org/other.json')]);
		$schemas->expects($this->once())->method('findAll')
			->with(1, null, ['source' => self::URL])
			->willReturn([$this->schema('person-from-source')]);

		$this->assertSame('person-from-source', (new SchemaBoundLookup($schemas))->slugForUpstreamUrl(url: self::URL));
	}

	public function testAnUnknownUrlIsNull(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findAllWithConfigurationKey')->willReturn([]);
		$schemas->method('findAll')->willReturn([]);

		$this->assertNull((new SchemaBoundLookup($schemas))->slugForUpstreamUrl(url: self::URL));
	}

	public function testBindingsWithoutAUsableUrlOrSlugAreLeftOut(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findAllWithConfigurationKey')->willReturn([
			$this->bound('empty-url', ''),
			$this->bound('not-a-string', ['url' => self::URL]),
			$this->bound(null, self::URL),
			$this->schema('no-configuration'),
		]);
		$schemas->method('findAll')->willReturn([]);

		$this->assertNull((new SchemaBoundLookup($schemas))->slugForUpstreamUrl(url: self::URL));
	}

	public function testTheBindingsAreReadOnceForManyLookups(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->once())->method('findAllWithConfigurationKey')->willReturn([$this->bound('person', self::URL)]);
		$lookup = new SchemaBoundLookup($schemas);

		$lookup->slugForUpstreamUrl(url: self::URL);
		$lookup->slugForUpstreamUrl(url: self::URL);

		$this->assertSame('person', $lookup->slugForUpstreamUrl(url: self::URL));
	}
}
