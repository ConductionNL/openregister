<?php

/**
 * BaseSchemaWriter writes the proposed register and schemas through the configuration import.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ConfigurationTransferInterface;
use OCA\OpenRegister\Service\Import\BaseImportRun;
use OCA\OpenRegister\Service\Import\BaseSchemaWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Import\BaseSchemaWriter::class)]
#[UsesClass(\OCA\OpenRegister\Db\Configuration::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class BaseSchemaWriterTest extends TestCase {

	/** @var array<string, mixed>|null */
	private ?array $document = null;

	/** @var array<string, mixed>|null */
	private ?array $configuration = null;

	private function proposal(): array {
		return [
			'register' => ['title' => 'Projecten', 'slug' => 'projecten', 'source' => 'Baserow'],
			'schemas'  => [
				'Projects' => ['title' => 'Project', 'slug' => 'project', 'properties' => ['name' => ['type' => 'string']]],
				'Tasks'    => ['title' => 'Task', 'slug' => 'task', 'properties' => []],
			],
		];
	}

	private function writer(array $answer): BaseSchemaWriter {
		$transfer = $this->createMock(ConfigurationTransferInterface::class);
		$transfer->method('importFromJson')->willReturnCallback(
			function (array $data) use ($answer): array {
				$this->document = $data;
				return $answer;
			}
		);
		$configurations = $this->createMock(ConfigurationMapperInterface::class);
		$configurations->method('createFromArray')->willReturnCallback(
			function (array $data): Configuration {
				$this->configuration = $data;
				return new Configuration();
			}
		);

		return new BaseSchemaWriter(transfer: $transfer, configurations: $configurations);
	}

	private static function written(int $registerId, array $slugs): array {
		$register = new Register();
		$register->setId($registerId);
		$schemas = [];
		foreach ($slugs as $id => $slug) {
			$schema = new Schema();
			$schema->setId($id);
			$schema->setSlug($slug);
			$schemas[] = $schema;
		}

		return ['registers' => [$register], 'schemas' => $schemas];
	}

	public function testTheRegisterIdAndTheSchemaIdPerTableComeBack(): void {
		$result = $this->writer(answer: self::written(registerId: 3, slugs: [11 => 'task', 10 => 'project']))->writeSchemas(proposal: $this->proposal());

		self::assertSame([3, ['Projects' => 10, 'Tasks' => 11]], $result);
	}

	public function testEverySchemaGetsTheSourceRowIdPropertyAndTheRegisterListsThem(): void {
		$this->writer(answer: self::written(registerId: 3, slugs: [10 => 'project', 11 => 'task']))->writeSchemas(proposal: $this->proposal());

		$components = $this->document['components'];
		self::assertSame(['project', 'task'], $components['registers']['projecten']['schemas']);
		self::assertSame('string', $components['schemas']['project']['properties'][BaseImportRun::SOURCE_ID]['type']);
		self::assertSame('The row id in Baserow.', $components['schemas']['task']['properties'][BaseImportRun::SOURCE_ID]['description']);
		self::assertSame(['type' => 'string'], $components['schemas']['project']['properties']['name']);
	}

	public function testTheConfigurationNamesTheSourceProduct(): void {
		$this->writer(answer: self::written(registerId: 3, slugs: [10 => 'project', 11 => 'task']))->writeSchemas(proposal: $this->proposal());

		self::assertSame('Projecten', $this->configuration['title']);
		self::assertSame('Imported from a Baserow base.', $this->configuration['description']);
		self::assertSame('openregister', $this->configuration['app']);
	}

	public function testARegisterTheImportDidNotCreateIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The register "projecten" could not be created.');

		$this->writer(answer: ['registers' => [], 'schemas' => []])->writeSchemas(proposal: $this->proposal());
	}

	public function testASchemaTheImportDidNotCreateIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The schema "task" for table "Tasks" could not be created.');

		$this->writer(answer: self::written(registerId: 3, slugs: [10 => 'project']))->writeSchemas(proposal: $this->proposal());
	}
}//end class
