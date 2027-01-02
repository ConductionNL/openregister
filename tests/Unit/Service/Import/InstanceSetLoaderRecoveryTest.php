<?php

/**
 * InstanceSetLoader when the import result is thin: a register found by slug
 * instead of listed, refused schemas, objects the loader leaves to the
 * import, unreadable file entries and configuration of every type.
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
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-instance-serialises-and-loads-without-secrets-req-ipc-005
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectFileCarrierInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ConfigurationTransferInterface;
use OCA\OpenRegister\Service\Import\InstanceSetConfigurationPorts;
use OCA\OpenRegister\Service\Import\InstanceSetLoader;
use OCA\OpenRegister\Service\Import\InstanceSetUnlistedObjects;
use OCA\OpenRegister\Service\Import\InstanceSetSerialiser;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Recovery paths of the instance set loader.
 */
#[CoversClass(\OCA\OpenRegister\Service\Import\InstanceSetLoader::class)]
#[UsesClass(InstanceSetConfigurationPorts::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\ExportedObjectUuid::class)]
#[UsesClass(\OCA\OpenRegister\Db\Configuration::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\StoredEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\LockTerms::class)]
#[UsesClass(\OCA\OpenRegister\Db\SoftDeletion::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\InstanceSetUnlistedObjects::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class InstanceSetLoaderRecoveryTest extends TestCase {

	/**
	 * A loader whose import lists no register, with the given register finder.
	 *
	 * @param RegisterMapperInterface|null   $registers The register finder.
	 * @param ObjectOperationsInterface|null $objects   The object saver.
	 * @param IAppConfig|null                $appConfig The app config.
	 *
	 * @return InstanceSetLoader The loader.
	 */
	private function loader(?RegisterMapperInterface $registers, ?ObjectOperationsInterface $objects, ?IAppConfig $appConfig=null): InstanceSetLoader {
		$transfer = $this->createMock(ConfigurationTransferInterface::class);
		$transfer->method('importFromJson')->willReturnCallback(
			static function (): array {
				$schema = new Schema();
				$schema->setId(11);
				$schema->setSlug('leerling');
				return [
					'registers' => [],
					'schemas'   => [$schema],
					'objects'   => [],
					'failed'    => ['schemas' => [['key' => 'docent', 'error' => 'bad property']]],
				];
			}
		);
		$configurations = $this->createMock(ConfigurationMapperInterface::class);
		$configurations->method('createFromArray')->willReturn(new Configuration());

		return new InstanceSetLoader(new InstanceSetConfigurationPorts($transfer, $configurations), $this->createMock(ObjectFileCarrierInterface::class), ($appConfig ?? $this->createMock(IAppConfig::class)), new InstanceSetUnlistedObjects($objects, $registers));
	}//end loader()

	/**
	 * A set with one register of three objects.
	 *
	 * @return array<string, mixed> The set.
	 */
	private function set(): array {
		return [
			'format'    => InstanceSetSerialiser::FORMAT,
			'version'   => InstanceSetSerialiser::VERSION,
			'registers' => [
				'school' => [
					'components' => [
						'objects' => [
							['@self' => ['id' => 'u-1', 'schema' => 'leerling'], 'naam' => 'Anna'],
							['@self' => ['id' => 'u-2', 'schema' => 'leerling', 'slug' => 'bram'], 'naam' => 'Bram'],
							['@self' => ['id' => 'u-3', 'schema' => 'onbekend'], 'naam' => 'Cas'],
						],
					],
				],
			],
		];
	}//end set()

	/**
	 * Rows of one kind.
	 *
	 * @param list<array<string, mixed>> $rows The rows.
	 * @param string                     $kind The kind.
	 *
	 * @return list<array<string, mixed>> The rows of that kind.
	 */
	private static function rowsOf(array $rows, string $kind): array {
		return array_values(array_filter($rows, static fn (array $row): bool => $row['kind'] === $kind));
	}//end rowsOf()

	/**
	 * A register the import does not list is found by its slug; only slugless objects of a known schema are saved.
	 *
	 * @return void
	 */
	public function testARegisterFoundBySlugTakesTheSlugLessObjects(): void {
		$register = new Register();
		$register->setId(9);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->expects($this->once())->method('find')->with('school', false, false)->willReturn($register);

		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('saveObject')->with(
			['naam' => 'Anna'],
			$this->callback(static fn (ObjectSaveOptions $o): bool => $o->uuid === 'u-1' && $o->target->register === 9 && $o->target->schema === 11)
		);

		$rows = $this->loader(registers: $registers, objects: $objects)->load($this->set());

		$this->assertSame(
			[
				['kind' => 'schema', 'item' => 'leerling', 'status' => 'loaded'],
				['kind' => 'schema', 'item' => 'docent', 'status' => 'failed', 'error' => 'bad property'],
			],
			self::rowsOf($rows, 'schema')
		);
		$this->assertSame(['loaded', 'skipped', 'skipped'], array_column(self::rowsOf($rows, 'object'), 'status'));
	}//end testARegisterFoundBySlugTakesTheSlugLessObjects()

	/**
	 * A register that cannot be found, or no finder at all, saves nothing.
	 *
	 * @return void
	 */
	public function testAnUnfindableRegisterSavesNothing(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willThrowException(new RuntimeException('no such register'));
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->never())->method('saveObject');

		$rows = $this->loader(registers: $registers, objects: $objects)->load($this->set());
		$this->assertSame(['skipped', 'skipped', 'skipped'], array_column(self::rowsOf($rows, 'object'), 'status'));

		$rows = $this->loader(registers: null, objects: $objects)->load($this->set());
		$this->assertSame(['skipped', 'skipped', 'skipped'], array_column(self::rowsOf($rows, 'object'), 'status'));
	}//end testAnUnfindableRegisterSavesNothing()

	/**
	 * A file entry without a name or with content that is not base64 is a failed row.
	 *
	 * @return void
	 */
	public function testAnUnreadableFileEntryIsAFailedRow(): void {
		$set          = $this->set();
		$set['files'] = ['school' => ['u-1' => [['name' => '', 'content' => base64_encode('x')], ['name' => 'a.txt', 'content' => '!!not base64!!']]]];

		$rows = $this->loader(registers: null, objects: null)->load($set);

		$this->assertSame(
			[
				['kind' => 'file', 'item' => 'u-1/', 'status' => 'failed', 'error' => 'The file entry is unreadable.'],
				['kind' => 'file', 'item' => 'u-1/a.txt', 'status' => 'failed', 'error' => 'The file entry is unreadable.'],
			],
			self::rowsOf($rows, 'file')
		);
	}//end testAnUnreadableFileEntryIsAFailedRow()

	/**
	 * Each value type goes to its own setter; a setter that throws is a failed row.
	 *
	 * @return void
	 */
	public function testConfigurationUsesTheSetterForItsType(): void {
		$stored    = [];
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('hasKey')->willReturn(false);
		$appConfig->method('setValueBool')->willReturnCallback(static function (string $app, string $key, bool $value) use (&$stored): bool {
			$stored[$key] = ['bool', $value];
			return true;
		});
		$appConfig->method('setValueFloat')->willReturnCallback(static function (string $app, string $key, float $value) use (&$stored): bool {
			$stored[$key] = ['float', $value];
			return true;
		});
		$appConfig->method('setValueArray')->willReturnCallback(static function (string $app, string $key, array $value) use (&$stored): bool {
			$stored[$key] = ['array', $value];
			return true;
		});
		$appConfig->method('setValueString')->willThrowException(new RuntimeException('read-only key'));

		$set                  = $this->set();
		$set['configuration'] = ['enabled' => true, 'ratio' => 0.5, 'hosts' => ['a'], 'name' => 'x'];

		$rows = $this->loader(registers: null, objects: null, appConfig: $appConfig)->load($set);

		$this->assertSame(['enabled' => ['bool', true], 'ratio' => ['float', 0.5], 'hosts' => ['array', ['a']]], $stored);
		$this->assertSame(
			['kind' => 'configuration', 'item' => 'name', 'status' => 'failed', 'error' => 'read-only key'],
			self::rowsOf($rows, 'configuration')[3]
		);
	}//end testConfigurationUsesTheSetterForItsType()
}//end class
