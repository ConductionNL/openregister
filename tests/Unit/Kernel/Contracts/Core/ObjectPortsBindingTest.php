<?php

/**
 * The Core object ports (reader, writer, tables, drafts, destruction, rendering, deferral).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\DbRegistrar;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ListenerDeferralInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDestructionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDraftsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectRenderingInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTablesInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Deferral\DeferralOptions;
use OCA\OpenRegister\Service\Deferral\ListenerDeferralInterface as ServiceDeferralInterface;
use OCA\OpenRegister\Service\Deferral\ListenerDeferralService;
use OCA\OpenRegister\Service\Deletion\DestructionServices;
use OCA\OpenRegister\Service\Object\DraftFinder;
use OCA\OpenRegister\Service\Object\ObjectWrites;
use OCA\OpenRegister\Service\Object\RenderObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each port is implemented by one Core class and bound to it, and the port constants
 * are literals equal to the values the concrete classes had.
 */
final class ObjectPortsBindingTest extends TestCase {

	/**
	 * Port => the one class that implements it, and the map that binds it.
	 *
	 * @return array<string, array{0: class-string, 1: class-string, 2: array<string, string>}>
	 */
	public static function ports(): array {
		return [
			'reader'      => [ObjectReaderInterface::class, MagicMapper::class, DbRegistrar::bindings()],
			'tables'      => [ObjectTablesInterface::class, MagicMapper::class, DbRegistrar::bindings()],
			'writer'      => [ObjectWriterInterface::class, ObjectWrites::class, CoreServiceBindings::bindings()],
			'drafts'      => [ObjectDraftsInterface::class, DraftFinder::class, CoreServiceBindings::bindings()],
			'destruction' => [ObjectDestructionInterface::class, DestructionServices::class, CoreServiceBindings::bindings()],
			'rendering'   => [ObjectRenderingInterface::class, RenderObject::class, CoreServiceBindings::bindings()],
			'deferral'    => [ListenerDeferralInterface::class, ListenerDeferralService::class, CoreServiceBindings::bindings()],
		];
	}

	#[DataProvider('ports')]
	public function testThePortIsImplementedAndBoundToItsCoreClass(string $port, string $class, array $bindings): void {
		$this->assertTrue(is_subclass_of($class, $port), $class . ' implements ' . $port);
		$this->assertSame($class, $bindings[$port] ?? null);
	}

	public function testTheDeferralPortIsTheSameSharedInstanceAsTheServiceInterface(): void {
		$this->assertSame(CoreServiceBindings::bindings()[ServiceDeferralInterface::class], CoreServiceBindings::bindings()[ListenerDeferralInterface::class]);
		$this->assertTrue(is_subclass_of(ServiceDeferralInterface::class, ListenerDeferralInterface::class));
	}

	public function testTheTablePrefixIsTheLiteralTheMapperUsedAndStillReadsThroughItsInterface(): void {
		$this->assertSame('openregister_table_', ObjectTablesInterface::TABLE_PREFIX);
		$this->assertSame(ObjectTablesInterface::TABLE_PREFIX, MagicMapperInterface::TABLE_PREFIX);
		$this->assertSame(ObjectTablesInterface::TABLE_PREFIX, MagicMapper::TABLE_PREFIX);
	}

	public function testTheMetadataCopiesAreTheLiteralRenderObjectDeclared(): void {
		$expected = [
			'objectNameField'        => 'name',
			'objectDescriptionField' => 'description',
			'objectSummaryField'     => 'summary',
			'objectImageField'       => 'image',
		];

		$this->assertSame($expected, ObjectRenderingInterface::METADATA_COPIES);
		$this->assertSame($expected, RenderObject::METADATA_COPIES);
	}

	public function testTheDefaultChunkSizeIsTheLiteralTheDeferralInterfaceDeclared(): void {
		$this->assertSame(100, ListenerDeferralInterface::DEFAULT_CHUNK_SIZE);
		$this->assertSame(100, ServiceDeferralInterface::DEFAULT_CHUNK_SIZE);
		$this->assertSame(100, ListenerDeferralService::DEFAULT_CHUNK_SIZE);
		$this->assertSame(100, (new DeferralOptions())->chunkSize);
	}
}
