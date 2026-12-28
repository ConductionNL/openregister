<?php

/**
 * SharedWithMeRows: the granted objects a caller can still read, as listing rows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-caller-can-list-what-was-shared-with-them
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use DateTime;
use OCA\OpenRegister\Controller\Support\SharedWithMeRows;
use OCA\OpenRegister\Service\Rbac\ObjectGrantResolverInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Each granted object is read again as the caller; only what that read returns becomes a row.
 */
final class SharedWithMeRowsTest extends TestCase {

	/**
	 * An object as the batch lookup returns it.
	 *
	 * @param string      $uuid     The uuid.
	 * @param string|null $name     The name.
	 * @param string|null $register The register id the lookup found it in.
	 *
	 * @return ObjectEntity The object.
	 */
	private function object(string $uuid, ?string $name, ?string $register): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setName($name);
		$object->setRegister($register);
		$object->setUpdated(new DateTime('2026-12-01T10:00:00+00:00'));

		return $object;
	}//end object()

	/**
	 * Rows, a found object for every readable uuid and a refusal for the rest.
	 *
	 * @param array<string, int> $granted  Uuid => permission bitmask.
	 * @param list<mixed>        $located  What the batch lookup returns.
	 * @param list<string>       $readable The uuids the caller's own read returns.
	 * @param list<mixed>        $scopes   Collects the register scope of every read.
	 *
	 * @return list<array<string, mixed>> The rows.
	 */
	private function rows(array $granted, array $located, array $readable, array &$scopes=[]): array {
		$register = new Register();
		$register->setId(7);
		$register->setSlug('cases');
		$register->setTitle('Cases');

		$byUuid = [];
		foreach ($located as $hit) {
			if ($hit instanceof ObjectEntity === true) {
				$byUuid[(string) $hit->getUuid()] = $hit;
			}
		}

		$objects = $this->createMock(MagicMapperInterface::class);
		$objects->expects($this->once())->method('findMultipleAcrossAllMagicTables')
			->with(array_keys($granted))->willReturn($located);
		$objects->method('findAcross')->willReturnCallback(
			static function (MagicIdentifierFind $find) use ($readable, $byUuid, $register, &$scopes): array {
				$scopes[] = $find->registerIdScope;
				if (in_array($find->identifier, $readable, true) === false) {
					throw new DoesNotExistException('not readable');
				}

				return ['object' => $byUuid[$find->identifier], 'register' => $register, 'schema' => null];
			}
		);

		return (new SharedWithMeRows(objects: $objects, grants: $this->createMock(ObjectGrantResolverInterface::class)))->readableRows(granted: $granted);
	}//end rows()

	/**
	 * A readable object becomes a row with its permissions and references.
	 *
	 * @return void
	 */
	public function testAReadableObjectIsARowWithItsGrant(): void {
		$rows = $this->rows(
			granted: ['u-1' => 5],
			located: [$this->object(uuid: 'u-1', name: 'Zaak', register: '7')],
			readable: ['u-1']
		);

		$this->assertSame(
			[
				[
					'id'          => 'u-1',
					'name'        => 'Zaak',
					'register'    => ['id' => 7, 'slug' => 'cases', 'title' => 'Cases'],
					'schema'      => ['id' => null, 'slug' => null, 'title' => null],
					'updated'     => '2026-12-01T10:00:00+00:00',
					'permissions' => 5,
				],
			],
			$rows
		);
	}//end testAReadableObjectIsARowWithItsGrant()

	/**
	 * An object the caller's own read refuses gives no row.
	 *
	 * @return void
	 */
	public function testAnObjectTheCallerCannotReadIsLeftOut(): void {
		$rows = $this->rows(
			granted: ['u-in' => 1, 'u-out' => 1],
			located: [
				$this->object(uuid: 'u-in', name: 'In', register: '7'),
				$this->object(uuid: 'u-out', name: 'Out', register: '7'),
			],
			readable: ['u-in']
		);

		$this->assertSame(['u-in'], array_column($rows, 'id'));
	}//end testAnObjectTheCallerCannotReadIsLeftOut()

	/**
	 * A hit that is no object is skipped; a numeric register scopes the read, any other does not.
	 *
	 * @return void
	 */
	public function testNonObjectHitsAreSkippedAndOnlyANumericRegisterScopesTheRead(): void {
		$scopes = [];
		$rows   = $this->rows(
			granted: ['u-a' => 1, 'u-b' => 2],
			located: [
				'not an object',
				$this->object(uuid: 'u-a', name: null, register: 'cases'),
				$this->object(uuid: 'u-b', name: 'B', register: '12'),
			],
			readable: ['u-a', 'u-b'],
			scopes: $scopes
		);

		$this->assertSame([null, 12], $scopes);
		$this->assertSame(['u-a', 'u-b'], array_column($rows, 'id'));
		$this->assertSame('u-a', $rows[0]['name'], 'An unnamed object shows its uuid.');
		$this->assertSame(2, $rows[1]['permissions']);
	}//end testNonObjectHitsAreSkippedAndOnlyANumericRegisterScopesTheRead()

	/**
	 * A failed batch lookup is not swallowed: the controller answers it.
	 *
	 * @return void
	 */
	public function testAFailedBatchLookupIsThrown(): void {
		$objects = $this->createMock(MagicMapperInterface::class);
		$objects->method('findMultipleAcrossAllMagicTables')->willThrowException(new RuntimeException('down'));

		$this->expectException(RuntimeException::class);
		(new SharedWithMeRows(objects: $objects, grants: $this->createMock(ObjectGrantResolverInterface::class)))->readableRows(granted: ['u-1' => 1]);
	}//end testAFailedBatchLookupIsThrown()

	/**
	 * The grants are the caller's read grants, as the grant resolver answers them.
	 *
	 * @return void
	 */
	public function testTheGrantsAreTheCallersReadGrants(): void {
		$grants = $this->createMock(ObjectGrantResolverInterface::class);
		$grants->expects($this->once())->method('grantedObjectUuidsFor')->with('alice', 'read')->willReturn(['u-1' => 1, 'u-2' => 3]);

		$rows = new SharedWithMeRows(objects: $this->createMock(MagicMapperInterface::class), grants: $grants);

		$this->assertSame(['u-1' => 1, 'u-2' => 3], $rows->grantedTo(uid: 'alice'));
	}//end testTheGrantsAreTheCallersReadGrants()
}//end class
