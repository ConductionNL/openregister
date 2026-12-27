<?php

/**
 * PortalRouteValuesTest
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Middleware\Support
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Middleware\Support\PortalRouteValues;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * The schema, sent values and stored object the portal property middleware judges a request by.
 */
#[CoversClass(PortalRouteValues::class)]
#[UsesClass(Schema::class)]
#[UsesClass(ObjectEntity::class)]
class PortalRouteValuesTest extends TestCase {

	/**
	 * The values over one request.
	 *
	 * @param array<string, mixed>          $params  The request parameters.
	 * @param SchemaMapperInterface|null    $schemas The schema mapper, a stub that finds nothing when null.
	 * @param ObjectOperationsInterface|null $objects The object service, which the container must not be asked for when null.
	 *
	 * @return PortalRouteValues The values.
	 */
	private function values(array $params, ?SchemaMapperInterface $schemas = null, ?ObjectOperationsInterface $objects = null): PortalRouteValues {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default));
		$request->method('getParams')->willReturn($params);

		$container = $this->createMock(ContainerInterface::class);
		if ($objects === null) {
			$container->expects($this->never())->method('get');
		} else {
			$container->method('get')->with(ObjectOperationsInterface::class)->willReturn($objects);
		}

		return new PortalRouteValues(
			request: $request,
			schemas: ($schemas ?? $this->createMock(SchemaMapperInterface::class)),
			container: $container
		);
	}//end values()

	public function testThePropertiesAreTheRouteSchemasReadPastRbacAndMultitenancy(): void {
		$schema = new Schema();
		$schema->setProperties(['phone' => ['type' => 'string', 'portal' => 'edit']]);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->once())->method('find')->with('case', [], false, false)->willReturn($schema);

		$this->assertSame(['phone' => ['type' => 'string', 'portal' => 'edit']], $this->values(['schema' => 'case'], $schemas)->properties());
	}//end testThePropertiesAreTheRouteSchemasReadPastRbacAndMultitenancy()

	public function testNoSchemaParameterOrAnUnresolvableSchemaHasNoProperties(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willThrowException(new DoesNotExistException('gone'));

		$this->assertSame([], $this->values([])->properties());
		$this->assertSame([], $this->values(['schema' => ['not', 'an', 'id']])->properties());
		$this->assertSame([], $this->values(['schema' => 'gone'], $schemas)->properties());
	}//end testNoSchemaParameterOrAnUnresolvableSchemaHasNoProperties()

	public function testTheBodyLeavesTheRouteParametersOut(): void {
		$body = $this->values(['register' => 'gemeente', 'schema' => 'case', 'phone' => '0612345678', 'id' => 7])->body();

		$this->assertSame(['phone' => '0612345678', 'id' => 7], $body);
	}//end testTheBodyLeavesTheRouteParametersOut()

	public function testACreateOrARequestWithoutAUsableIdHasNothingStoredAndNeverBuildsTheObjectService(): void {
		$this->assertNull($this->values(['id' => 'abc'])->stored('create'));
		$this->assertNull($this->values([])->stored('update'));
		$this->assertNull($this->values(['id' => ['x']])->stored('patch'));
	}//end testACreateOrARequestWithoutAUsableIdHasNothingStoredAndNeverBuildsTheObjectService()

	public function testTheStoredObjectIsReadOnTheRoutesRegisterSchemaAndId(): void {
		$stored = new ObjectEntity();
		$stored->setObject(['phone' => '0612345678']);
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('setRegister')->with('gemeente');
		$objects->expects($this->once())->method('setSchema')->with('case');
		$objects->expects($this->once())->method('setObject')->with('42');
		$objects->method('getObject')->willReturn($stored);

		$values = $this->values(['register' => 'gemeente', 'schema' => 'case', 'id' => 42], null, $objects);

		$this->assertSame('0612345678', ($values->stored('update')['phone'] ?? null));
	}//end testTheStoredObjectIsReadOnTheRoutesRegisterSchemaAndId()

	public function testAnObjectTheCallerCannotReadIsJudgedAsACreate(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('getObject')->willThrowException(new RuntimeException('no access'));

		$this->assertNull($this->values(['register' => 'gemeente', 'schema' => 'case', 'id' => 'x'], null, $objects)->stored('patch'));
	}//end testAnObjectTheCallerCannotReadIsJudgedAsACreate()
}//end class
