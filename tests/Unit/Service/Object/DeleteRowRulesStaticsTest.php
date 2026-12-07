<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\AppendOnlyException;
use OCA\OpenRegister\Service\Object\DeleteRowRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Two fixed answers of a delete: whether a record was already transferred
 * (it is the e-depot's now), and the 405 an append-only schema gives.
 *
 * @spec openspec/specs/retention-management/spec.md
 */
#[CoversClass(DeleteRowRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\AppendOnlyException::class)]
final class DeleteRowRulesStaticsTest extends TestCase {

	private static function object(?array $retention): ObjectEntity {
		$object = new ObjectEntity();
		$object->setRetention($retention);
		return $object;
	}//end object()

	/**
	 * @return array<string, array{0: array<string, mixed>|null, 1: bool}>
	 */
	public static function retentions(): array {
		return [
			'transferred' => [['archiefstatus' => 'transferred'], true],
			'overgebracht' => [['archiefstatus' => 'overgebracht'], true],
			'still to transfer' => [['archiefstatus' => 'nog_te_archiveren'], false],
			'archived but kept' => [['archiefstatus' => 'gearchiveerd'], false],
			'upper case is not an alias' => [['archiefstatus' => 'Overgebracht'], false],
			'no status' => [['archiefnominatie' => 'blijvend_bewaren'], false],
			'empty retention' => [[], false],
			'no retention' => [null, false],
		];
	}//end retentions()

	/**
	 * @param array<string, mixed>|null $retention   The object's retention block.
	 * @param bool                      $transferred Whether it counts as transferred.
	 *
	 * @return void
	 */
	#[DataProvider('retentions')]
	public function testOnlyATransferredStatusCounts(?array $retention, bool $transferred): void {
		$this->assertSame($transferred, DeleteRowRules::isTransferred(object: self::object($retention)));
	}//end testOnlyATransferredStatusCounts()

	public function testAnAppendOnlyRefusalNamesTheSchemaBySlugAndTheDelete(): void {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setSlug('besluiten');

		$refusal = DeleteRowRules::appendOnlyRefusal(schema: $schema);

		$this->assertInstanceOf(AppendOnlyException::class, $refusal);
		$this->assertSame(['besluiten', 'delete', 405], [$refusal->getSchemaIdentifier(), $refusal->getOperation(), $refusal->getCode()]);
	}//end testAnAppendOnlyRefusalNamesTheSchemaBySlugAndTheDelete()

	public function testWithoutASlugTheSchemaIdIsNamed(): void {
		$schema = new Schema();
		$schema->setId(7);

		$this->assertSame('7', DeleteRowRules::appendOnlyRefusal(schema: $schema)->getSchemaIdentifier());
	}//end testWithoutASlugTheSchemaIdIsNamed()
}//end class
