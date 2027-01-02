<?php

/**
 * Unit test for SchemaConversionPreview.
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

use OCA\OpenRegister\Controller\Support\SchemaConversionPreview;
use OCA\OpenRegister\Controller\Support\SchemaMigrationDomain;
use OCA\OpenRegister\Controller\Support\SchemaMigrationConversion;
use OCA\OpenRegister\Controller\Support\SchemaMigrationRun;
use OCA\OpenRegister\Controller\Support\SchemaMigrationServices;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Schema\PropertyConversionServiceInterface;
use OCA\OpenRegister\Service\Schema\SchemaMigrationServiceInterface;
use OCA\OpenRegister\Service\Schema\SchemaObjectReaderInterface;
use OCA\OpenRegister\Service\Schema\SchemaRevalidatorInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The property conversion answers of the schema migration API.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\SchemaConversionPreview::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SchemaMigrationDomain::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class SchemaConversionPreviewTest extends TestCase {
	/**
	 * @var PropertyConversionServiceInterface&MockObject The conversion service double.
	 */
	private PropertyConversionServiceInterface&MockObject $conversions;
	/**
	 * @var SchemaObjectReaderInterface&MockObject The stored-value reader double.
	 */
	private SchemaObjectReaderInterface&MockObject $reader;
	/**
	 * @var SchemaMapperInterface&MockObject The schema mapper double.
	 */
	private SchemaMapperInterface&MockObject $schemas;

	protected function setUp(): void {
		$this->conversions = $this->createMock(PropertyConversionServiceInterface::class);
		$this->reader      = $this->createMock(SchemaObjectReaderInterface::class);
		$this->schemas     = $this->createMock(SchemaMapperInterface::class);
	}

	private function preview(array $params = [], bool $configured = true): SchemaConversionPreview {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $name, $default = null) => ($params[$name] ?? $default));
		$conversions = null;
		if ($configured === true) {
			$conversions = $this->conversions;
		}
		$domain = new SchemaMigrationDomain(
			migration: new SchemaMigrationRun(
				services: new SchemaMigrationServices(
					revalidationService: $this->createMock(SchemaRevalidatorInterface::class),
					migrationService: $this->createMock(SchemaMigrationServiceInterface::class)
				),
				objectReader: $this->reader
			),
			conversion: new SchemaMigrationConversion(
				conversions: $conversions
			)
		);
		return new SchemaConversionPreview($domain, $this->schemas, $request);
	}

	private function schemaWith(array $properties): void {
		$schema = new Schema();
		$schema->setProperties($properties);
		$this->schemas->method('find')->with(3)->willReturn($schema);
	}

	public function testWithoutConversionNoConversionsAreSupported(): void {
		$this->assertSame(['results' => [], 'total' => 0], $this->preview([], false)->supported()->getData());
	}

	public function testTheSupportedConversionsAreCounted(): void {
		$this->conversions->method('supported')->willReturn([['from' => 'string', 'to' => 'integer']]);
		$this->assertSame(['results' => [['from' => 'string', 'to' => 'integer']], 'total' => 1], $this->preview()->supported()->getData());
	}

	public function testAPreviewWithoutConversionOrValueReaderIsNotImplemented(): void {
		$this->assertSame(501, $this->preview([], false)->preview(3)->getStatus());
		$this->reader->method('canReadValues')->willReturn(false);
		$this->assertSame(501, $this->preview()->preview(3)->getStatus());
	}

	public function testAMissingSchemaIsNotFound(): void {
		$this->reader->method('canReadValues')->willReturn(true);
		$this->schemas->method('find')->willThrowException(new DoesNotExistException('gone'));
		$answer = $this->preview(['property' => 'age', 'to' => 'integer'])->preview(3);
		$this->assertSame([404, ['error' => 'Schema not found']], [$answer->getStatus(), $answer->getData()]);
	}

	public function testThePropertyAndTheTargetAreRequired(): void {
		$this->reader->method('canReadValues')->willReturn(true);
		$this->schemaWith(['age' => ['type' => 'string']]);
		$this->assertSame(422, $this->preview(['property' => 'age', 'to' => '  '])->preview(3)->getStatus());
	}

	public function testAnUnknownPropertyIsNotFound(): void {
		$this->reader->method('canReadValues')->willReturn(true);
		$this->schemaWith(['age' => ['type' => 'string']]);
		$answer = $this->preview(['property' => 'size', 'to' => 'integer'])->preview(3);
		$this->assertSame([404, ['error' => 'The schema has no property "size"']], [$answer->getStatus(), $answer->getData()]);
	}

	public function testAnUnsupportedConversionIsRefusedWithItsReason(): void {
		$this->reader->method('canReadValues')->willReturn(true);
		$this->schemaWith(['age' => ['type' => 'integer']]);
		$this->conversions->method('isSupported')->with('integer', 'boolean')->willReturn(false);
		$this->conversions->method('refusalReason')->willReturn('lossy');
		$this->reader->expects($this->never())->method('storedValues');
		$answer = $this->preview(['property' => 'age', 'to' => 'boolean'])->preview(3);
		$this->assertSame(422, $answer->getStatus());
		$this->assertSame('lossy', $answer->getData()['error']);
		$this->assertFalse($answer->getData()['supported']);
		$this->assertSame('age', $answer->getData()['property']);
	}

	public function testASupportedConversionPreviewsTheStoredValuesOfAnUntypedProperty(): void {
		$this->reader->method('canReadValues')->willReturn(true);
		$this->schemaWith(['age' => []]);
		$this->conversions->method('isSupported')->with('string', 'integer')->willReturn(true);
		$this->reader->expects($this->once())->method('storedValues')->with(3, 'age')->willReturn(['1', 'x']);
		$this->conversions->method('preview')->with(['1', 'x'], 'string', 'integer')->willReturn(['converts' => 1, 'fails' => 1]);
		$answer = $this->preview(['property' => ' age ', 'to' => 'integer'])->preview(3);
		$this->assertSame(200, $answer->getStatus());
		$this->assertSame(1, $answer->getData()['converts']);
		$this->assertSame('integer', $answer->getData()['to']);
		$this->assertSame('string', $answer->getData()['from']);
	}
}
