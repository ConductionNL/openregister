<?php

/**
 * Unit tests for DerivedToolVerbs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/ai-mcp/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\BuiltIn;

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Mcp\BuiltIn\DerivedToolCall;
use OCA\OpenRegister\Mcp\BuiltIn\DerivedToolVerbs;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Support\RealObjectEntity;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The five verbs of a schema-derived tool run against the object facade.
 *
 */
#[CoversClass(\OCA\OpenRegister\Mcp\BuiltIn\DerivedToolVerbs::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\BuiltIn\DerivedToolCall::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaHydrateInput::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Mcp\BuiltIn\DerivedSearchPage::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Mcp\BuiltIn\DerivedToolArguments::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Mcp\BuiltIn\DerivedToolResults::class)]
class DerivedToolVerbsTest extends TestCase {

	/**
	 * The mocked object facade.
	 *
	 * @var ObjectService&MockObject
	 */
	private $objectService;

	/**
	 * The class under test.
	 *
	 * @var DerivedToolVerbs
	 */
	private DerivedToolVerbs $verbs;

	/**
	 * Build the verbs over a mocked object facade.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objectService = $this->createMock(ObjectService::class);
		$this->verbs = new DerivedToolVerbs(objectService: $this->objectService);
	}//end setUp()

	/**
	 * A schema whose search verb declares the given filters.
	 *
	 * @param mixed $filters The declared filters, or anything else to test a malformed block.
	 *
	 * @return Schema The schema.
	 */
	private function schema(mixed $filters = ['status']): Schema {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setSlug('lead');
		$schema->setConfiguration(['x-openregister-mcp' => ['enabled' => true, 'tools' => ['search' => ['filters' => $filters]]]]);

		return $schema;
	}//end schema()

	/**
	 * A register with id 3.
	 *
	 * @return Register The register.
	 */
	private function register(): Register {
		$register = new Register();
		$register->setId(3);

		return $register;
	}//end register()

	/**
	 * A call on the lead schema with the given arguments.
	 *
	 * @param string               $verb      The verb.
	 * @param array<string, mixed> $arguments The tool arguments.
	 * @param Schema|null          $schema    The schema; the default lead schema when null.
	 *
	 * @return DerivedToolCall The call.
	 */
	private function call(string $verb, array $arguments, ?Schema $schema = null): DerivedToolCall {
		return new DerivedToolCall(schema: ($schema ?? $this->schema()), register: $this->register(), arguments: $arguments, verb: $verb);
	}//end call()

	/**
	 * A stored object with the given data.
	 *
	 * @param array<string, mixed> $data The object data.
	 *
	 * @return ObjectEntity The object.
	 */
	private function object(array $data): ObjectEntity {
		return RealObjectEntity::fromSerialised($data);
	}//end object()

	/**
	 * Search anchors the schema and register, filters on declared names only and reports paging.
	 *
	 * @return void
	 */
	public function testSearchFiltersOnDeclaredNamesAndReportsPaging(): void {
		$this->objectService->expects($this->once())->method('setRegister');
		$this->objectService->expects($this->once())->method('setSchema');
		$this->objectService->expects($this->once())
			->method('findAll')
			->with($this->callback(fn (array $config): bool => ($config['filters'] ?? null) === ['status' => 'open']))
			->willReturn([$this->object(['id' => 'a']), $this->object(['id' => 'b'])]);
		$this->objectService->expects($this->once())
			->method('count')
			->with(['filters' => ['status' => 'open']])
			->willReturn(5);

		$result = $this->verbs->run(call: $this->call('search', ['filters' => ['status' => 'open'], 'pageSize' => 2]));

		$this->assertCount(2, $result['results']);
		$this->assertSame(1, $result['page']);
		$this->assertSame(2, $result['pageSize']);
		$this->assertSame(5, $result['total']);
		$this->assertTrue($result['hasMore']);
	}//end testSearchFiltersOnDeclaredNamesAndReportsPaging()

	/**
	 * Search refuses a filter the schema does not declare.
	 *
	 * @return void
	 */
	public function testSearchRefusesAnUndeclaredFilter(): void {
		$this->objectService->expects($this->never())->method('findAll');

		$this->expectException(InvalidArgumentException::class);
		$this->verbs->run(call: $this->call('search', ['filters' => ['assignee' => 'me']]));
	}//end testSearchRefusesAnUndeclaredFilter()

	/**
	 * A malformed filter list declares nothing, so every filter is refused.
	 *
	 * @return void
	 */
	public function testSearchWithAMalformedFilterListDeclaresNone(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->verbs->run(call: $this->call('search', ['filters' => ['status' => 'open']], $this->schema('status')));
	}//end testSearchWithAMalformedFilterListDeclaresNone()

	/**
	 * Get reads one object by id and returns it serialised.
	 *
	 * @return void
	 */
	public function testGetReturnsTheSerialisedObject(): void {
		$this->objectService->expects($this->once())
			->method('find')
			->with('uuid-1', $this->anything())
			->willReturn($this->object(['id' => 'uuid-1', 'name' => 'Lead']));

		$result = $this->verbs->run(call: $this->call('get', ['id' => 'uuid-1']));

		$this->assertSame($this->object(['id' => 'uuid-1', 'name' => 'Lead'])->jsonSerialize(), $result);
	}//end testGetReturnsTheSerialisedObject()

	/**
	 * Get without an id is refused before any read.
	 *
	 * @return void
	 */
	public function testGetRequiresAnId(): void {
		$this->objectService->expects($this->never())->method('find');

		$this->expectException(InvalidArgumentException::class);
		$this->verbs->run(call: $this->call('get', []));
	}//end testGetRequiresAnId()

	/**
	 * Create saves the arguments as the new object on the call's schema and register.
	 *
	 * @return void
	 */
	public function testCreateSavesTheArgumentsOnTheTarget(): void {
		$captured = null;
		$this->objectService->expects($this->once())
			->method('saveObject')
			->willReturnCallback(function (array|ObjectEntity $object, ObjectSaveOptions $options) use (&$captured): ObjectEntity {
				$captured = [$object, $options->target->schema->getId(), $options->target->register->getId(), $options->uuid];
				return $this->object(['id' => 'new', 'name' => 'X']);
			});

		$result = $this->verbs->run(call: $this->call('create', ['name' => 'X']));

		$this->assertSame([['name' => 'X'], 7, 3, null], $captured);
		$this->assertSame($this->object(['id' => 'new', 'name' => 'X'])->jsonSerialize(), $result);
	}//end testCreateSavesTheArgumentsOnTheTarget()

	/**
	 * Update merges the given properties over the stored object and saves under the id.
	 *
	 * @return void
	 */
	public function testUpdateMergesOverTheStoredObject(): void {
		$this->objectService->expects($this->once())
			->method('findSilent')
			->with('uuid-2', $this->anything())
			->willReturn($this->object(['name' => 'Old', 'status' => 'open']));

		$captured = null;
		$this->objectService->expects($this->once())
			->method('saveObject')
			->willReturnCallback(function (array|ObjectEntity $object, ObjectSaveOptions $options) use (&$captured): ObjectEntity {
				$captured = [$object, $options->uuid];
				return $this->object(['id' => 'uuid-2', 'name' => 'New', 'status' => 'open']);
			});

		$this->verbs->run(call: $this->call('update', ['id' => 'uuid-2', 'name' => 'New']));

		$this->assertSame('New', $captured[0]['name']);
		$this->assertSame('open', $captured[0]['status']);
		$this->assertSame('uuid-2', $captured[1]);
	}//end testUpdateMergesOverTheStoredObject()

	/**
	 * Delete removes the object under its id and confirms it.
	 *
	 * @return void
	 */
	public function testDeleteRemovesTheObjectAndConfirms(): void {
		$captured = null;
		$this->objectService->expects($this->once())
			->method('deleteObject')
			->willReturnCallback(function (ObjectDeletion $deletion) use (&$captured): bool {
				$captured = [$deletion->uuid, $deletion->target->schema->getId(), $deletion->target->register->getId()];
				return true;
			});

		$result = $this->verbs->run(call: $this->call('delete', ['id' => 'uuid-3']));

		$this->assertSame(['uuid-3', 7, 3], $captured);
		$this->assertSame(['deleted' => true, 'id' => 'uuid-3'], $result);
	}//end testDeleteRemovesTheObjectAndConfirms()

	/**
	 * An unknown verb is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownVerbIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Unknown verb: patch');
		$this->verbs->run(call: $this->call('patch', ['id' => 'x']));
	}//end testAnUnknownVerbIsRefused()
}//end class
