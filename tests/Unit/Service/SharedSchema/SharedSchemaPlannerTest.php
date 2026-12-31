<?php

/**
 * SharedSchemaPlanner: the dry-run plan entry of one schema shared by several
 * registers, its owner and the split planned for every other register.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SharedSchema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SharedSchema;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Configuration\ImportHandler;
use OCA\OpenRegister\Service\SharedSchema\OwnerCandidates;
use OCA\OpenRegister\Service\SharedSchema\RegisterConfigurationLocator;
use OCA\OpenRegister\Service\SharedSchema\SchemaAttribution;
use OCA\OpenRegister\Service\SharedSchema\SchemaTableMigrator;
use OCA\OpenRegister\Service\SharedSchema\SharedSchemaOwnership;
use OCA\OpenRegister\Service\SharedSchema\SharedSchemaPlanner;
use OCA\OpenRegister\Service\SharedSchema\SharedSchemaStore;
use OCA\OpenRegister\Service\SharedSchema\SplitTableColumns;
use OCA\OpenRegister\Service\SharedSchemaPlanRun;
use OCA\OpenRegister\Service\SharedSchemaUse;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(SharedSchemaPlanner::class)]
#[UsesClass(OwnerCandidates::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
#[UsesClass(SharedSchemaOwnership::class)]
#[UsesClass(SharedSchemaPlanRun::class)]
#[UsesClass(SharedSchemaStore::class)]
#[UsesClass(SharedSchemaUse::class)]
#[UsesClass(SplitTableColumns::class)]
final class SharedSchemaPlannerTest extends TestCase {

	private SchemaMapperInterface&MockObject $schemas;

	private SchemaTableMigrator&MockObject $migrator;

	private RegisterConfigurationLocator&MockObject $locator;

	private SchemaAttribution&MockObject $attribution;

	protected function setUp(): void {
		parent::setUp();
		$this->schemas     = $this->createMock(SchemaMapperInterface::class);
		$this->migrator    = $this->createMock(SchemaTableMigrator::class);
		$this->locator     = $this->createMock(RegisterConfigurationLocator::class);
		$this->attribution = $this->createMock(SchemaAttribution::class);

		$this->migrator->method('tableNameFor')->willReturnCallback(
			static fn (int $registerId, int $schemaId): string => 'openregister_table_' . $registerId . '_' . $schemaId
		);
	}

	private function planner(): SharedSchemaPlanner {
		return new SharedSchemaPlanner(
			store: new SharedSchemaStore(
				db: $this->createMock(IDBConnection::class),
				registerMapper: $this->createMock(RegisterMapperInterface::class),
				schemaMapper: $this->schemas,
				migrator: $this->migrator,
			),
			ownership: new SharedSchemaOwnership(
				importHandler: (new ReflectionClass(ImportHandler::class))->newInstanceWithoutConstructor(),
				locator: $this->locator,
				attribution: $this->attribution,
			),
		);
	}

	private function register(int $id, string $slug, ?string $application): Register {
		$register = new Register();
		$register->setId($id);
		$register->setSlug($slug);
		$register->setApplication($application);
		return $register;
	}

	private function schema(string $slug): Schema {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setSlug($slug);
		$schema->setTitle('Person');
		return $schema;
	}

	public function testAMissingSchemaHasNoPlan(): void {
		$this->schemas->method('find')->willThrowException(new DoesNotExistException('gone'));
		$this->attribution->expects($this->never())->method('classify');

		$this->assertNull($this->planner()->plan(run: new SharedSchemaPlanRun(registers: [], keep: []), use: new SharedSchemaUse(schemaId: 7, registerIds: [1, 2])));
	}

	public function testThePlanNamesTheOwnerAndSplitsEveryOtherRegister(): void {
		$schema = $this->schema(slug: 'Person');
		$this->schemas->expects($this->once())->method('find')->with(7, $this->anything(), false, false)->willReturn($schema);

		$hr      = $this->register(id: 1, slug: 'hr', application: 'humaniq');
		$crm     = $this->register(id: 2, slug: 'crm', application: 'pipelinq');
		$archive = $this->register(id: 3, slug: 'archive', application: null);

		// hr and crm configure the slug (case folded), archive does not.
		$personHr  = ['title' => 'Person', 'properties' => ['name' => ['type' => 'string']]];
		$personCrm = ['title' => 'Person', 'properties' => ['email' => ['type' => 'string']]];
		$this->locator->method('schemasFor')->willReturnCallback(
			static fn (Register $register): array => match ($register->getSlug()) {
				'hr' => ['person' => $personHr],
				'crm' => ['person' => $personCrm, 'lead' => ['title' => 'Lead']],
				default => [],
			}
		);

		$expectedCandidates = [1 => $personHr, 2 => $personCrm, 3 => null];
		$verdict            = ['status' => 'one-match', 'owner' => 1, 'matches' => [1]];
		$this->attribution->expects($this->once())->method('classify')
			->with($expectedCandidates, $schema->jsonSerialize())
			->willReturn($verdict);
		$this->attribution->expects($this->once())->method('resolveOwner')
			->with(
				$verdict,
				$this->callback(
					static fn (OwnerCandidates $candidates): bool => $candidates->schemaId === 7
						&& $candidates->registerIds === [1, 2, 3]
						&& $candidates->keep === ['perSchema' => [7 => 1]]
				)
			)
			->willReturn(['owner' => 1, 'source' => 'match']);

		$this->migrator->method('countRows')->willReturnCallback(
			static fn (string $table): int => ['openregister_table_2_7' => 12, 'openregister_table_3_7' => -1][$table]
		);
		$this->migrator->method('planUnmapped')->willReturnCallback(
			static fn (SplitTableColumns $split): array => $split->definition === null ? ['all'] : ['name']
		);

		$plan = $this->planner()->plan(
			run: new SharedSchemaPlanRun(registers: [1 => $hr, 2 => $crm, 3 => $archive], keep: ['perSchema' => [7 => 1]]),
			use: new SharedSchemaUse(schemaId: 7, registerIds: [1, 2, 3])
		);

		$this->assertSame(
			[
				'schemaId'    => 7,
				'schemaSlug'  => 'Person',
				'registerIds' => [1, 2, 3],
				'status'      => 'one-match',
				'matches'     => [1],
				'owner'       => 1,
				'ownerSource' => 'match',
				'splits'      => [
					2 => [
						'registerSlug' => 'crm',
						'application'  => 'pipelinq',
						'path'         => 'configuration',
						'definition'   => $personCrm,
						'table'        => 'openregister_table_2_7',
						'rows'         => 12,
						'unmapped'     => ['name'],
					],
					3 => [
						'registerSlug' => 'archive',
						'application'  => null,
						'path'         => 'clone',
						'definition'   => null,
						'table'        => 'openregister_table_3_7',
						'rows'         => -1,
						'unmapped'     => ['all'],
					],
				],
			],
			$plan
		);
	}

	public function testARegisterThatIsGoneHasNoConfigurationAndNoSplit(): void {
		$this->schemas->method('find')->willReturn($this->schema(slug: 'person'));
		$hr = $this->register(id: 1, slug: 'hr', application: 'humaniq');
		$this->locator->expects($this->once())->method('schemasFor')->with($hr)->willReturn(['person' => ['title' => 'Person']]);
		$this->attribution->method('classify')->willReturn(['status' => 'no-match', 'owner' => null, 'matches' => []]);
		$this->attribution->method('resolveOwner')->willReturn(['owner' => null, 'source' => 'none']);
		$this->migrator->method('countRows')->willReturn(0);
		$this->migrator->method('planUnmapped')->willReturn([]);

		$plan = $this->planner()->plan(
			run: new SharedSchemaPlanRun(registers: [1 => $hr], keep: []),
			use: new SharedSchemaUse(schemaId: 7, registerIds: [1, 9])
		);

		// Register 9 is not loaded: no candidate definition and no split; register 1 splits, since nobody owns it.
		$this->assertSame([1], array_keys($plan['splits']));
		$this->assertSame('configuration', $plan['splits'][1]['path']);
		$this->assertNull($plan['owner']);
		$this->assertSame('none', $plan['ownerSource']);
	}

	public function testWithASingleSharingRegisterThatOwnsItNothingSplits(): void {
		$this->schemas->method('find')->willReturn($this->schema(slug: 'person'));
		$hr = $this->register(id: 1, slug: 'hr', application: 'humaniq');
		$this->locator->method('schemasFor')->willReturn([]);
		$this->attribution->method('classify')->willReturn(['status' => 'one-match', 'owner' => 1, 'matches' => [1]]);
		$this->attribution->method('resolveOwner')->willReturn(['owner' => 1, 'source' => 'keep']);
		$this->migrator->expects($this->never())->method('countRows');

		$plan = $this->planner()->plan(
			run: new SharedSchemaPlanRun(registers: [1 => $hr], keep: []),
			use: new SharedSchemaUse(schemaId: 7, registerIds: [1])
		);

		$this->assertSame([], $plan['splits']);
		$this->assertSame('keep', $plan['ownerSource']);
	}
}
