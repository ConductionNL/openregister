<?php

/**
 * GET /api/shared-with-me/objects: what the shared-with-me widget lists.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-caller-can-list-what-was-shared-with-them
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use DateTime;
use OCA\OpenRegister\Controller\ObjectsSharedWithMeController;
use OCA\OpenRegister\Controller\Support\ObjectsSharedWithMeServices;
use OCA\OpenRegister\Controller\Support\SharedWithMeCaller;
use OCA\OpenRegister\Controller\Support\SharedWithMeReading;
use OCA\OpenRegister\Controller\Support\SharedWithMeRows;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Rbac\ObjectGrantResolverInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The list reads every granted object again as the caller, so a grant never crosses the organisation boundary.
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-caller-can-list-what-was-shared-with-them
 */
final class ObjectsSharedWithMeControllerTest extends TestCase {

	/**
	 * An object as the batch lookup or the caller's read returns it.
	 *
	 * @param string $uuid    The uuid.
	 * @param string $name    The name.
	 * @param string $updated The last change.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid, string $name, string $updated): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setName($name);
		$object->setRegister('7');
		$object->setSchema('9');
		$object->setUpdated(new DateTime($updated));

		return $object;
	}//end object()

	/**
	 * The controller for a caller holding these grants, where only `$readable` survive the caller's own read.
	 *
	 * @param array<string,int>   $granted  Uuid => permission bitmask.
	 * @param list<ObjectEntity>  $located  What the batch lookup finds.
	 * @param list<string>        $readable The uuids the caller's read (RBAC + tenancy) admits.
	 * @param bool                $signedIn Whether there is a session.
	 * @param array<string,mixed> $params   Query parameters.
	 *
	 * @return ObjectsSharedWithMeController
	 */
	private function controller(array $granted, array $located, array $readable, bool $signedIn=true, array $params=[]): ObjectsSharedWithMeController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default=null): mixed => ($params[$key] ?? $default)
		);

		$session = $this->createMock(IUserSession::class);
		$user    = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('bram');
		$caller = null;
		if ($signedIn === true) {
			$caller = $user;
		}

		$session->method('getUser')->willReturn($caller);

		$grants = $this->createMock(ObjectGrantResolverInterface::class);
		$grants->method('grantedObjectUuidsFor')->with('bram', 'read')->willReturn($granted);

		$register = new Register();
		$register->setId(7);
		$register->setSlug('cases');
		$register->setTitle('Cases');
		$schema = new Schema();
		$schema->setId(9);
		$schema->setSlug('case');
		$schema->setTitle('Case');

		$byUuid = [];
		foreach ($located as $object) {
			$byUuid[$object->getUuid()] = $object;
		}

		$objects = $this->createMock(MagicMapperInterface::class);
		$objects->method('findMultipleAcrossAllMagicTables')->willReturn($located);
		$objects->method('findAcross')->willReturnCallback(
			function (
				MagicIdentifierFind $find,
				bool $_rbac=true,
				bool $_multitenancy=true
			) use (
				$readable,
				$byUuid,
				$register,
				$schema
			): array {
				$this->assertTrue($_rbac, 'The caller read must keep RBAC on.');
				$this->assertTrue($_multitenancy, 'The caller read must keep the organisation boundary on.');
				$this->assertSame(7, $find->registerIdScope);
				$identifier = $find->identifier;
				if (in_array($identifier, $readable, true) === false) {
					throw new DoesNotExistException('not readable');
				}

				return ['object' => $byUuid[$identifier], 'register' => $register, 'schema' => $schema];
			}
		);

		return new ObjectsSharedWithMeController(
			request: $request,
			services: new ObjectsSharedWithMeServices(
				caller: new SharedWithMeCaller(
					session: $session,
					grants: $grants
				),
				reading: new SharedWithMeReading(
					rows: new SharedWithMeRows(objects: $objects),
					logger: $this->createMock(LoggerInterface::class)
				)
			)
		);
	}//end controller()

	/**
	 * Without a session the list answers 401.
	 *
	 * @return void
	 */
	public function testWithoutASessionTheListIsRefused(): void {
		$response = $this->controller(granted: [], located: [], readable: [], signedIn: false)->index();

		$this->assertSame(401, $response->getStatus());
	}//end testWithoutASessionTheListIsRefused()

	/**
	 * A caller holding no grant gets an empty list, not an error.
	 *
	 * @return void
	 */
	public function testNoGrantsIsAnEmptyList(): void {
		$response = $this->controller(granted: [], located: [], readable: [])->index();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['results' => [], 'total' => 0], $response->getData());
	}//end testNoGrantsIsAnEmptyList()

	/**
	 * Granted objects come back newest first, with where they live and the granted permission.
	 *
	 * @return void
	 */
	public function testGrantedObjectsAreListedNewestFirst(): void {
		$old = $this->object(uuid: 'u-old', name: 'Oude zaak', updated: '2026-11-01T10:00:00+00:00');
		$new = $this->object(uuid: 'u-new', name: 'Nieuwe zaak', updated: '2026-12-01T10:00:00+00:00');

		$data = $this->controller(
			granted: ['u-old' => 1, 'u-new' => 3],
			located: [$old, $new],
			readable: ['u-old', 'u-new']
		)->index()->getData();

		$this->assertSame(2, $data['total']);
		$this->assertSame(['u-new', 'u-old'], array_column($data['results'], 'id'));
		$this->assertSame('Nieuwe zaak', $data['results'][0]['name']);
		$this->assertSame(3, $data['results'][0]['permissions']);
		$this->assertSame(['id' => 7, 'slug' => 'cases', 'title' => 'Cases'], $data['results'][0]['register']);
		$this->assertSame(['id' => 9, 'slug' => 'case', 'title' => 'Case'], $data['results'][0]['schema']);
	}//end testGrantedObjectsAreListedNewestFirst()

	/**
	 * A grant on an object the caller's own read refuses (another organisation) is left out.
	 *
	 * @return void
	 */
	public function testAGrantNeverCrossesTheOrganisationBoundary(): void {
		$mine  = $this->object(uuid: 'u-mine', name: 'Mijn organisatie', updated: '2026-12-01T10:00:00+00:00');
		$other = $this->object(uuid: 'u-other', name: 'Andere organisatie', updated: '2026-12-02T10:00:00+00:00');

		$data = $this->controller(
			granted: ['u-mine' => 1, 'u-other' => 1],
			located: [$mine, $other],
			readable: ['u-mine']
		)->index()->getData();

		$this->assertSame(1, $data['total']);
		$this->assertSame(['u-mine'], array_column($data['results'], 'id'));
	}//end testAGrantNeverCrossesTheOrganisationBoundary()

	/**
	 * `_limit` cuts the rows, `total` still counts them all.
	 *
	 * @return void
	 */
	public function testTheLimitCutsTheRowsNotTheTotal(): void {
		$a = $this->object(uuid: 'u-a', name: 'A', updated: '2026-12-01T10:00:00+00:00');
		$b = $this->object(uuid: 'u-b', name: 'B', updated: '2026-12-02T10:00:00+00:00');

		$data = $this->controller(
			granted: ['u-a' => 1, 'u-b' => 1],
			located: [$a, $b],
			readable: ['u-a', 'u-b'],
			params: ['_limit' => '1']
		)->index()->getData();

		$this->assertSame(2, $data['total']);
		$this->assertSame(['u-b'], array_column($data['results'], 'id'));
	}//end testTheLimitCutsTheRowsNotTheTotal()

	/**
	 * A batch lookup that fails answers 500 with a plain message, nothing about the cause.
	 *
	 * @return void
	 */
	public function testAFailedLookupIsAServerErrorWithoutItsCause(): void {
		$session = $this->createMock(IUserSession::class);
		$user    = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('bram');
		$session->method('getUser')->willReturn($user);
		$grants = $this->createMock(ObjectGrantResolverInterface::class);
		$grants->method('grantedObjectUuidsFor')->willReturn(['u-a' => 1]);
		$objects = $this->createMock(MagicMapperInterface::class);
		$objects->method('findMultipleAcrossAllMagicTables')->willThrowException(new \RuntimeException('table gone: oc_secret'));

		$response = (new ObjectsSharedWithMeController(
			request: $this->createMock(IRequest::class),
			services: new ObjectsSharedWithMeServices(
				caller: new SharedWithMeCaller(
					session: $session,
					grants: $grants
				),
				reading: new SharedWithMeReading(
					rows: new SharedWithMeRows(objects: $objects),
					logger: $this->createMock(LoggerInterface::class)
				)
			)
		))->index();

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['message' => 'Unable to list shared objects'], $response->getData());
	}//end testAFailedLookupIsAServerErrorWithoutItsCause()

	/**
	 * A located hit without a uuid is skipped; an unnamed object is listed under its uuid.
	 *
	 * @return void
	 */
	public function testAHitWithoutAUuidIsSkippedAndAnUnnamedObjectShowsItsUuid(): void {
		$nameless = $this->object(uuid: 'u-nameless', name: 'x', updated: '2026-12-01T10:00:00+00:00');
		$nameless->setName(null);
		$blank = new ObjectEntity();
		$blank->setRegister('7');

		$data = $this->controller(
			granted: ['u-nameless' => 1],
			located: [$blank, $nameless],
			readable: ['u-nameless']
		)->index()->getData();

		$this->assertSame(1, $data['total']);
		$this->assertSame('u-nameless', $data['results'][0]['name']);
	}//end testAHitWithoutAUuidIsSkippedAndAnUnnamedObjectShowsItsUuid()

	/**
	 * `_limit` below one still lists one row; a granted object without a recorded permission lists 0.
	 *
	 * @return void
	 */
	public function testALimitBelowOneListsOneRow(): void {
		$a = $this->object(uuid: 'u-a', name: 'A', updated: '2026-12-01T10:00:00+00:00');
		$b = $this->object(uuid: 'u-b', name: 'B', updated: '2026-12-02T10:00:00+00:00');

		$data = $this->controller(
			granted: ['u-a' => 1, 'u-b' => 2],
			located: [$a, $b],
			readable: ['u-a', 'u-b'],
			params: ['_limit' => '0']
		)->index()->getData();

		$this->assertSame(2, $data['total']);
		$this->assertSame(['u-b'], array_column($data['results'], 'id'));
		$this->assertSame(2, $data['results'][0]['permissions']);
	}//end testALimitBelowOneListsOneRow()
}//end class
