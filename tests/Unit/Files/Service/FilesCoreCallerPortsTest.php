<?php

/**
 * The Files callers of Core reach Core through its ports.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service;

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\DbRegistrar;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Files\Service\File\ObjectFileAccess;
use OCA\OpenRegister\Files\Service\NoteVersionService;
use OCA\OpenRegister\Service\Sharing\AccessLinkReaderFilters;
use OCA\OpenRegister\Files\Service\TextExtraction\TextExtractionAnalysis;
use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\ExplicitRevealMaskerInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Rbac\DepartmentMatrixCompiler;
use OCA\OpenRegister\Service\Rbac\DepartmentMatrixValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionNamedType;

#[CoversClass(\OCA\OpenRegister\Files\Service\File\ObjectFileAccess::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\FileVerbCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\DbRegistrar::class)]
final class FilesCoreCallerPortsTest extends TestCase {

	public function testTheMatrixKeysOnThePortEqualTheCoreClassConstants(): void {
		$this->assertSame(DepartmentMatrixCompiler::KEY, ObjectAccessInterface::MATRIX_KEY);
		$this->assertSame(DepartmentMatrixValidator::ROWS_FROM_KEY, ObjectAccessInterface::MATRIX_ROWS_FROM_KEY);
	}

	public function testTheAccessPortCarriesTheDeclaredBlockOfItsCoreClass(): void {
		$this->assertTrue(is_subclass_of(PermissionHandler::class, ObjectAccessInterface::class));
		$this->assertTrue(method_exists(ObjectAccessInterface::class, 'resolveDeclaredAuthorization'));
	}

	public function testCoresMapBindsTheObjectAuditPortToTheSharedMapper(): void {
		$this->assertSame(AuditTrailMapperInterface::class, DbRegistrar::bindings()[ObjectAuditRecorderInterface::class] ?? null);
		$this->assertTrue(is_subclass_of(AuditTrailMapperInterface::class, ObjectAuditRecorderInterface::class));
	}

	/**
	 * @return array<string, array{class-string, string, class-string}>
	 */
	public static function constructorPorts(): array {
		return [
			'file access'     => [ObjectFileAccess::class, 'permissionHandler', ObjectAccessInterface::class],
			'note versions'   => [NoteVersionService::class, 'auditTrail', ObjectAuditRecorderInterface::class],
			'link reader'     => [AccessLinkReaderFilters::class, 'masks', ExplicitRevealMaskerInterface::class],
			'text extraction' => [TextExtractionAnalysis::class, 'settingsService', AppSettingsInterface::class],
		];
	}

	#[DataProvider('constructorPorts')]
	public function testTheCallerTakesThePort(string $class, string $parameter, string $port): void {
		foreach ((new ReflectionMethod($class, '__construct'))->getParameters() as $param) {
			if ($param->getName() === $parameter) {
				$type = $param->getType();
				$this->assertInstanceOf(ReflectionNamedType::class, $type);
				$this->assertSame($port, $type->getName());
				return;
			}
		}

		$this->fail($class . ' has no constructor parameter $' . $parameter);
	}

	public function testAFileVerbAskedOfThePortStaysUnderTheCallersRules(): void {
		$schema = new Schema();
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);
		$access = $this->createMock(ObjectAccessInterface::class);
		$access->method('resolveAuthorization')->willReturn(['read_files' => ['editors']]);
		$access->method('resolveDeclaredAuthorization')->willReturn(null);
		$asked = null;
		$access->expects($this->once())->method('hasPermission')->willReturnCallback(
			static function (PermissionAsk $ask) use (&$asked): bool {
				$asked = $ask;
				return true;
			}
		);
		$object = new ObjectEntity();
		$object->setSchema('7');

		$files = new ObjectFileAccess($this->createMock(ObjectOperationsInterface::class), $access, $schemas);

		$this->assertTrue($files->mayChangeFiles($object, ObjectFileAccess::READ_FILES));
		$this->assertInstanceOf(PermissionAsk::class, $asked);
	}

	public function testADeclaredRowsFromMatrixPutsTheSchemaInTheFileRegime(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn(new Schema());
		$access = $this->createMock(ObjectAccessInterface::class);
		$access->method('resolveAuthorization')->willReturn([]);
		$access->method('resolveDeclaredAuthorization')->willReturn(
			[ObjectAccessInterface::MATRIX_KEY => [ObjectAccessInterface::MATRIX_ROWS_FROM_KEY => 'provider']]
		);
		// In the regime, the file verb itself is asked; refused here.
		$access->expects($this->once())->method('hasPermission')->willReturn(false);
		$object = new ObjectEntity();
		$object->setSchema('7');

		$files = new ObjectFileAccess($this->createMock(ObjectOperationsInterface::class), $access, $schemas);

		$this->assertFalse($files->mayChangeFiles($object, ObjectFileAccess::ADD_FILES));
	}

	public function testAnUnreadableDeclaredBlockRefuses(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn(new Schema());
		$access = $this->createMock(ObjectAccessInterface::class);
		$access->method('resolveAuthorization')->willReturn([]);
		$access->method('resolveDeclaredAuthorization')->willThrowException(new \RuntimeException('cascade'));
		$access->expects($this->never())->method('hasPermission');
		$object = new ObjectEntity();
		$object->setSchema('7');

		$files = new ObjectFileAccess($this->createMock(ObjectOperationsInterface::class), $access, $schemas);

		$this->assertFalse($files->mayChangeFiles($object, ObjectFileAccess::ADD_FILES));
	}
}
