<?php

declare(strict_types=1);

/*
 * OrphanSharedDataCheck Unit Tests
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\DeclaredRow;
use OCA\OpenRegister\Service\Object\OrphanSharedDataCheck;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCA\OpenRegister\Service\SharedMasterDataService;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Orphan cleanup may only write when the caller's organisations hold both the register and the schema.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class OrphanSharedDataCheckTest extends TestCase {

	/**
	 * A register and schema with ids.
	 *
	 * @return RegisterSchema
	 */
	private function table(): RegisterSchema {
		$register = new Register();
		$register->setId(11);
		$schema = new Schema();
		$schema->setId(22);
		return new RegisterSchema(register: $register, schema: $schema);
	}//end table()

	/**
	 * A container serving the two services.
	 *
	 * @param SharedMasterDataService $shared        The shared master data service.
	 * @param array                   $organisations The caller's active organisations.
	 *
	 * @return ContainerInterface
	 */
	private function container(SharedMasterDataService $shared, array $organisations): ContainerInterface {
		$orgs = $this->createMock(OrganisationServiceInterface::class);
		$orgs->method('getUserActiveOrganisations')->willReturn($organisations);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap([
			[SharedMasterDataService::class, $shared],
			[OrganisationServiceInterface::class, $orgs],
		]);
		return $container;
	}//end container()

	/**
	 * Both the register and the schema are checked with the caller's organisations, and passing both answers true.
	 *
	 * @return void
	 */
	public function testBothTheRegisterAndTheSchemaAreCheckedAgainstTheCallersOrganisations(): void {
		$checked = [];
		$shared  = $this->createMock(SharedMasterDataService::class);
		$shared->expects($this->exactly(2))->method('assertWritable')->willReturnCallback(
			function (DeclaredRow $row, array $orgs) use (&$checked): void {
				$checked[] = [$row->table, $row->id, $orgs];
			}
		);

		$allowed = (new OrphanSharedDataCheck(container: $this->container($shared, ['org-1'])))->mayWrite($this->table());

		$this->assertTrue($allowed);
		$this->assertSame(
			[
				[SharedMasterDataService::REGISTERS, 11, ['org-1']],
				[SharedMasterDataService::SCHEMAS, 22, ['org-1']],
			],
			$checked
		);
	}//end testBothTheRegisterAndTheSchemaAreCheckedAgainstTheCallersOrganisations()

	/**
	 * A caller that only consumes the register is refused, and the schema is never asked.
	 *
	 * @return void
	 */
	public function testAConsumerOfTheRegisterIsRefusedBeforeTheSchemaIsAsked(): void {
		$shared = $this->createMock(SharedMasterDataService::class);
		$shared->expects($this->once())->method('assertWritable')->willThrowException(new \RuntimeException('consumer only'));

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('consumer only');
		(new OrphanSharedDataCheck(container: $this->container($shared, ['org-1'])))->mayWrite($this->table());
	}//end testAConsumerOfTheRegisterIsRefusedBeforeTheSchemaIsAsked()

	/**
	 * A caller that holds the register but only consumes the schema is refused too.
	 *
	 * @return void
	 */
	public function testAConsumerOfTheSchemaIsRefused(): void {
		$calls  = 0;
		$shared = $this->createMock(SharedMasterDataService::class);
		$shared->method('assertWritable')->willReturnCallback(function () use (&$calls): void {
			$calls++;
			if ($calls === 2) {
				throw new \RuntimeException('schema consumer');
			}
		});

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('schema consumer');
		(new OrphanSharedDataCheck(container: $this->container($shared, ['org-1'])))->mayWrite($this->table());
	}//end testAConsumerOfTheSchemaIsRefused()
}//end class
