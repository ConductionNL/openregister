<?php

/**
 * PortalStoredValues: the stored values a portal write would change.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Middleware\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Middleware\Support\PortalStoredValues;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Middleware\Support\PortalStoredValues
 */
class PortalStoredValuesTest extends TestCase {

	/**
	 * A request with the given route params.
	 *
	 * @param array<string, mixed> $params The params.
	 *
	 * @return IRequest
	 */
	private function request(array $params): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key) => ($params[$key] ?? null));

		return $request;
	}//end request()

	/**
	 * A container that hands out the object service.
	 *
	 * @param ObjectOperationsInterface $objects The object service.
	 *
	 * @return ContainerInterface
	 */
	private function container(ObjectOperationsInterface $objects): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectOperationsInterface::class)->willReturn($objects);

		return $container;
	}//end container()

	/**
	 * A create reads nothing and never resolves the object service.
	 *
	 * @return void
	 */
	public function testACreateHasNoStoredValues(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$subject = new PortalStoredValues($this->request(['id' => 'abc']), $container);

		$this->assertNull($subject->of('create'));
	}//end testACreateHasNoStoredValues()

	/**
	 * A request without a usable id has no stored values.
	 *
	 * @return void
	 */
	public function testARequestWithoutAnIdHasNoStoredValues(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$subject = new PortalStoredValues($this->request(['id' => ['x']]), $container);

		$this->assertNull($subject->of('update'));
	}//end testARequestWithoutAnIdHasNoStoredValues()

	/**
	 * An update reads the object with the route's register, schema and id.
	 *
	 * @return void
	 */
	public function testAnUpdateReadsTheObjectStoredValues(): void {
		$entity = new ObjectEntity();
		$entity->setObject(['title' => 'Stored']);

		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('setRegister')->with('reg');
		$objects->expects($this->once())->method('setSchema')->with('sch');
		$objects->expects($this->once())->method('setObject')->with('42');
		$objects->method('getObject')->willReturn($entity);

		$subject = new PortalStoredValues($this->request(['id' => 42, 'register' => 'reg', 'schema' => 'sch']), $this->container($objects));

		$this->assertSame('Stored', ($subject->of('update') ?? [])['title'] ?? null);
	}//end testAnUpdateReadsTheObjectStoredValues()

	/**
	 * An object the caller cannot read is judged as a create.
	 *
	 * @return void
	 */
	public function testAFailedReadIsNull(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('getObject')->willThrowException(new RuntimeException('forbidden'));

		$subject = new PortalStoredValues($this->request(['id' => 'abc']), $this->container($objects));

		$this->assertNull($subject->of('patch'));
	}//end testAFailedReadIsNull()

	/**
	 * An answer that is not an object has no stored values.
	 *
	 * @return void
	 */
	public function testAnAnswerThatIsNotAnObjectIsNull(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('getObject')->willReturn(null);

		$subject = new PortalStoredValues($this->request(['id' => 'abc']), $this->container($objects));

		$this->assertNull($subject->of('update'));
	}//end testAnAnswerThatIsNotAnObjectIsNull()
}//end class
