<?php

/**
 * Unit tests for ObjectReadReader.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\NodeInvocation;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectNodeSources;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectReadOwner;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectReadReader;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectReadRun;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The step's run resolved once, and each item's objects read as the run owner.
 */
final class ObjectReadReaderTest extends TestCase {

	private ObjectOperationsInterface&MockObject $objects;

	private RegisterMapperInterface&MockObject $registers;

	private SchemaMapperInterface&MockObject $schemas;

	private IUserManager&MockObject $users;

	protected function setUp(): void {
		$this->objects   = $this->createMock(ObjectOperationsInterface::class);
		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->schemas   = $this->createMock(SchemaMapperInterface::class);
		$this->users     = $this->createMock(IUserManager::class);
	}//end setUp()

	/**
	 * The reader under test, with a pass-through translator.
	 *
	 * @return ObjectReadReader
	 */
	private function reader(): ObjectReadReader {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $args=[]): string => vsprintf($text, $args));
		$presentation = new FlowNodePresentation($l10n, $this->createMock(IURLGenerator::class));

		return new ObjectReadReader(
			sources: new ObjectNodeSources($this->objects, $this->registers, $this->schemas),
			owner: new ObjectReadOwner(users: $this->users, presentation: $presentation),
			presentation: $presentation
		);
	}//end reader()

	/**
	 * A run for the given owner over a fresh register and schema.
	 *
	 * @param IUser $owner The run owner.
	 *
	 * @return ObjectReadRun
	 */
	private function aRun(IUser $owner): ObjectReadRun {
		return new ObjectReadRun(
			step: new NodeInvocation(items: [[]], config: ['filters' => ['status' => 'open']], context: []),
			owner: $owner,
			register: new Register(),
			schema: new Schema()
		);
	}//end aRun()

	public function testTheRunCarriesTheOwnerRegisterAndSchemaResolvedOnce(): void {
		$alice = $this->createMock(IUser::class);
		$alice->method('isEnabled')->willReturn(true);
		$this->users->expects($this->once())->method('get')->with('alice')->willReturn($alice);
		$register = new Register();
		$schema   = new Schema();
		$this->registers->expects($this->once())->method('find')->willReturn($register);
		$this->schemas->expects($this->once())->method('find')->with('9')->willReturn($schema);

		$run = $this->reader()->readRun(step: new NodeInvocation(
			items: [[]],
			config: ['register' => '3', 'schema' => '9'],
			context: [FlowRunServiceInterface::RUN_AS_CONTEXT_KEY => 'alice']
		));

		$this->assertSame($alice, $run->owner);
		$this->assertSame($register, $run->register);
		$this->assertSame($schema, $run->schema);
	}//end testTheRunCarriesTheOwnerRegisterAndSchemaResolvedOnce()

	public function testTheObjectsAreReadAsTheOwnerAndComeBackAsRecordsWithTheirUuid(): void {
		$owner  = $this->createMock(IUser::class);
		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$object->setObject(['title' => 'lock']);
		$this->objects->method('setRegister')->willReturnSelf();
		$this->objects->method('setSchema')->willReturnSelf();
		$this->objects->expects($this->once())->method('findAll')
			->with(['filters' => ['status' => 'open'], 'limit' => 100, 'offset' => 0])
			->willReturn([$object, 'not an object']);
		$this->objects->expects($this->once())->method('runAs')
			->with($owner, $this->isType('callable'))
			->willReturnCallback(static fn (IUser $user, callable $operation): array => $operation());

		$this->assertSame([['id' => 'u-1', 'title' => 'lock', 'uuid' => 'u-1']], $this->reader()->recordsFor(run: $this->aRun(owner: $owner), json: []));
	}//end testTheObjectsAreReadAsTheOwnerAndComeBackAsRecordsWithTheirUuid()

	public function testAFailedReadThrowsRatherThanAnsweringNoObjects(): void {
		$this->objects->method('runAs')->willThrowException(new RuntimeException('database gone'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The object-read step could not read from the register: database gone');
		$this->reader()->recordsFor(run: $this->aRun(owner: $this->createMock(IUser::class)), json: []);
	}//end testAFailedReadThrowsRatherThanAnsweringNoObjects()
}//end class
