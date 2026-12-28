<?php

/**
 * Unit test for the nightly check over all imported schemas and the baseline comparison (L1.10).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\SchemaImport\Check\BaselineDiff;
use OCA\OpenRegister\Service\SchemaImport\Check\ProviderCheckRun;
use OCA\OpenRegister\Service\SchemaImport\Check\ProviderSourceCheck;
use OCA\OpenRegister\Service\SchemaImport\Check\SchemaSourceCheck;
use OCA\OpenRegister\Service\SchemaImport\Check\SourceCheckInputs;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderStore;
use PHPUnit\Framework\TestCase;

/**
 * The run groups schemas by provider, checks budget-skipped schemas first, writes only
 * importSource.lastCheck, leaves disabled or unknown providers alone and counts per provider.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
class SchemaSourceCheckTest extends TestCase {

	/**
	 * The schemas the mapper was asked to save.
	 *
	 * @var array<int, Schema>
	 */
	private array $saved = [];

	/**
	 * A schema with an importSource block.
	 *
	 * @param string               $slug         The slug.
	 * @param array<string, mixed> $importSource The block.
	 *
	 * @return Schema The schema.
	 */
	private function schema(string $slug, array $importSource): Schema {
		$schema = new Schema();
		$schema->setSlug($slug);
		$schema->setProperties(['name' => ['type' => 'string']]);
		$schema->setConfiguration(['importSource' => $importSource, 'other' => 'kept']);
		return $schema;
	}//end schema()

	/**
	 * The check over the given schemas and a provider check that answers per source.
	 *
	 * @param array<int, Schema> $schemas   The imported schemas.
	 * @param callable           $perSource Builds a lastCheck block from an importSource block.
	 * @param array<int, array>  $orders    Collects the reference order per provider.
	 *
	 * @return SchemaSourceCheck The check.
	 */
	private function check(array $schemas, callable $perSource, array &$orders): SchemaSourceCheck {
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->method('findAllWithConfigurationKey')->willReturn($schemas);
		$mapper->method('update')->willReturnCallback(function (Schema $schema): Schema {
			$this->saved[] = $schema;
			return $schema;
		});

		$presets = new SchemaProviderPresets();
		$store   = $this->createMock(SchemaProviderStore::class);
		$store->method('get')->willReturnCallback(static fn (string $id) => match ($id) {
			'don' => $presets->get('don'),
			'ggm' => $presets->get('ggm')->withState(false, false),
			default => null,
		});

		$providers = $this->createMock(ProviderSourceCheck::class);
		$providers->method('check')->willReturnCallback(static function (ProviderCheckRun $run, array $sources) use ($perSource, &$orders): array {
			$orders[$run->provider->id] = array_column($sources, 'reference');
			return array_map($perSource, $sources);
		});

		return new SchemaSourceCheck(new SourceCheckInputs($mapper, $store, new \OCA\OpenRegister\Service\Schema\SchemaDiffService()), $providers);
	}//end check()

	/**
	 * Budget-skipped schemas go first; only lastCheck changes; disabled and unknown providers are left alone.
	 *
	 * @return void
	 */
	public function testSkippedSchemasGoFirstAndOnlyLastCheckIsWritten(): void {
		$orders  = [];
		$schemas = [
			$this->schema('a', ['provider' => 'don', 'reference' => 'a', 'baseline' => ['x' => 1]]),
			$this->schema('b', ['provider' => 'don', 'reference' => 'b', 'lastCheck' => ['skipped' => 'budget']]),
			$this->schema('c', ['provider' => 'ggm', 'reference' => 'c']),
			$this->schema('d', ['provider' => 'gone', 'reference' => 'd']),
			$this->schema('e', ['dialect' => 'json-schema']),
		];
		$check = $this->check($schemas, static fn (array $source): array => ['at' => 'now', 'updateAvailable' => $source['reference'] === 'a'], $orders);

		$summary = $check->run('now');

		$this->assertSame(['don' => ['b', 'a']], $orders);
		$this->assertSame(['don' => ['checked' => 1, 'marked' => 1, 'skipped' => 0, 'errors' => 0]], $summary);
		$this->assertCount(2, $this->saved);
		$configuration = $schemas[0]->getConfiguration();
		$this->assertSame(['at' => 'now', 'updateAvailable' => true], $configuration['importSource']['lastCheck']);
		$this->assertSame(['x' => 1], $configuration['importSource']['baseline']);
		$this->assertSame('kept', $configuration['other']);
		$this->assertSame(['name' => ['type' => 'string']], $schemas[0]->getProperties());
		$this->assertArrayNotHasKey('lastCheck', $schemas[2]->getConfiguration()['importSource']);
	}//end testSkippedSchemasGoFirstAndOnlyLastCheckIsWritten()

	/**
	 * Errors and budget skips are counted apart.
	 *
	 * @return void
	 */
	public function testTheSummaryCountsErrorsAndSkips(): void {
		$orders  = [];
		$schemas = [
			$this->schema('a', ['provider' => 'don', 'reference' => 'a']),
			$this->schema('b', ['provider' => 'don', 'reference' => 'b']),
		];
		$check = $this->check($schemas, static fn (array $source): array => match ($source['reference']) {
			'a' => ['at' => 'now', 'error' => 'provider_unreachable'],
			default => ['at' => 'now', 'skipped' => 'budget'],
		}, $orders);

		$this->assertSame(['don' => ['checked' => 0, 'marked' => 0, 'skipped' => 1, 'errors' => 1]], $check->run('now'));
	}//end testTheSummaryCountsErrorsAndSkips()

	/**
	 * Key order does not count; the include list limits the comparison.
	 *
	 * @return void
	 */
	public function testTheBaselineComparisonIgnoresKeyOrderAndExcludedProperties(): void {
		$diff     = new BaselineDiff();
		$baseline = ['name' => ['type' => 'string', 'title' => 'Name'], 'tags' => ['type' => 'array', 'items' => ['b', 'a']]];

		$this->assertFalse($diff->differs(['tags' => ['items' => ['b', 'a'], 'type' => 'array'], 'name' => ['title' => 'Name', 'type' => 'string']], ['baseline' => $baseline]));
		$this->assertTrue($diff->differs(['name' => ['type' => 'string', 'title' => 'Name'], 'tags' => ['type' => 'array', 'items' => ['a', 'b']]], ['baseline' => $baseline]));
		$this->assertFalse($diff->differs(['name' => ['type' => 'string', 'title' => 'Name'], 'extra' => ['type' => 'string']], ['baseline' => $baseline, 'include' => ['name']]));
	}//end testTheBaselineComparisonIgnoresKeyOrderAndExcludedProperties()
}//end class
