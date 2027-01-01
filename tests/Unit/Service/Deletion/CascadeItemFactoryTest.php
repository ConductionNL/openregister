<?php

/**
 * Unit tests for CascadeItemFactory: what the caller may see and write decides how an item reads.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Deletion
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Deletion;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- fixtures named by their type.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Deletion\CascadeItemFactory;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreService;
use OCA\OpenRegister\Service\Deletion\CascadeVerdict;
use OCA\OpenRegister\Service\Deletion\DeletedObjectAuthorizerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Deletion\CascadeItemFactory::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeVerdict::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRelink::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRestoreItem::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRestoreSubject::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeVerdict::class)]
final class CascadeItemFactoryTest extends TestCase {
	private DeletedObjectAuthorizerInterface&MockObject $authorizer;
	private CascadeItemFactory $factory;

	protected function setUp(): void {
		parent::setUp();
		$this->authorizer = $this->createMock(DeletedObjectAuthorizerInterface::class);
		$this->factory    = new CascadeItemFactory(authorizer: $this->authorizer);
	}//end setUp()

	private static function entity(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('dep');
		$object->setSchema('2');
		$object->setRegister('7');

		return $object;
	}//end entity()

	private function rights(bool $read, bool $update): void {
		$this->authorizer->method('userMayActOnDeletedObject')->willReturnCallback(
			static fn (ObjectEntity $object, string $action): bool => ($action === 'read' && $read) || ($action === 'update' && $update)
		);
	}//end rights()

	public function testItemCarriesTheVerdictTheSchemaSlugAndTheReference(): void {
		$schema = new Schema();
		$schema->setSlug('person');
		$this->authorizer->method('resolveSchema')->willReturn($schema);
		$this->rights(read: true, update: true);

		$item = $this->factory->item(
			object: self::entity(),
			verdict: new CascadeVerdict(class: CascadeRestoreService::CLASS_RELINK, reason: 'still null', property: 'lead', relinkTo: 'root')
		);

		self::assertSame(CascadeRestoreService::CLASS_RELINK, $item->class);
		self::assertSame('still null', $item->reason);
		self::assertSame('dep', $item->subject->uuid);
		self::assertSame('person', $item->subject->schema);
		self::assertTrue($item->subject->visible);
		self::assertSame('lead', $item->relink->property);
		self::assertSame('root', $item->relink->relinkTo);
		self::assertSame('7', $item->relink->register);
		self::assertSame('2', $item->relink->schemaRef);
	}//end testItemCarriesTheVerdictTheSchemaSlugAndTheReference()

	public function testJudgedFallsBackToTheSchemaIdAndHidesWhatTheCallerMayNotRead(): void {
		$this->authorizer->method('resolveSchema')->willReturn(null);
		$this->rights(read: false, update: true);

		$item = $this->factory->item(object: self::entity(), verdict: new CascadeVerdict(class: CascadeRestoreService::CLASS_ALREADY, reason: 'restored since'));

		self::assertSame(CascadeRestoreService::CLASS_ALREADY, $item->class);
		self::assertSame('restored since', $item->reason);
		self::assertSame('2', $item->subject->schema);
		self::assertFalse($item->subject->visible);
		self::assertNull($item->relink->property);
	}//end testJudgedFallsBackToTheSchemaIdAndHidesWhatTheCallerMayNotRead()

	public function testDestroyedIsGoneAndNamedOnlyByTheRow(): void {
		$item = $this->factory->destroyed(uuid: 'x', schema: '5');

		self::assertSame(CascadeRestoreService::CLASS_GONE, $item->class);
		self::assertSame('destroyed', $item->reason);
		self::assertSame('x', $item->subject->uuid);
		self::assertSame('5', $item->subject->schema);
		self::assertFalse($item->subject->visible);
	}//end testDestroyedIsGoneAndNamedOnlyByTheRow()

	public function testWritableKeepsTheItemWhenTheCallerMayUpdate(): void {
		$this->rights(read: true, update: true);
		$item = $this->factory->item(object: self::entity(), verdict: new CascadeVerdict(class: CascadeRestoreService::CLASS_RESTORE, reason: 'r'));

		self::assertSame($item, $this->factory->writable(item: $item, object: self::entity()));
	}//end testWritableKeepsTheItemWhenTheCallerMayUpdate()

	public function testWritableTurnsAnItemTheCallerMayNotUpdateIntoAForbiddenOneThatHidesItsSubject(): void {
		$this->rights(read: true, update: false);
		$item = $this->factory->item(object: self::entity(), verdict: new CascadeVerdict(class: CascadeRestoreService::CLASS_RESTORE, reason: 'r'));

		$forbidden = $this->factory->writable(item: $item, object: self::entity());

		self::assertSame(CascadeRestoreService::CLASS_FORBIDDEN, $forbidden->class);
		self::assertSame('you may not update it', $forbidden->reason);
		self::assertSame('dep', $forbidden->subject->uuid);
		self::assertFalse($forbidden->subject->visible);
	}//end testWritableTurnsAnItemTheCallerMayNotUpdateIntoAForbiddenOneThatHidesItsSubject()
}//end class
