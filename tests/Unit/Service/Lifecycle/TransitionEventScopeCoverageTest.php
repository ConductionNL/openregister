<?php

/**
 * Unit tests for TransitionEventScope, from the coverage stream; main's own TransitionEventScopeTest sits beside it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Lifecycle\TransitionEventScope;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The register and schema a transitioned event advertises: slugs by default, ids on opt-out or a miss.
 */
#[CoversClass(TransitionEventScope::class)]
class TransitionEventScopeCoverageTest extends TestCase {

	/** @var RegisterMapperInterface&MockObject */
	private RegisterMapperInterface $registerMapper;

	/** @var SchemaMapperInterface&MockObject */
	private SchemaMapperInterface $schemaMapper;

	/** @var IAppConfig&MockObject */
	private IAppConfig $appConfig;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/**
	 * Build the doubles; the slug contract is on unless a test says otherwise.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->registerMapper = $this->createMock(originalClassName: RegisterMapperInterface::class);
		$this->schemaMapper   = $this->createMock(originalClassName: SchemaMapperInterface::class);
		$this->appConfig      = $this->createMock(originalClassName: IAppConfig::class);
		$this->logger         = $this->createMock(originalClassName: LoggerInterface::class);
		$this->appConfig->method('getValueString')->willReturn('yes');
	}//end setUp()

	/**
	 * The scope under test.
	 *
	 * @return TransitionEventScope The scope.
	 */
	private function scope(): TransitionEventScope {
		return new TransitionEventScope(
			registerMapper: $this->registerMapper,
			schemaMapper: $this->schemaMapper,
			appConfig: $this->appConfig,
			logger: $this->logger
		);
	}//end scope()

	/**
	 * An object in register 3, schema 5.
	 *
	 * @return ObjectEntity The object.
	 */
	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setRegister('3');
		$object->setSchema('5');

		return $object;
	}//end object()

	/**
	 * With the slug contract on, the event carries the register and schema slugs.
	 *
	 * @return void
	 */
	public function testTheSlugsAreAdvertisedByDefault(): void {
		$register = new Register();
		$register->setSlug('cases');
		$schema = new Schema();
		$schema->setSlug('case');
		$this->registerMapper->method('find')->willReturn($register);
		$this->schemaMapper->method('find')->willReturn($schema);

		$ref = $this->scope()->of(object: $this->object());

		$this->assertSame(expected: 'cases', actual: $ref->register);
		$this->assertSame(expected: 'case', actual: $ref->schema);
	}//end testTheSlugsAreAdvertisedByDefault()

	/**
	 * An instance that opted out of the slug contract keeps the numeric ids, with no lookup.
	 *
	 * @return void
	 */
	public function testAnInstanceThatOptedOutKeepsTheIds(): void {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('no');
		$this->registerMapper->expects($this->never())->method('find');
		$this->schemaMapper->expects($this->never())->method('find');

		$scope = new TransitionEventScope(
			registerMapper: $this->registerMapper,
			schemaMapper: $this->schemaMapper,
			appConfig: $appConfig,
			logger: $this->logger
		);
		$ref = $scope->of(object: $this->object());

		$this->assertSame(expected: '3', actual: $ref->register);
		$this->assertSame(expected: '5', actual: $ref->schema);
	}//end testAnInstanceThatOptedOutKeepsTheIds()

	/**
	 * A slug that does not resolve falls back to the id and is only logged at debug level.
	 *
	 * @return void
	 */
	public function testALookupThatFailsFallsBackToTheId(): void {
		$this->registerMapper->method('find')->willThrowException(new RuntimeException('gone'));
		$this->schemaMapper->method('find')->willThrowException(new RuntimeException('gone'));
		$this->logger->expects($this->exactly(count: 2))->method('debug');

		$ref = $this->scope()->of(object: $this->object());

		$this->assertSame(expected: '3', actual: $ref->register);
		$this->assertSame(expected: '5', actual: $ref->schema);
	}//end testALookupThatFailsFallsBackToTheId()

	/**
	 * An empty or missing slug also falls back to the id, per side.
	 *
	 * @return void
	 */
	public function testAnEmptySlugFallsBackToTheId(): void {
		$register = new Register();
		$register->setSlug('');
		$schema = new Schema();
		$schema->setSlug('case');
		$this->registerMapper->method('find')->willReturn($register);
		$this->schemaMapper->method('find')->willReturn($schema);

		$ref = $this->scope()->of(object: $this->object());

		$this->assertSame(expected: '3', actual: $ref->register);
		$this->assertSame(expected: 'case', actual: $ref->schema);
	}//end testAnEmptySlugFallsBackToTheId()
}//end class
