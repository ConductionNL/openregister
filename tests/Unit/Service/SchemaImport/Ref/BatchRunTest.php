<?php

/**
 * A reference batch run queues each document once and records what it resolved.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Ref
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Ref;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Ref\BatchRequest;
use OCA\OpenRegister\Service\SchemaImport\Ref\BatchRun;
use OCA\OpenRegister\Service\SchemaImport\Ref\BoundSchemaLookup;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefContext;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefResolution;
use OCA\OpenRegister\Service\SchemaImport\Ref\ReferencePlan;
use PHPUnit\Framework\TestCase;

class BatchRunTest extends TestCase {

	private function batch(): BatchRun {
		$provider = new SchemaProvider(
			[
				'id' => 'docs',
				'preset' => null,
				'kind' => 'json-schema-url',
				'dialect' => 'json-schema',
				'title' => 'Docs',
				'enabled' => true,
				'config' => ['url' => 'https://example.org/a.json'],
				'license' => [],
			]
		);
		$context  = new RefContext($provider, $this->createMock(BoundSchemaLookup::class));

		return new BatchRun(new BatchRequest($context, new ReferencePlan([])));
	}

	public function testADocumentIsQueuedOnceAndItsSlugIsReturnedEveryTime(): void {
		$run   = $this->batch();
		$first = ['url' => 'https://example.com/a.json', 'slug' => 'a', 'depth' => 1];

		$this->assertSame('a', $run->enqueue($first));
		$this->assertSame('a', $run->enqueue(['url' => 'https://example.com/a.json', 'slug' => 'other', 'depth' => 2]));
		$this->assertSame([$first], $run->queue);
		$this->assertSame(['https://example.com/a.json' => 'a'], $run->visited);
	}

	public function testDifferentDocumentsAreAllQueued(): void {
		$run = $this->batch();
		$run->enqueue(['url' => 'u1', 'slug' => 's1', 'depth' => 1]);
		$run->enqueue(['url' => 'u2', 'slug' => 's2', 'depth' => 1]);

		$this->assertCount(2, $run->queue);
	}

	public function testARecordedDocumentKeepsItsPropertiesReferencesAndDefaults(): void {
		$run        = $this->batch();
		$resolution = new RefResolution();
		$resolution->properties = ['name' => ['type' => 'string']];
		$resolution->references = ['https://example.com/b.json'];

		$run->record(['url' => 'u1', 'slug' => 's1', 'depth' => 2], $resolution);

		$this->assertSame(
			[[
				'url' => 'u1',
				'slug' => 's1',
				'depth' => 2,
				'title' => '',
				'required' => [],
				'properties' => ['name' => ['type' => 'string']],
				'references' => ['https://example.com/b.json'],
			]],
			$run->schemas
		);
		$this->assertSame([], $run->warnings);
	}

	public function testTitleRequiredAndWarningsAreCarriedWithTheDocumentUrl(): void {
		$run        = $this->batch();
		$resolution = new RefResolution();
		$resolution->warnings = [['code' => 'dangling', 'path' => '#/a', 'ref' => 'x']];

		$run->record(['url' => 'u9', 'slug' => 's9', 'depth' => 1, 'title' => 'Person', 'required' => ['name']], $resolution);

		$this->assertSame('Person', $run->schemas[0]['title']);
		$this->assertSame(['name'], $run->schemas[0]['required']);
		$this->assertSame([['url' => 'u9', 'code' => 'dangling', 'path' => '#/a', 'ref' => 'x']], $run->warnings);
	}
}
