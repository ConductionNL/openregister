<?php

/**
 * ProcessingConfigResolver: the processing annotation of a schema, inherited from its register.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion and mock helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Service\ProcessingConfigResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\ProcessingConfigResolver::class)]
class ProcessingConfigResolverTest extends TestCase {

	/**
	 * A resolver whose schema 5 and register 7 carry the given configurations.
	 *
	 * @param array $schemaConfig   The schema's configuration.
	 * @param array $registerConfig The register's configuration.
	 *
	 * @return ProcessingConfigResolver The resolver.
	 */
	private function resolver(array $schemaConfig, array $registerConfig): ProcessingConfigResolver {
		$schema = $this->createMock(Schema::class);
		$schema->method('getConfiguration')->willReturn($schemaConfig);
		$register = $this->createMock(Register::class);
		$register->method('getConfiguration')->willReturn($registerConfig);

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn($register);

		$catalog = $this->createMock(RegisterSchemaCatalogInterface::class);
		$catalog->method('schemas')->willReturn($schemas);
		$catalog->method('registers')->willReturn($registers);

		return new ProcessingConfigResolver(catalog: $catalog);
	}//end resolver()

	/**
	 * No schema or register id loads nothing and asks the catalog nothing.
	 *
	 * @return void
	 */
	public function testAbsentIdsResolveToNothing(): void {
		$catalog = $this->createMock(RegisterSchemaCatalogInterface::class);
		$catalog->expects($this->never())->method('schemas');
		$catalog->expects($this->never())->method('registers');
		$resolver = new ProcessingConfigResolver(catalog: $catalog);

		foreach ([null, '', 0] as $id) {
			$this->assertNull($resolver->resolve($id, $id));
		}
	}//end testAbsentIdsResolveToNothing()

	/**
	 * Without a schema block the register's block applies as it is.
	 *
	 * @return void
	 */
	public function testTheRegisterBlockAppliesWhenTheSchemaHasNone(): void {
		$register = ['x-openregister-processing' => ['logReads' => true, 'attribution' => ['default' => 'act-r']]];

		$this->assertSame(
			['logReads' => true, 'attribution' => ['default' => 'act-r'], 'subjectIdFields' => []],
			$this->resolver(schemaConfig: [], registerConfig: $register)->resolve(5, 7)
		);
	}//end testTheRegisterBlockAppliesWhenTheSchemaHasNone()

	/**
	 * The schema's block wins field by field, and the attribution map merges per action.
	 *
	 * @return void
	 */
	public function testTheSchemaBlockWinsAndAttributionMergesPerAction(): void {
		$register = [
			'x-openregister-processing' => ['logReads' => true, 'attribution' => ['default' => 'act-r', 'export' => 'act-x']],
		];
		$schema   = [
			'x-openregister-processing' => [
				'logReads' => false,
				'attribution' => ['default' => 'act-s'],
				'subjectIdFields' => ['BSN' => 'bsn'],
			],
		];

		$this->assertSame(
			[
				'logReads' => false,
				'attribution' => ['default' => 'act-s', 'export' => 'act-x'],
				'subjectIdFields' => ['BSN' => 'bsn'],
			],
			$this->resolver(schemaConfig: $schema, registerConfig: $register)->resolve(5, 7)
		);
	}//end testTheSchemaBlockWinsAndAttributionMergesPerAction()

	/**
	 * Neither the schema nor the register declaring processing resolves to nothing.
	 *
	 * @return void
	 */
	public function testNoAnnotationAnywhereResolvesToNothing(): void {
		$this->assertNull($this->resolver(schemaConfig: ['other' => 1], registerConfig: [])->resolve(5, 7));
	}//end testNoAnnotationAnywhereResolvesToNothing()
}//end class
