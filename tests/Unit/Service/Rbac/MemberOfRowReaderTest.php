<?php

/**
 * MemberOfRowReader reads a caller's membership rows without the membership schema's own RBAC or tenancy.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Rbac\MemberOfLookup;
use OCA\OpenRegister\Service\Rbac\MemberOfResolver;
use OCA\OpenRegister\Service\Rbac\MemberOfRowReader;
use OCA\OpenRegister\Service\Rbac\SchemaRegisterLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

#[CoversClass(MemberOfRowReader::class)]
#[UsesClass(SchemaRegisterLookup::class)]
#[UsesClass(MemberOfLookup::class)]
#[UsesClass(Schema::class)]
#[UsesClass(Register::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
class MemberOfRowReaderTest extends TestCase {

	private SchemaMapperInterface&MockObject $schemas;

	private RegisterMapperInterface&MockObject $registers;

	private MagicMapperInterface&MockObject $objects;

	private function reader(): MemberOfRowReader {
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->objects = $this->createMock(MagicMapperInterface::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(MagicMapperInterface::class)->willReturn($this->objects);

		return new MemberOfRowReader(new SchemaRegisterLookup($this->schemas, $this->registers), $container);
	}

	private function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);

		return $schema;
	}

	private function register(int $id): Register {
		$register = new Register();
		$register->setId($id);

		return $register;
	}

	public function testTheMembershipRowsAreSearchedByTheCallersIdWithoutRbacOrTenancy(): void {
		$reader = $this->reader();
		$this->schemas->method('find')->with('administration-membership', [], false, false)->willReturn($this->schema(9));
		$this->registers->method('find')->with('3', false, false)->willReturn($this->register(3));
		$this->objects->expects($this->once())->method('searchObjects')->with(
			['@self' => ['register' => '3', 'schema' => '9'], 'userId' => 'anna', '_limit' => MemberOfResolver::ROW_LIMIT],
			false,
			false
		)->willReturn([['administrationId' => 'adm-1']]);

		$rows = $reader->searchRows(new MemberOfLookup(['schema' => 'administration-membership', 'register' => '3', 'match' => 'userId'], 'anna'));

		$this->assertSame([['administrationId' => 'adm-1']], $rows);
	}

	public function testWithoutARegisterTheFirstRegisterHoldingTheSchemaIsUsed(): void {
		$reader = $this->reader();
		$this->schemas->method('find')->willReturn($this->schema(9));
		$this->registers->method('getFirstRegisterWithSchema')->with(9)->willReturn(4);
		$this->registers->expects($this->once())->method('find')->with('4', false, false)->willReturn($this->register(4));
		$this->objects->expects($this->once())->method('searchObjects')->with(
			$this->callback(static fn (array $q): bool => $q['@self'] === ['register' => '4', 'schema' => '9'] && $q['member'] === 'bram'),
			false,
			false
		)->willReturn([]);

		$this->assertSame([], $reader->searchRows(new MemberOfLookup(['schema' => 'membership', 'register' => '', 'match' => 'member'], 'bram')));
	}

	public function testASchemaHeldByNoRegisterReadsNothingAndSearchesNothing(): void {
		$reader = $this->reader();
		$this->schemas->method('find')->willReturn($this->schema(9));
		$this->registers->method('getFirstRegisterWithSchema')->willReturn(null);
		$this->objects->expects($this->never())->method('searchObjects');

		$this->assertNull($reader->searchRows(new MemberOfLookup(['schema' => 'membership', 'register' => '', 'match' => 'userId'], 'anna')));
	}
}
