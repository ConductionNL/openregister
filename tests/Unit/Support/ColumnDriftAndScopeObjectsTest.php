<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: MagicColumnDrift (columnName,
 * missing, shared, requiredNames, storedAs), MagicNullabilityChange
 * (applies, statement per platform, announcement, failureMessage) and
 * NearDuplicateScope::readableFileIds (exactly one scope, cap, readable only).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Db\MagicMapper\MagicColumnDrift;
use OCA\OpenRegister\Db\MagicMapper\MagicNullabilityChange;
use OCA\OpenRegister\Db\MagicMapper\MagicTablePlatform;
use OCA\OpenRegister\Db\MagicMapper\TableStructureSync;
use OCA\OpenRegister\Kernel\Contracts\Search\FileScopeInterface;
use OCA\OpenRegister\Search\Service\Quality\NearDuplicateScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicColumnDrift::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicNullabilityChange::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\Quality\NearDuplicateScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicColumnSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\TableStructureSync::class)]
final class ColumnDriftAndScopeObjectsTest extends TestCase {

	private function drift(): MagicColumnDrift {
		return new MagicColumnDrift(
			current: [
				'first_name' => ['type' => 'text', 'nullable' => true],
				'born'       => ['type' => 'TEXT', 'nullable' => false],
				'custom'     => ['type' => 'jsonb'],
			],
			required: [
				'firstName' => ['type' => 'string'],
				'born'      => ['type' => 'date'],
				'tags'      => ['type' => 'array', 'name' => 'custom'],
				'lastName'  => ['type' => 'string'],
			]
		);
	}//end drift()

	public function testColumnNamePrefersTheDeclaredName(): void {
		$drift = $this->drift();

		$this->assertSame('custom', $drift->columnName('tags', ['name' => 'custom']));
		$this->assertSame('first_name', $drift->columnName('firstName', []));
		$this->assertSame('a_b_c', $drift->columnName('a--B c__', []));
		$this->assertSame('7', $drift->columnName(7, []));
	}//end testColumnNamePrefersTheDeclaredName()

	public function testMissingSharedAndRequiredNames(): void {
		$drift = $this->drift();

		$this->assertSame(['lastName' => ['type' => 'string']], $drift->missing());
		$this->assertSame(
			[
				['first_name', ['type' => 'string']],
				['born', ['type' => 'date']],
				['custom', ['type' => 'array', 'name' => 'custom']],
			],
			$drift->shared()
		);
		$this->assertSame(['first_name' => true, 'born' => true, 'custom' => true, 'last_name' => true], $drift->requiredNames());
	}//end testMissingSharedAndRequiredNames()

	public function testStoredAsMatchesDeclaredTypeAndLowercasedLiveType(): void {
		$drift = $this->drift();

		$this->assertSame(['born'], $drift->storedAs('date', ['text', 'varchar']));
		$this->assertSame([], $drift->storedAs('date', ['timestamp']));
		$this->assertSame(['first_name'], $drift->storedAs('string', ['text']));
	}//end testStoredAsMatchesDeclaredTypeAndLowercasedLiveType()

	private function sync(bool $postgres): TableStructureSync {
		return new TableStructureSync(
			tableName: 'or_1_2',
			fullTableName: 'oc_or_1_2',
			columns: new MagicColumnDrift(current: ['req' => ['nullable' => true], 'opt' => ['nullable' => false]], required: []),
			platform: new MagicTablePlatform(isPostgres: $postgres)
		);
	}//end sync()

	public function testAppliesOnlyWhenDeclarationAndTableDisagree(): void {
		$toNotNull  = new MagicNullabilityChange(sync: $this->sync(true), nullable: false);
		$toNullable = new MagicNullabilityChange(sync: $this->sync(true), nullable: true);

		$this->assertTrue($toNotNull->applies('req', ['nullable' => false]));
		$this->assertFalse($toNotNull->applies('req', ['nullable' => true]));
		$this->assertFalse($toNotNull->applies('opt', ['nullable' => false]));
		$this->assertTrue($toNullable->applies('opt', []));
		$this->assertFalse($toNullable->applies('req', []));
		$this->assertFalse($toNullable->applies('unknown', []));
	}//end testAppliesOnlyWhenDeclarationAndTableDisagree()

	public function testStatementPerPlatform(): void {
		$this->assertSame(
			'ALTER TABLE "oc_or_1_2" ALTER COLUMN "req" SET NOT NULL',
			(new MagicNullabilityChange(sync: $this->sync(true), nullable: false))->statement(columnName: 'req', restated: ['type' => 'TEXT'])
		);
		$this->assertSame(
			'ALTER TABLE "oc_or_1_2" ALTER COLUMN "opt" DROP NOT NULL',
			(new MagicNullabilityChange(sync: $this->sync(true), nullable: true))->statement(columnName: 'opt', restated: ['type' => 'TEXT'])
		);
		$this->assertSame(
			'ALTER TABLE `oc_or_1_2` MODIFY COLUMN `req` VARCHAR(255) NOT NULL CHECK (x)',
			(new MagicNullabilityChange(sync: $this->sync(false), nullable: false))->statement(columnName: 'req', restated: ['type' => 'VARCHAR(255)', 'check' => ' CHECK (x)'])
		);
		$this->assertSame(
			'ALTER TABLE `oc_or_1_2` MODIFY COLUMN `opt` INT NULL',
			(new MagicNullabilityChange(sync: $this->sync(false), nullable: true))->statement(columnName: 'opt', restated: ['type' => 'INT'])
		);
	}//end testStatementPerPlatform()

	public function testAnnouncementAndFailurePerDirection(): void {
		$toNotNull  = new MagicNullabilityChange(sync: $this->sync(true), nullable: false);
		$toNullable = new MagicNullabilityChange(sync: $this->sync(true), nullable: true);

		$this->assertSame('[MagicMapper] Making column NOT NULL (now required)', $toNotNull->announcement());
		$this->assertSame('[MagicMapper] Failed to make column NOT NULL (may contain null values)', $toNotNull->failureMessage());
		$this->assertSame('[MagicMapper] Making column nullable (no longer required)', $toNullable->announcement());
		$this->assertSame('[MagicMapper] Failed to make column nullable', $toNullable->failureMessage());
	}//end testAnnouncementAndFailurePerDirection()

	private function files(): FileScopeInterface {
		$files = $this->createStub(FileScopeInterface::class);
		$files->method('fileIdsOfObjects')->willReturn(['u-1' => [5, '3'], 'u-2' => [3, 9]]);
		$files->method('fileIdsInFolder')->willReturn([8, 2, 8]);
		$files->method('mayReadFile')->willReturnCallback(static fn (int $fileId): bool => $fileId !== 9);
		return $files;
	}//end files()

	public function testReadableFileIdsPerScope(): void {
		$scope = new NearDuplicateScope($this->files());

		$this->assertSame([3, 5], $scope->readableFileIds(['objectIds' => ['u-1', 'u-2'], 'folderId' => null, 'fileIds' => []]));
		$this->assertSame([2, 8], $scope->readableFileIds(['objectIds' => [], 'folderId' => 4, 'fileIds' => []]));
		$this->assertSame([1, 4], $scope->readableFileIds(['objectIds' => [], 'folderId' => null, 'fileIds' => [4, 1, 9, 4]]));
	}//end testReadableFileIdsPerScope()

	public function testReadableFileIdsWantsExactlyOneScope(): void {
		$scope = new NearDuplicateScope($this->files());

		foreach ([[[], null, []], [['u-1'], 4, []], [[], 4, [1]]] as [$objects, $folder, $fileIds]) {
			try {
				$scope->readableFileIds(['objectIds' => $objects, 'folderId' => $folder, 'fileIds' => $fileIds]);
				$this->fail('Expected a refusal.');
			} catch (InvalidArgumentException $e) {
				$this->assertSame('Give exactly one scope: objectIds, folderId or fileIds', $e->getMessage());
			}
		}
	}//end testReadableFileIdsWantsExactlyOneScope()

	public function testReadableFileIdsCap(): void {
		$scope = new NearDuplicateScope($this->files());

		// File 9 is the one the stub refuses.
		$this->assertCount(NearDuplicateScope::MAX_FILES - 1, $scope->readableFileIds(['objectIds' => [], 'folderId' => null, 'fileIds' => range(1, NearDuplicateScope::MAX_FILES)]));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A near-duplicate scope may hold at most 5000 files');
		$scope->readableFileIds(['objectIds' => [], 'folderId' => null, 'fileIds' => range(1, NearDuplicateScope::MAX_FILES + 1)]);
	}//end testReadableFileIdsCap()
}//end class
