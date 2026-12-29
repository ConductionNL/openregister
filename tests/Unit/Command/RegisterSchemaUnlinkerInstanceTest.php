<?php

/**
 * Unit tests for the registers a retired schema is taken out of.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-import/spec.md#requirement-a-schema-retired-from-a-descriptor-must-be-removable-from-the-instance
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Command;

use OCA\OpenRegister\Command\PruneRetiredSchemasPass;
use OCA\OpenRegister\Command\PruneRetiredSchemasRun;
use OCA\OpenRegister\Command\RegisterSchemaUnlinker;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Service\SchemaTeardownOverride;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Finds the registers that list a schema and drops the schema from each of them.
 */
final class RegisterSchemaUnlinkerInstanceTest extends TestCase {

	/**
	 * A register with the given id, slug and schema list.
	 *
	 * @param int               $id      The register id.
	 * @param string            $slug    The register slug.
	 * @param array<int, mixed> $schemas The stored schema list.
	 *
	 * @return Register The register.
	 */
	private function register(int $id, string $slug, array $schemas): Register {
		$register = new Register();
		$property = (new ReflectionClass($register))->getProperty('id');
		$property->setAccessible(true);
		$property->setValue($register, $id);
		$register->setSlug($slug);
		$register->setSchemas($schemas);

		return $register;
	}//end register()

	/**
	 * An unlinker over a mapper that lists the given registers.
	 *
	 * @param RegisterMapper         $mapper    The mapper, already stubbed.
	 * @param array<int, Register>   $registers The registers it lists.
	 *
	 * @return RegisterSchemaUnlinker The unlinker.
	 */
	private function unlinker(RegisterMapper $mapper, array $registers): RegisterSchemaUnlinker {
		$mapper->method('findAll')->willReturn($registers);
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->method('registers')->willReturn($mapper);

		return new RegisterSchemaUnlinker(catalog: $catalog);
	}//end unlinker()

	/**
	 * Only the registers that list the id, as an int or a numeric string, are found.
	 *
	 * @return void
	 */
	public function testOnlyRegistersListingTheSchemaAreFound(): void {
		$listing = $this->register(1, 'a', [74, 159]);
		$stringForm = $this->register(2, 'b', ['74']);
		$other = $this->register(3, 'c', [159]);
		$unlinker = $this->unlinker($this->createMock(RegisterMapper::class), [$listing, $stringForm, $other]);

		$this->assertSame([$listing, $stringForm], $unlinker->registersReferencing(schemaId: 74));
	}//end testOnlyRegistersListingTheSchemaAreFound()

	/**
	 * A register is saved without the schema and the line says so.
	 *
	 * @return void
	 */
	public function testARegisterIsSavedWithoutTheSchema(): void {
		$register = $this->register(1, 'a', [74, 159]);
		$mapper = $this->createMock(RegisterMapper::class);
		$mapper->expects($this->once())->method('update')->with($register);
		$unlinker = $this->unlinker($mapper, [$register]);
		$output = new BufferedOutput();
		$run = new PruneRetiredSchemasRun(appId: 'app', dryRun: false, force: false, override: new SchemaTeardownOverride());

		$unlinker->unlinkFromRegisters(schemaId: 74, pass: new PruneRetiredSchemasPass(run: $run, output: $output));

		$this->assertSame([159], $register->getSchemas());
		$this->assertStringContainsString('unlinked from register id=1 (a)', $output->fetch());
		$this->assertSame(0, $run->notUnlinked);
	}//end testARegisterIsSavedWithoutTheSchema()

	/**
	 * A failed update is counted and named, and the other registers still go.
	 *
	 * @return void
	 */
	public function testAFailedUpdateIsCountedAndTheRestStillGo(): void {
		$first = $this->register(1, 'a', [74]);
		$second = $this->register(2, 'b', [74]);
		$mapper = $this->createMock(RegisterMapper::class);
		$mapper->expects($this->exactly(2))->method('update')->willReturnCallback(
			static function (Register $register) {
				if ((int)$register->getId() === 1) {
					throw new RuntimeException('locked');
				}

				return $register;
			}
		);
		$unlinker = $this->unlinker($mapper, [$first, $second]);
		$output = new BufferedOutput();
		$run = new PruneRetiredSchemasRun(appId: 'app', dryRun: false, force: false, override: new SchemaTeardownOverride());

		$unlinker->unlinkFromRegisters(schemaId: 74, pass: new PruneRetiredSchemasPass(run: $run, output: $output));

		$text = $output->fetch();
		$this->assertSame(1, $run->notUnlinked);
		$this->assertStringContainsString('NOT UNLINKED: register id=1 (a) still lists removed schema 74: locked', $text);
		$this->assertStringContainsString('unlinked from register id=2 (b)', $text);
	}//end testAFailedUpdateIsCountedAndTheRestStillGo()
}//end class
