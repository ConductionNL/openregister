<?php

/**
 * InstanceSetLoader loads a set and reports one outcome per row.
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
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectFileCarrierInterface;
use OCA\OpenRegister\Service\ConfigurationTransferInterface;
use OCA\OpenRegister\Service\Import\InstanceSetConfigurationPorts;
use OCA\OpenRegister\Service\Import\InstanceSetLoader;
use OCA\OpenRegister\Service\Import\InstanceSetUnlistedObjects;
use OCA\OpenRegister\Service\Import\InstanceSetSerialiser;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * An instance moves to another host (REQ-IPC-005).
 */
final class InstanceSetLoaderTest extends TestCase {

	/** @var list<array{string, int|null, string, string}> */
	private array $written = [];

	/** @var array<string, mixed> */
	private array $config = [];

	private function loader(?callable $import=null, ?\OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface $objects=null): InstanceSetLoader {
		$transfer = $this->createMock(ConfigurationTransferInterface::class);
		$transfer->method('importFromJson')->willReturnCallback(
			$import ?? static function (array $data): array {
				$register = new Register();
				$register->setId(7);
				$schema = new Schema();
				$schema->setSlug('leerling');
				$object = new ObjectEntity();
				$object->setUuid('u-1');
				return ['registers' => [$register], 'schemas' => [$schema], 'objects' => [$object], 'failed' => ['schemas' => []]];
			}
		);

		$configurations = $this->createMock(ConfigurationMapperInterface::class);
		$configurations->method('createFromArray')->willReturn(new Configuration());

		$files = $this->createMock(ObjectFileCarrierInterface::class);
		$files->method('attach')->willReturnCallback(
			function (string $uuid, ?int $registerId, string $name, string $content): void {
				if ($name === 'broken.pdf') {
					throw new RuntimeException('disk full');
				}

				$this->written[] = [$uuid, $registerId, $name, $content];
			}
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('hasKey')->willReturnCallback(static fn (string $app, string $key): bool => $key === 'solrHost');
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->config[$key] = $value;
				return true;
			}
		);
		$appConfig->method('setValueInt')->willReturnCallback(
			function (string $app, string $key, int $value): bool {
				$this->config[$key] = $value;
				return true;
			}
		);

		return new InstanceSetLoader(new InstanceSetConfigurationPorts($transfer, $configurations), $files, $appConfig, new InstanceSetUnlistedObjects($objects));
	}

	private function set(): array {
		return [
			'format'        => InstanceSetSerialiser::FORMAT,
			'version'       => InstanceSetSerialiser::VERSION,
			'registers'     => [
				'school' => [
					'components' => [
						'objects' => [
							['@self' => ['id' => 'u-1'], 'naam' => 'Anna'],
							['@self' => ['id' => 'u-2'], 'naam' => 'Bram'],
						],
					],
				],
			],
			'files'         => [
				'school' => [
					'u-1' => [
						['name' => 'rapport.pdf', 'mimeType' => 'application/pdf', 'size' => 5, 'content' => base64_encode('%PDF-')],
						['name' => 'broken.pdf', 'mimeType' => 'application/pdf', 'size' => 1, 'content' => base64_encode('x')],
					],
				],
			],
			'configuration' => ['pageSize' => 50, 'solrHost' => 'http://old-host'],
			'secrets'       => ['excluded' => true, 'paths' => ['configuration.apiToken'], 'note' => ''],
		];
	}

	private static function rowsOf(array $rows, string $kind): array {
		return array_values(array_filter($rows, static fn (array $row): bool => $row['kind'] === $kind));
	}

	public function testALoadedSetReportsOneOutcomePerRow(): void {
		$rows = $this->loader()->load($this->set());

		$this->assertSame([['kind' => 'register', 'item' => 'school', 'status' => 'loaded']], self::rowsOf($rows, 'register'));
		$this->assertSame('leerling', self::rowsOf($rows, 'schema')[0]['item']);
		$this->assertSame(
			[['kind' => 'object', 'item' => 'u-1', 'status' => 'loaded'], ['kind' => 'object', 'item' => 'u-2', 'status' => 'skipped']],
			self::rowsOf($rows, 'object')
		);
	}

	public function testTheFilesAreWrittenToTheirObjectsAndAFailedFileIsNamed(): void {
		$rows = $this->loader()->load($this->set());

		$this->assertCount(1, $this->written);
		$this->assertSame(['u-1', 7, 'rapport.pdf', '%PDF-'], $this->written[0]);
		$files = self::rowsOf($rows, 'file');
		$this->assertSame('loaded', $files[0]['status']);
		$this->assertSame(['kind' => 'file', 'item' => 'u-1/broken.pdf', 'status' => 'failed', 'error' => 'disk full'], $files[1]);
	}

	public function testConfigurationThisInstanceAlreadySetsIsKept(): void {
		$rows = $this->loader()->load($this->set());

		$this->assertSame(['pageSize' => 50], $this->config);
		$config = self::rowsOf($rows, 'configuration');
		$this->assertSame('loaded', $config[0]['status']);
		$this->assertSame('skipped', $config[1]['status']);
	}

	public function testEveryExcludedSecretIsAskedForAgain(): void {
		$rows = $this->loader()->load($this->set());

		$this->assertSame([['kind' => 'secret', 'item' => 'configuration.apiToken', 'status' => 'needs-secret']], self::rowsOf($rows, 'secret'));
	}

	public function testAFailedRegisterIsReportedAndTheRestStillLoads(): void {
		$rows = $this->loader(static fn (): array => throw new RuntimeException('schema clash'))->load($this->set());

		$this->assertSame([['kind' => 'register', 'item' => 'school', 'status' => 'failed', 'error' => 'schema clash']], self::rowsOf($rows, 'register'));
		$this->assertSame([], self::rowsOf($rows, 'object'));
		$this->assertCount(2, self::rowsOf($rows, 'configuration'));
	}

	public function testDataThatIsNotAnInstanceSetIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->loader()->load(['format' => 'something-else', 'version' => 1]);
	}

	public function testAnotherVersionIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('version 2');
		$this->loader()->load(['format' => InstanceSetSerialiser::FORMAT, 'version' => 2]);
	}

	public function testProgressIsReportedAfterEachRegister(): void {
		$seen = [];
		$this->loader()->load($this->set(), static function (array $rows) use (&$seen): void {
			$seen[] = count($rows);
		});

		$this->assertSame([6], $seen);
	}

	/**
	 * An object without a slug, which the configuration import leaves alone, is saved by its uuid; a failed save is named.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function testAnObjectWithoutASlugIsSavedByItsUuid(): void {
		$set = [
			'format' => InstanceSetSerialiser::FORMAT,
			'version' => 1,
			'registers' => [
				'school' => [
					'components' => [
						'objects' => [
							['@self' => ['id' => 'u-2', 'schema' => 'leerling', 'slug' => null], 'id' => 'u-2', 'naam' => 'Sanne'],
							['@self' => ['id' => 'u-3', 'schema' => 'leerling'], 'naam' => 'Kapot'],
						],
					],
				],
			],
		];
		$saved   = [];
		$objects = $this->createMock(\OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface::class);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, $options, bool $_rbac, bool $_multitenancy) use (&$saved): ObjectEntity {
				if ($options->uuid === 'u-3') {
					throw new RuntimeException('invalid');
				}

				$saved[] = [$object, $options->uuid, $options->target->register, $_rbac, $_multitenancy];
				return new ObjectEntity();
			}
		);

		$rows = $this->loader(objects: $objects)->load(set: $set);

		$this->assertSame([[['naam' => 'Sanne'], 'u-2', 7, false, false]], $saved);
		$this->assertContains(['kind' => 'object', 'item' => 'u-2', 'status' => 'loaded'], $rows);
		$this->assertContains(['kind' => 'object', 'item' => 'u-3', 'status' => 'failed', 'error' => 'invalid'], $rows);
	}

	public function testAnObjectWithoutAnIdIsAFailedRowAndTheOthersStillLoad(): void {
		$set = $this->set();
		$set['registers']['school']['components']['objects'][] = ['@self' => [], 'naam' => 'Zonder id'];

		$rows = $this->loader()->load($set);

		$this->assertContains(['kind' => 'object', 'item' => '', 'status' => 'failed', 'error' => 'The object carries no id.'], $rows);
		$this->assertContains(['kind' => 'object', 'item' => 'u-1', 'status' => 'loaded'], $rows);
	}

	public function testAnUnreadableFileEntryAndAFailingConfigurationKeyAreFailedRows(): void {
		$set = $this->set();
		$set['files']['school']['u-1'] = [['name' => '', 'content' => base64_encode('x')], ['name' => 'a.pdf', 'content' => '%%%']];
		$set['configuration'] = ['pageSize' => 50, 'broken' => new \stdClass()];

		$rows = $this->loader()->load($set);

		$this->assertSame([], $this->written);
		$this->assertSame(
			[
				['kind' => 'file', 'item' => 'u-1/', 'status' => 'failed', 'error' => 'The file entry is unreadable.'],
				['kind' => 'file', 'item' => 'u-1/a.pdf', 'status' => 'failed', 'error' => 'The file entry is unreadable.'],
			],
			self::rowsOf($rows, 'file')
		);
		$config = self::rowsOf($rows, 'configuration');
		$this->assertSame('loaded', $config[0]['status']);
		$this->assertSame('failed', $config[1]['status']);
		$this->assertSame('broken', $config[1]['item']);
	}

	public function testEachRegisterIsTrackedOnAConfigurationOfItsOwn(): void {
		$tracked        = [];
		$transfer       = $this->createMock(ConfigurationTransferInterface::class);
		$transfer->method('importFromJson')->willReturn(['registers' => [], 'schemas' => [], 'objects' => []]);
		$configurations = $this->createMock(ConfigurationMapperInterface::class);
		$configurations->method('createFromArray')->willReturnCallback(
			static function (array $data) use (&$tracked): Configuration {
				$tracked[] = $data;
				return new Configuration();
			}
		);
		$loader = new InstanceSetLoader(new InstanceSetConfigurationPorts($transfer, $configurations), $this->createMock(ObjectFileCarrierInterface::class), $this->createMock(IAppConfig::class));

		$loader->load(['format' => InstanceSetSerialiser::FORMAT, 'version' => InstanceSetSerialiser::VERSION, 'registers' => ['school' => ['info' => ['version' => '2.1.0']]]]);

		$this->assertSame(
			[[
				'title' => 'Instance set: school', 'description' => 'Loaded from an instance set.', 'version' => '2.1.0', 'sourceType' => 'store',
				'app' => 'openregister', 'registers' => [], 'schemas' => [], 'objects' => [],
			]],
			$tracked
		);
	}
}
