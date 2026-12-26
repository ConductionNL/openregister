<?php

/**
 * Unit tests for OrphanSharedDataCheck: a write to a register/schema pair checks both shared-data declarations.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\DeclaredRow;
use OCA\OpenRegister\Service\Object\OrphanSharedDataCheck;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCA\OpenRegister\Service\SharedMasterDataService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Both rows are checked against the user's active organisations; a refusal on either stops the write.
 */
class OrphanSharedDataCheckTest extends TestCase {

	/**
	 * The shared master data double.
	 *
	 * @var SharedMasterDataService&MockObject
	 */
	private SharedMasterDataService&MockObject $shared;

	/**
	 * The check under test.
	 *
	 * @var OrphanSharedDataCheck
	 */
	private OrphanSharedDataCheck $check;

	/**
	 * Wire the container with the shared data service and an organisation service with two active organisations.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->shared  = $this->createMock(originalClassName: SharedMasterDataService::class);
		$organisations = $this->createMock(originalClassName: OrganisationServiceInterface::class);
		$organisations->method('getUserActiveOrganisations')->willReturn(['org-a', 'org-b']);

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnMap(
			[
				[SharedMasterDataService::class, $this->shared],
				[OrganisationServiceInterface::class, $organisations],
			]
		);
		$this->check = new OrphanSharedDataCheck(container: $container);
	}//end setUp()

	/**
	 * Register 4 with schema 7.
	 *
	 * @return RegisterSchema The pair.
	 */
	private function table(): RegisterSchema {
		$register = new Register();
		$register->setId(4);
		$schema = new Schema();
		$schema->setId(7);
		return new RegisterSchema(register: $register, schema: $schema);
	}//end table()

	/**
	 * The register row and then the schema row are checked with the active organisations, and the write may go ahead.
	 *
	 * @return void
	 */
	public function testChecksRegisterThenSchema(): void {
		$rows = [];
		$this->shared->expects($this->exactly(count: 2))->method('assertWritable')->willReturnCallback(
			static function (DeclaredRow $row, array $activeOrgUuids) use (&$rows): void {
				$rows[] = [$row->table, $row->id, $activeOrgUuids];
			}
		);

		$this->assertTrue(condition: $this->check->mayWrite(table: $this->table()));
		$this->assertSame(
			expected: [
				[SharedMasterDataService::REGISTERS, 4, ['org-a', 'org-b']],
				[SharedMasterDataService::SCHEMAS, 7, ['org-a', 'org-b']],
			],
			actual: $rows
		);
	}//end testChecksRegisterThenSchema()

	/**
	 * A refusal on the register row stops the check before the schema row.
	 *
	 * @return void
	 */
	public function testRegisterRefusalStopsTheWrite(): void {
		$this->shared->expects($this->once())->method('assertWritable')->willThrowException(new RuntimeException('read-only shared register'));

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'read-only shared register');

		$this->check->mayWrite(table: $this->table());
	}//end testRegisterRefusalStopsTheWrite()

	/**
	 * A caller that holds the register but only consumes the schema is refused at the schema row.
	 *
	 * @return void
	 */
	public function testSchemaRefusalStopsTheWrite(): void {
		$this->shared->expects($this->exactly(count: 2))->method('assertWritable')->willReturnCallback(
			static function (DeclaredRow $row): void {
				if ($row->table === SharedMasterDataService::SCHEMAS) {
					throw new RuntimeException('schema consumer');
				}
			}
		);

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'schema consumer');

		$this->check->mayWrite(table: $this->table());
	}//end testSchemaRefusalStopsTheWrite()

}//end class
