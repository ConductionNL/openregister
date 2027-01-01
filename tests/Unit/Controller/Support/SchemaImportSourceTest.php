<?php

/**
 * Unit test for SchemaImportSource.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\SchemaImportControllerServices;
use OCA\OpenRegister\Controller\Support\SchemaImportSource;
use OCA\OpenRegister\Controller\Support\SchemaImportUpdateServices;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\Check\ReimportAnswer;
use OCA\OpenRegister\Service\SchemaImport\SchemaImportServiceInterface;
use OCA\OpenRegister\Service\SchemaImport\SourceUpdate;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Looks up an imported schema and computes its merge with the recorded source.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\SchemaImportSource::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SchemaImportControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SchemaImportUpdateServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\SchemaImportException::class)]
class SchemaImportSourceTest extends TestCase {
	/**
	 * @var SchemaImportServiceInterface&MockObject The importService double.
	 */
	private SchemaImportServiceInterface&MockObject $importService;

	/**
	 * @var SchemaMapperInterface&MockObject The schemaMapper double.
	 */
	private SchemaMapperInterface&MockObject $schemaMapper;

	protected function setUp(): void {
		$this->importService = $this->createMock(SchemaImportServiceInterface::class);
		$this->schemaMapper  = $this->createMock(SchemaMapperInterface::class);
	}

	private function source(?ReimportAnswer $providerReimport = null): SchemaImportSource {
		$updates = null;
		if ($providerReimport !== null) {
			$updates = new SchemaImportUpdateServices(null, $providerReimport);
		}

		return new SchemaImportSource(
			new SchemaImportControllerServices($this->importService, $this->schemaMapper, $this->createMock(RegisterMapperInterface::class), $updates)
		);
	}

	private function schema(?array $configuration, array $properties = []): Schema {
		$schema = new Schema();
		$schema->setConfiguration($configuration);
		$schema->setProperties($properties);
		return $schema;
	}

	public function testAMissingSchemaIsNotFound(): void {
		$this->schemaMapper->method('find')->willThrowException(new DoesNotExistException('gone'));

		$answer = $this->source()->importedSchema(9);

		$this->assertInstanceOf(JSONResponse::class, $answer);
		$this->assertSame(404, $answer->getStatus());
		$this->assertSame(['error' => 'Schema not found'], $answer->getData());
	}

	public function testASchemaNotImportedFromAStandardIsRefused(): void {
		$this->schemaMapper->method('find')->willReturn($this->schema(['other' => true]));

		$answer = $this->source()->importedSchema(9);

		$this->assertInstanceOf(JSONResponse::class, $answer);
		$this->assertSame(422, $answer->getStatus());
		$this->assertStringContainsString('not imported from a standard', $answer->getData()['error']);
	}

	public function testAnImportSourceThatIsNotAnObjectIsRefusedToo(): void {
		$this->schemaMapper->method('find')->willReturn($this->schema(['importSource' => 'gemma']));

		$this->assertSame(422, $this->source()->importedSchema(9)->getStatus());
	}

	public function testAnImportedSchemaIsReturned(): void {
		$schema = $this->schema(['importSource' => ['dialect' => 'json-schema', 'url' => 'https://example.org/s.json']]);
		$this->schemaMapper->expects($this->once())->method('find')->with(9)->willReturn($schema);

		$this->assertSame($schema, $this->source()->importedSchema(9));
	}

	public function testTheDialectMergeGetsTheSourceThePropertiesAndTheConfirmedConflicts(): void {
		$importSource = ['dialect' => 'json-schema', 'url' => 'https://example.org/s.json'];
		$schema       = $this->schema(['importSource' => $importSource], ['title' => ['type' => 'string']]);
		$merge        = ['changes' => ['title'], 'conflicts' => []];
		$this->importService->expects($this->once())->method('previewUpdateFromSource')->with(
			$this->callback(
				static fn (SourceUpdate $update): bool => $update->importSource === $importSource
					&& $update->currentProperties === ['title' => ['type' => 'string']]
					&& $update->resolvedConflicts === ['title', 'name']
			)
		)->willReturn($merge);

		$answer = $this->source()->providerOrSourceDiff($schema, ['resolveConflicts' => ['title', 7, 'name']]);

		$this->assertSame($merge, $answer);
	}

	public function testAFailingImportAnswersWithItsOwnStatus(): void {
		$schema = $this->schema(['importSource' => ['url' => 'https://example.org/s.json']]);
		$this->importService->method('previewUpdateFromSource')->willThrowException(new SchemaImportException('source unreachable', 502));

		$answer = $this->source()->providerOrSourceDiff($schema, []);

		$this->assertInstanceOf(JSONResponse::class, $answer);
		$this->assertSame(502, $answer->getStatus());
		$this->assertSame(['error' => 'source unreachable'], $answer->getData());
	}

	public function testAProviderImportedSchemaIsAnsweredByItsProvider(): void {
		$schema   = $this->schema(['importSource' => ['provider' => 'gemma']]);
		$provider = $this->createMock(ReimportAnswer::class);
		$provider->expects($this->once())->method('forSchema')->with($schema, ['apply' => true])
			->willReturn(['body' => ['applied' => true], 'status' => 201]);
		$this->importService->expects($this->never())->method('previewUpdateFromSource');

		$answer = $this->source($provider)->providerOrSourceDiff($schema, ['apply' => true]);

		$this->assertInstanceOf(JSONResponse::class, $answer);
		$this->assertSame(201, $answer->getStatus());
		$this->assertSame(['applied' => true], $answer->getData());
	}

	public function testASchemaTheProviderDoesNotAnswerFallsBackToTheDialectMerge(): void {
		$schema   = $this->schema(['importSource' => ['url' => 'https://example.org/s.json']]);
		$provider = $this->createMock(ReimportAnswer::class);
		$provider->method('forSchema')->willReturn(null);
		$this->importService->expects($this->once())->method('previewUpdateFromSource')->willReturn(['changes' => []]);

		$this->assertSame(['changes' => []], $this->source($provider)->providerOrSourceDiff($schema, []));
	}
}
