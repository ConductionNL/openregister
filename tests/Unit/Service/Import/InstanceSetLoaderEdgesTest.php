<?php

/**
 * InstanceSetLoader edges: a register known by slug, refused schemas, unreadable files and typed configuration.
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
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectFileCarrierInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\ConfigurationTransferInterface;
use OCA\OpenRegister\Service\Import\InstanceSetLoader;
use OCA\OpenRegister\Service\Import\InstanceSetSerialiser;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The branches InstanceSetLoaderTest leaves unrun (REQ-IPC-005).
 */
#[CoversClass(InstanceSetLoader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\ExportedObjectUuid::class)]
final class InstanceSetLoaderEdgesTest extends TestCase {

	/** @var list<array{int, string}> */
	private array $saves = [];

	/** @var array<string, array{string, mixed}> */
	private array $config = [];

	/**
	 * @param array<string, mixed> $result What the configuration import answers.
	 */
	private function loader(
		array $result,
		?ObjectOperationsInterface $objects=null,
		?RegisterMapperInterface $registers=null,
		?IAppConfig $appConfig=null,
		?ObjectFileCarrierInterface $files=null
	): InstanceSetLoader {
		$transfer = $this->createMock(ConfigurationTransferInterface::class);
		$transfer->method('importFromJson')->willReturn($result);
		$configurations = $this->createMock(ConfigurationMapperInterface::class);
		$configurations->method('createFromArray')->willReturn(new Configuration());

		return new InstanceSetLoader(
			$transfer,
			$configurations,
			$files ?? $this->createMock(ObjectFileCarrierInterface::class),
			$appConfig ?? $this->createMock(IAppConfig::class),
			$objects,
			$registers
		);
	}

	private function recordingObjects(): ObjectOperationsInterface {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, $options): ObjectEntity {
				$this->saves[] = [$options->target->register, (string)$options->uuid];
				return new ObjectEntity();
			}
		);

		return $objects;
	}

	/**
	 * @param array<string, mixed> $register The register export.
	 * @param array<string, mixed> $extra    More top-level keys.
	 */
	private static function set(array $register=[], array $extra=[]): array {
		return [
			'format'    => InstanceSetSerialiser::FORMAT,
			'version'   => InstanceSetSerialiser::VERSION,
			'registers' => ['school' => $register],
		] + $extra;
	}

	private static function leerling(): Schema {
		$schema = new Schema();
		$schema->setId(3);
		$schema->setSlug('leerling');
		return $schema;
	}

	private static function objectsOf(string ...$uuids): array {
		$objects = [];
		foreach ($uuids as $uuid) {
			$objects[] = ['@self' => ['id' => $uuid, 'schema' => 'leerling'], 'naam' => $uuid];
		}

		return ['components' => ['objects' => $objects]];
	}

	public function testARegisterTheImportDidNotListIsFoundBySlugWithoutRbacOrTenancy(): void {
		$register = new Register();
		$register->setId(12);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->expects($this->once())->method('find')->with('school', false, false)->willReturn($register);

		$rows = $this->loader(['schemas' => [self::leerling()]], $this->recordingObjects(), $registers)->load(self::set(self::objectsOf('u-1')));

		$this->assertSame([[12, 'u-1']], $this->saves);
		$this->assertContains(['kind' => 'object', 'item' => 'u-1', 'status' => 'loaded'], $rows);
	}

	public function testWithoutARegisterByListOrSlugNoObjectIsSavedAndTheObjectsAreSkipped(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willThrowException(new RuntimeException('not found'));

		$rows = $this->loader(['schemas' => [self::leerling()]], $this->recordingObjects(), $registers)->load(self::set(self::objectsOf('u-1')));

		$this->assertSame([], $this->saves);
		$this->assertContains(['kind' => 'object', 'item' => 'u-1', 'status' => 'skipped'], $rows);
	}

	public function testWithoutARegisterMapperAnUnlistedRegisterSavesNothing(): void {
		$rows = $this->loader(['schemas' => [self::leerling()]], $this->recordingObjects())->load(self::set(self::objectsOf('u-1')));

		$this->assertSame([], $this->saves);
		$this->assertContains(['kind' => 'object', 'item' => 'u-1', 'status' => 'skipped'], $rows);
	}

	public function testAnObjectOfASchemaTheImportDidNotWriteOrWithASlugIsLeftToTheImport(): void {
		$register = new Register();
		$register->setId(7);
		$export = ['components' => ['objects' => [
			['@self' => ['id' => 'u-1', 'schema' => 'onbekend'], 'naam' => 'Andere schema'],
			['@self' => ['id' => 'u-2', 'schema' => 'leerling', 'slug' => 'seed-2'], 'naam' => 'Met slug'],
			['@self' => ['schema' => 'leerling'], 'naam' => 'Zonder id'],
			['@self' => ['id' => 'u-4', 'schema' => 'leerling'], 'naam' => 'Gewoon'],
		]]];

		$this->loader(['registers' => [$register], 'schemas' => [self::leerling()]], $this->recordingObjects())->load(self::set($export));

		$this->assertSame([[7, 'u-4']], $this->saves);
	}

	public function testARefusedSchemaIsAFailedRowNamedBySlugElseKeyWithItsError(): void {
		$result = ['failed' => ['schemas' => [
			['slug' => 'leerling', 'key' => 'k-1', 'error' => 'invalid property'],
			['key' => 'docent'],
			[],
		]]];

		$rows = array_values(array_filter(
			$this->loader($result)->load(self::set()),
			static fn (array $row): bool => $row['kind'] === 'schema'
		));

		$this->assertSame(
			[
				['kind' => 'schema', 'item' => 'leerling', 'status' => 'failed', 'error' => 'invalid property'],
				['kind' => 'schema', 'item' => 'docent', 'status' => 'failed', 'error' => ''],
				['kind' => 'schema', 'item' => '', 'status' => 'failed', 'error' => ''],
			],
			$rows
		);
	}

	public function testAFileWithoutANameOrWithContentThatIsNotBase64IsUnreadableAndNothingIsAttached(): void {
		$files = $this->createMock(ObjectFileCarrierInterface::class);
		$files->expects($this->never())->method('attach');
		$set = self::set([], ['files' => ['school' => ['u-1' => [
			['name' => '', 'content' => base64_encode('x')],
			['name' => 'kapot.pdf', 'content' => '***'],
		]]]]);

		$rows = array_values(array_filter(
			$this->loader([], files: $files)->load($set),
			static fn (array $row): bool => $row['kind'] === 'file'
		));

		$this->assertSame(
			[
				['kind' => 'file', 'item' => 'u-1/', 'status' => 'failed', 'error' => 'The file entry is unreadable.'],
				['kind' => 'file', 'item' => 'u-1/kapot.pdf', 'status' => 'failed', 'error' => 'The file entry is unreadable.'],
			],
			$rows
		);
	}

	public function testAFileOfARegisterTheImportDidNotListIsAttachedWithoutARegister(): void {
		$attached = [];
		$files    = $this->createMock(ObjectFileCarrierInterface::class);
		$files->method('attach')->willReturnCallback(
			static function (string $uuid, ?int $registerId, string $name) use (&$attached): void {
				$attached[] = [$uuid, $registerId, $name];
			}
		);
		$set = self::set([], ['files' => ['school' => ['u-1' => [['name' => 'a.txt', 'content' => base64_encode('a')]]]]]);

		$this->loader([], files: $files)->load($set);

		$this->assertSame([['u-1', null, 'a.txt']], $attached);
	}

	public function testEachConfigurationValueIsStoredWithTheSetterForItsType(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('hasKey')->willReturn(false);
		foreach (['setValueBool' => 'bool', 'setValueInt' => 'int', 'setValueFloat' => 'float', 'setValueArray' => 'array', 'setValueString' => 'string'] as $setter => $type) {
			$appConfig->method($setter)->willReturnCallback(
				function (string $app, string $key, mixed $value) use ($type): bool {
					$this->config[$key] = [$type, $value];
					return true;
				}
			);
		}

		$rows = $this->loader([], appConfig: $appConfig)->load(self::set([], ['configuration' => [
			'enabled' => true,
			'pageSize' => 50,
			'ratio' => 0.5,
			'hosts' => ['a', 'b'],
			'name' => 'school',
			'empty' => null,
		]]));

		$this->assertSame(
			[
				'enabled'  => ['bool', true],
				'pageSize' => ['int', 50],
				'ratio'    => ['float', 0.5],
				'hosts'    => ['array', ['a', 'b']],
				'name'     => ['string', 'school'],
				'empty'    => ['string', ''],
			],
			$this->config
		);
		$this->assertCount(6, array_filter($rows, static fn (array $row): bool => $row['kind'] === 'configuration' && $row['status'] === 'loaded'));
	}

	public function testAConfigurationKeyThatCannotBeStoredIsAFailedRowAndTheNextStillLoads(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('hasKey')->willReturn(false);
		$appConfig->method('setValueString')->willReturnCallback(
			static function (string $app, string $key): bool {
				if ($key === 'locked') {
					throw new RuntimeException('Key is typed differently');
				}

				return true;
			}
		);

		$rows = array_values(array_filter(
			$this->loader([], appConfig: $appConfig)->load(self::set([], ['configuration' => ['locked' => 'x', 'open' => 'y']])),
			static fn (array $row): bool => $row['kind'] === 'configuration'
		));

		$this->assertSame(
			[
				['kind' => 'configuration', 'item' => 'locked', 'status' => 'failed', 'error' => 'Key is typed differently'],
				['kind' => 'configuration', 'item' => 'open', 'status' => 'loaded'],
			],
			$rows
		);
	}
}
