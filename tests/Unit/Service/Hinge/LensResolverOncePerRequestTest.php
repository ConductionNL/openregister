<?php

/**
 * A lens reads each referenced record, and checks the caller's access to it, once per request.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Hinge
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/linked-entity-types/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Hinge;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Hinge\LensLookups;
use OCA\OpenRegister\Service\Hinge\LensResolver;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class LensResolverOncePerRequestTest extends TestCase {

	private const LENS = [
		'x-openregister-lenses' => [
			'besluitDatum' => ['through' => 'besluit', 'property' => 'datum'],
		],
	];

	private function schema(): Schema {
		$schema = new Schema();
		$schema->setId(1);
		$schema->setConfiguration(self::LENS);

		return $schema;
	}

	private function besluit(string $uuid, string $datum): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setSchema(99);
		$object->setOwner('admin');
		$object->setObject(['datum' => $datum]);

		return $object;
	}

	private function resolver(MagicMapper $magicMapper, PermissionHandler $permissionHandler, string ...$uids): LensResolver {
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$referencedSchema = new Schema();
		$referencedSchema->setId(99);
		$schemaMapper->method('find')->willReturn($referencedSchema);

		$users = array_map(function (string $uid): IUser {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			return $user;
		}, $uids);
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturnOnConsecutiveCalls(...$users);

		return new LensResolver(
			lookups: new LensLookups(magicMapper: $magicMapper, schemaMapper: $schemaMapper),
			permissionHandler: $permissionHandler,
			userSession: $userSession,
			logger: new NullLogger()
		);
	}

	public function testRowsSharingAReferenceReadItAndCheckItOnce(): void {
		$magicMapper = $this->createMock(MagicMapper::class);
		$dates = ['b-1' => '2026-01-01', 'b-2' => '2026-02-02'];
		$magicMapper->expects($this->exactly(2))->method('find')->willReturnCallback(
			fn (string $identifier): ObjectEntity => $this->besluit($identifier, $dates[$identifier])
		);
		$permissionHandler = $this->createMock(PermissionHandler::class);
		$permissionHandler->expects($this->exactly(2))->method('hasPermission')->willReturn(true);

		$resolver = $this->resolver($magicMapper, $permissionHandler, 'anna', 'anna', 'anna', 'anna', 'anna');
		$dates = [];
		foreach (['b-1', 'b-1', 'b-2', 'b-1', 'b-2'] as $reference) {
			$dates[] = $resolver->apply(schema: $this->schema(), data: ['besluit' => $reference])['besluitDatum'];
		}

		$this->assertSame(['2026-01-01', '2026-01-01', '2026-02-02', '2026-01-01', '2026-02-02'], $dates);
	}

	public function testAnotherCallerGetsItsOwnVerdict(): void {
		$magicMapper = $this->createMock(MagicMapper::class);
		$magicMapper->expects($this->once())->method('find')->willReturn($this->besluit('b-1', '2026-01-01'));
		$permissionHandler = $this->createMock(PermissionHandler::class);
		$permissionHandler->expects($this->exactly(2))->method('hasPermission')->willReturnOnConsecutiveCalls(true, false);

		$resolver = $this->resolver($magicMapper, $permissionHandler, 'anna', 'bert');

		$this->assertSame('2026-01-01', $resolver->apply(schema: $this->schema(), data: ['besluit' => 'b-1'])['besluitDatum']);
		$this->assertSame(LensResolver::WITHHELD, $resolver->apply(schema: $this->schema(), data: ['besluit' => 'b-1'])['besluitDatum']);
	}

	public function testAReferenceThatCannotBeReadIsNotAskedAgain(): void {
		$magicMapper = $this->createMock(MagicMapper::class);
		$magicMapper->expects($this->once())->method('find')->willThrowException(new \RuntimeException('not found'));
		$permissionHandler = $this->createMock(PermissionHandler::class);
		$permissionHandler->expects($this->never())->method('hasPermission');

		$resolver = $this->resolver($magicMapper, $permissionHandler);

		$this->assertNull($resolver->apply(schema: $this->schema(), data: ['besluit' => 'gone'])['besluitDatum']);
		$this->assertNull($resolver->apply(schema: $this->schema(), data: ['besluit' => 'gone'])['besluitDatum']);
	}

	public function testBothMemosAreFlushedOncePastTheirLimit(): void {
		$magicMapper = $this->createMock(MagicMapper::class);
		$magicMapper->expects($this->exactly(258))->method('find')->willReturnCallback(
			fn (string $identifier): ObjectEntity => $this->besluit($identifier, 'd-' . $identifier)
		);
		$permissionHandler = $this->createMock(PermissionHandler::class);
		$permissionHandler->expects($this->exactly(258))->method('hasPermission')->willReturn(true);

		$resolver = $this->resolver($magicMapper, $permissionHandler, ...array_fill(0, 258, 'anna'));
		for ($n = 0; $n <= 256; $n++) {
			$this->assertSame('d-b-' . $n, $resolver->apply(schema: $this->schema(), data: ['besluit' => 'b-' . $n])['besluitDatum']);
		}

		// The 257th reference emptied both memos, so the first one is read and checked again.
		$this->assertSame('d-b-0', $resolver->apply(schema: $this->schema(), data: ['besluit' => 'b-0'])['besluitDatum']);
	}

	public function testAPathThatLeadsNowhereResolvesToNull(): void {
		$magicMapper = $this->createMock(MagicMapper::class);
		$magicMapper->method('find')->willReturn($this->besluit('b-1', '2026-01-01'));
		$permissionHandler = $this->createMock(PermissionHandler::class);
		$permissionHandler->method('hasPermission')->willReturn(true);

		$schema = new Schema();
		$schema->setId(1);
		$schema->setConfiguration(
			[
				'x-openregister-lenses' => [
					'jaar'     => ['through' => 'besluit', 'property' => 'datum.jaar'],
					'onbekend' => ['through' => 'besluit', 'property' => 'kenmerk'],
					'datum'    => ['through' => 'besluit', 'property' => 'datum'],
				],
			]
		);

		$resolved = $this->resolver($magicMapper, $permissionHandler, 'anna', 'anna', 'anna')->apply(schema: $schema, data: ['besluit' => 'b-1']);

		$this->assertNull($resolved['jaar'], 'a segment below a scalar');
		$this->assertNull($resolved['onbekend'], 'a property the record lacks');
		$this->assertSame('2026-01-01', $resolved['datum']);
	}
}
