<?php

/**
 * TmloRecords hands the tmlo controller the Core schema lookup port.
 *
 * The bag builds the register-scoped resolver over the register and schema
 * mappers it holds, so the controller names only the port and every test that
 * mocks the two mappers still runs the real resolution path.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Controller\Support
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\TmloRecords;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\RegisterNotFoundException;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\RegisterScopedSchemaResolver;
use OCA\OpenRegister\Kernel\Contracts\Core\TmloServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Controller\Support\TmloRecords::class)]
#[UsesClass(\OCA\OpenRegister\Exception\RegisterNotFoundException::class)]
#[UsesClass(\OCA\OpenRegister\Service\RegisterScopedSchemaResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\RegisterScopedSchemaResolvers::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
class TmloRecordsTest extends TestCase {
	private function records(RegisterMapperInterface $registers): TmloRecords {
		return new TmloRecords(
			registerMapper: $registers,
			schemaMapper: $this->createMock(SchemaMapperInterface::class),
			tmloService: $this->createMock(TmloServiceInterface::class),
			objectService: $this->createMock(ObjectOperationsInterface::class),
		);
	}

	public function testTheSchemaLookupIsTheRegisterScopedResolver(): void {
		$lookup = $this->records($this->createMock(RegisterMapperInterface::class))->schemaLookup;

		$this->assertInstanceOf(SchemaLookupInterface::class, $lookup);
		$this->assertInstanceOf(RegisterScopedSchemaResolver::class, $lookup);
	}

	public function testTheLookupReadsTheRegisterThroughTheBagsMapperUnscoped(): void {
		$register  = new Register();
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->expects($this->once())->method('find')
			->with('7', false, false)
			->willReturn($register);

		$this->assertSame($register, $this->records($registers)->schemaLookup->resolveRegister('7'));
	}

	public function testAnUnknownRegisterIsRefusedAsBefore(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willThrowException(new RuntimeException('gone'));

		$this->expectException(RegisterNotFoundException::class);
		$this->records($registers)->schemaLookup->resolveRegister('missing');
	}
}
