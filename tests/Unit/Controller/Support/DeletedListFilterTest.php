<?php

/**
 * DeletedListFilter: the trash bin list's register, schema and deletedSince filters.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the trash bin list filters (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\DeletedAccess;
use OCA\OpenRegister\Controller\Support\DeletedControllerServices;
use OCA\OpenRegister\Controller\Support\DeletedListFilter;
use OCA\OpenRegister\Controller\Support\DeletedStore;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapper\DeletedFilter;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Deletion\DeletionServiceBundle;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Tests for DeletedListFilter.
 */
class DeletedListFilterTest extends TestCase {

	/**
	 * The register mapper.
	 *
	 * @var RegisterMapperInterface&MockObject
	 */
	private RegisterMapperInterface&MockObject $registers;

	/**
	 * The schema mapper.
	 *
	 * @var SchemaMapperInterface&MockObject
	 */
	private SchemaMapperInterface&MockObject $schemas;

	/**
	 * Mock the mappers.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->schemas   = $this->createMock(SchemaMapperInterface::class);
	}

	/**
	 * The filter over a request with these parameters.
	 *
	 * @param array $params      The request parameters.
	 * @param bool  $withSchemas Whether a schema mapper is wired.
	 *
	 * @return DeletedListFilter
	 */
	private function filter(array $params, bool $withSchemas=true): DeletedListFilter {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default=null): mixed => array_key_exists($key, $params) ? $params[$key] : $default
		);
		$blank    = static fn (string $class): object => (new ReflectionClass($class))->newInstanceWithoutConstructor();
		$services = new DeletedControllerServices(
			store: new DeletedStore(
				objectEntityMapper: $this->createMock(MagicMapperInterface::class),
				registerMapper: $this->registers,
				auditTrailMapper: $this->createMock(AuditTrailMapperInterface::class),
				deletion: $blank(DeletionServiceBundle::class),
				schemaMapper: ($withSchemas === true) ? $this->schemas : null
			),
			access: $blank(DeletedAccess::class)
		);
		return new DeletedListFilter(services: $services, request: $request);
	}

	/**
	 * A register entity with this id.
	 *
	 * @param int $id The id.
	 *
	 * @return Register
	 */
	private function register(int $id): Register {
		$register = new Register();
		$register->setId($id);
		return $register;
	}

	/**
	 * A schema entity with this id.
	 *
	 * @param int $id The id.
	 *
	 * @return Schema
	 */
	private function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);
		return $schema;
	}

	/**
	 * No parameters is an unfiltered list.
	 *
	 * @return void
	 */
	public function testNoParametersIsUnfiltered(): void {
		$this->registers->expects($this->never())->method('find');
		$filter = $this->filter(['register' => '', 'deletedSince' => ''])->deletedFilter(scoped: true);
		$this->assertInstanceOf(DeletedFilter::class, $filter);
		$this->assertNull($filter->registerId);
		$this->assertNull($filter->schemaId);
		$this->assertNull($filter->deletedSince);
	}

	/**
	 * Register and schema slugs resolve to ids, read with the caller's scoping.
	 *
	 * @return void
	 */
	public function testRegisterAndSchemaResolveToIds(): void {
		$this->registers->expects($this->once())->method('find')->with('my-register', false, false)->willReturn($this->register(3));
		$this->schemas->expects($this->once())->method('find')->with('my-schema', [], false, false)->willReturn($this->schema(9));
		$filter = $this->filter(['register' => 'my-register', 'schema' => 'my-schema'])->deletedFilter(scoped: false);
		$this->assertSame(3, $filter->registerId);
		$this->assertSame(9, $filter->schemaId);
	}

	/**
	 * A scoped caller resolves with RBAC and multitenancy on.
	 *
	 * @return void
	 */
	public function testAScopedCallerResolvesWithAccessFilters(): void {
		$this->registers->expects($this->once())->method('find')->with('5', true, true)->willReturn($this->register(5));
		$this->assertSame(5, $this->filter(['register' => 5])->deletedFilter(scoped: true)->registerId);
	}

	/**
	 * An unknown register or schema, or a non-scalar value, is a 404 naming the parameter.
	 *
	 * @return void
	 */
	public function testUnknownFiltersAre404(): void {
		$this->registers->method('find')->willThrowException(new DoesNotExistException('nope'));
		$register = $this->filter(['register' => 'ghost'])->deletedFilter(scoped: true);
		$this->assertInstanceOf(JSONResponse::class, $register);
		$this->assertSame(404, $register->getStatus());
		$this->assertSame(['error' => 'Unknown register', 'parameter' => 'register'], $register->getData());
		$this->schemas->method('find')->willThrowException(new DoesNotExistException('nope'));
		$this->assertSame(['error' => 'Unknown schema', 'parameter' => 'schema'], $this->filter(['schema' => 'ghost'])->deletedFilter(scoped: true)->getData());
	}

	/**
	 * A non-scalar register or schema is a 404 without any lookup.
	 *
	 * @return void
	 */
	public function testANonScalarFilterIs404WithoutALookup(): void {
		$this->registers->expects($this->never())->method('find');
		$this->schemas->expects($this->never())->method('find');
		$this->assertSame(404, $this->filter(['register' => ['a']])->deletedFilter(scoped: true)->getStatus());
		$this->assertSame(404, $this->filter(['schema' => ['a']])->deletedFilter(scoped: true)->getStatus());
	}

	/**
	 * Without a schema mapper a schema filter cannot resolve: 404.
	 *
	 * @return void
	 */
	public function testASchemaFilterWithoutAMapperIs404(): void {
		$this->assertSame(404, $this->filter(['schema' => 'x'], withSchemas: false)->deletedFilter(scoped: true)->getStatus());
	}

	/**
	 * deletedSince takes an ISO 8601 date or date-time.
	 *
	 * @return void
	 */
	public function testDeletedSinceAcceptsIsoMoments(): void {
		$this->assertSame(
			'2026-10-05T00:00:00+00:00',
			$this->filter(['deletedSince' => '2026-10-05T00:00:00+00:00'])->deletedFilter(scoped: true)->deletedSince->format(DATE_ATOM)
		);
		$this->assertSame(
			'2026-10-05T12:30:00+00:00',
			$this->filter(['deletedSince' => '2026-10-05T12:30Z'])->deletedFilter(scoped: true)->deletedSince->format(DATE_ATOM)
		);
		$this->assertSame('2026-10-05', $this->filter(['deletedSince' => '2026-10-05'])->deletedFilter(scoped: true)->deletedSince->format('Y-m-d'));
	}

	/**
	 * Anything else, including an impossible date, is a 400 before any lookup.
	 *
	 * @return void
	 */
	public function testABadDeletedSinceIs400(): void {
		$this->registers->expects($this->never())->method('find');
		foreach (['yesterday', '05-10-2026', '2026-13-45', '2026-02-30T00:00:00Z', '2026-10-05 12:00', ['2026-10-05']] as $bad) {
			$response = $this->filter(['deletedSince' => $bad, 'register' => 'r'])->deletedFilter(scoped: true);
			$this->assertInstanceOf(JSONResponse::class, $response, 'deletedSince ' . json_encode($bad));
			$this->assertSame(400, $response->getStatus());
			$this->assertSame('deletedSince', $response->getData()['parameter']);
		}
	}
	/**
	 * deletedUntil ends the window; a bare date means the end of that day.
	 *
	 * @return void
	 */
	public function testDeletedUntilEndsTheWindow(): void {
		$filter = $this->filter(['deletedSince' => '2026-10-01', 'deletedUntil' => '2026-10-05T12:00:00+00:00'])->deletedFilter(scoped: true);
		$this->assertSame('2026-10-05T12:00:00+00:00', $filter->deletedUntil()->format(DATE_ATOM));
		$this->assertSame('2026-10-01', $filter->deletedSince->format('Y-m-d'));

		$day = $this->filter(['deletedUntil' => '2026-10-05'])->deletedFilter(scoped: true);
		$this->assertSame('2026-10-05 23:59:59.999999', $day->deletedUntil()->format('Y-m-d H:i:s.u'));
		$this->assertNull($this->filter(['deletedUntil' => ''])->deletedFilter(scoped: true)->deletedUntil());
	}

	/**
	 * A deletedUntil that is not an ISO 8601 moment is a 400 naming it.
	 *
	 * @return void
	 */
	public function testABadDeletedUntilIs400(): void {
		foreach (['tomorrow', '2026-02-30', ['2026-10-05']] as $bad) {
			$response = $this->filter(['deletedUntil' => $bad])->deletedFilter(scoped: true);
			$this->assertInstanceOf(JSONResponse::class, $response, 'deletedUntil ' . json_encode($bad));
			$this->assertSame(400, $response->getStatus());
			$this->assertSame('deletedUntil', $response->getData()['parameter']);
		}
	}

	/**
	 * deletedBy keeps only that user's deletions; empty leaves the list unfiltered.
	 *
	 * @return void
	 */
	public function testDeletedByKeepsOnlyThatUsersDeletions(): void {
		$filter = $this->filter(['deletedBy' => ' anna '])->deletedFilter(scoped: true);
		$this->assertTrue($filter->admitsMarker('{"deletedAt":"2026-10-05T10:00:00+00:00","deletedBy":"anna"}'));
		$this->assertFalse($filter->admitsMarker('{"deletedAt":"2026-10-05T10:00:00+00:00","deletedBy":"bert"}'));

		$open = $this->filter(['deletedBy' => ''])->deletedFilter(scoped: true);
		$this->assertFalse($open->readsMarkers());
	}

	/**
	 * A deletedBy that is not one user id is a 400 naming it.
	 *
	 * @return void
	 */
	public function testABadDeletedByIs400(): void {
		foreach ([['anna', 'bert'], '   '] as $bad) {
			$response = $this->filter(['deletedBy' => $bad])->deletedFilter(scoped: true);
			$this->assertInstanceOf(JSONResponse::class, $response, 'deletedBy ' . json_encode($bad));
			$this->assertSame(400, $response->getStatus());
			$this->assertSame('deletedBy', $response->getData()['parameter']);
		}
	}
}
