<?php

/**
 * ObjectCopyRelationRows: which of the source's relation rows the copy carries, and the row it gets.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\ObjectRelation;
use OCA\OpenRegister\Db\ObjectRelationMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Object\CopyObject;
use OCA\OpenRegister\Service\Object\ObjectCopyLinks;
use OCA\OpenRegister\Service\Object\ObjectCopyRelationRows;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Object\ObjectCopyRelationRows
 * @uses   \OCA\OpenRegister\Service\Object\ObjectCopyLinks
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses   \OCA\OpenRegister\Db\ObjectRelation
 * @uses   \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class ObjectCopyRelationRowsTest extends TestCase {

	/**
	 * A relation row of the source.
	 *
	 * @param string $uuid   The row's uuid.
	 * @param string $origin The row's origin.
	 * @param string $kind   The row's kind.
	 *
	 * @return ObjectRelation
	 */
	private function row(string $uuid, string $origin=ObjectRelation::ORIGIN_MANUAL, string $kind=ObjectRelation::KIND_OBJECT): ObjectRelation {
		$row = new ObjectRelation();
		$row->setUuid($uuid);
		$row->setOrigin($origin);
		$row->setKind($kind);
		$row->setTargetUuid('target-'.$uuid);
		$row->setTargetTitle('Title '.$uuid);
		$row->setLabel('relates to');
		return $row;
	}//end row()

	/**
	 * The source and copy pair over the given object service.
	 *
	 * @param ObjectOperationsInterface $objects The object service.
	 *
	 * @return ObjectCopyLinks
	 */
	private function pair(ObjectOperationsInterface $objects): ObjectCopyLinks {
		$source = new ObjectEntity();
		$source->setUuid('source-uuid');
		$copy = new ObjectEntity();
		$copy->setUuid('copy-uuid');
		$copy->setRegister('4');
		$copy->setSchema('not-a-number');
		return new ObjectCopyLinks(source: $source, copy: $copy, objects: $objects);
	}//end pair()

	/**
	 * A manual link to a readable object is copied onto the copy; split, derive and prose rows are refused.
	 *
	 * @return void
	 */
	public function testAReadableManualRowIsCopiedAndOriginRowsAreRefused(): void {
		$relations = $this->createMock(ObjectRelationMapperInterface::class);
		$relations->expects($this->once())->method('findBySource')->with('source-uuid')->willReturn(
			[
				$this->row(uuid: 'manual'),
				$this->row(uuid: 'split', origin: ObjectRelation::ORIGIN_SPLIT),
				$this->row(uuid: 'prose', origin: ObjectRelation::ORIGIN_PROSE),
			]
		);
		$created = [];
		$relations->method('createFromArray')->willReturnCallback(
			function (array $data) use (&$created): ObjectRelation {
				$created[] = $data;
				return new ObjectRelation();
			}
		);
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn(new ObjectEntity());

		$outcomes = (new ObjectCopyRelationRows(relations: $relations))->rows(pair: $this->pair(objects: $objects));

		$this->assertSame(
			[
				['id' => 'manual', 'title' => 'Title manual', 'outcome' => CopyObject::COPIED, 'reason' => null],
				['id' => 'split', 'title' => 'Title split', 'outcome' => CopyObject::SKIPPED, 'reason' => 'It records where the source came from, which is not true of the copy.'],
				['id' => 'prose', 'title' => 'Title prose', 'outcome' => CopyObject::SKIPPED, 'reason' => 'It belongs to a text on the source.'],
			],
			$outcomes
		);
		$this->assertCount(1, $created);
		$this->assertSame('copy-uuid', $created[0]['sourceUuid']);
		$this->assertSame(4, $created[0]['sourceRegister']);
		$this->assertNull($created[0]['sourceSchema'], 'a schema that is not numeric is stored as null');
		$this->assertSame('target-manual', $created[0]['targetUuid']);
		$this->assertSame('relates to', $created[0]['label']);
		$this->assertSame(ObjectRelation::ORIGIN_MANUAL, $created[0]['origin']);
	}//end testAReadableManualRowIsCopiedAndOriginRowsAreRefused()

	/**
	 * A link to an object the caller may not read is skipped; an external link is copied without a read.
	 *
	 * @return void
	 */
	public function testAnUnreadableTargetIsSkippedAndAnExternalLinkIsCopied(): void {
		$relations = $this->createMock(ObjectRelationMapperInterface::class);
		$relations->method('findBySource')->willReturn(
			[
				$this->row(uuid: 'hidden'),
				$this->row(uuid: 'web', kind: ObjectRelation::KIND_EXTERNAL),
			]
		);
		$relations->expects($this->once())->method('createFromArray')->willReturn(new ObjectRelation());
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('find')->with('target-hidden')->willThrowException(new RuntimeException('not yours'));

		$outcomes = (new ObjectCopyRelationRows(relations: $relations))->rows(pair: $this->pair(objects: $objects));

		$this->assertSame(CopyObject::SKIPPED, $outcomes[0]['outcome']);
		$this->assertSame('You may not read the linked object.', $outcomes[0]['reason']);
		$this->assertSame(CopyObject::COPIED, $outcomes[1]['outcome']);
	}//end testAnUnreadableTargetIsSkippedAndAnExternalLinkIsCopied()
}//end class
