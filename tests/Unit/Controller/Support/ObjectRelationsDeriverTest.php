<?php

/**
 * Unit tests for ObjectRelationsDeriver.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ObjectDerivation;
use OCA\OpenRegister\Controller\Support\ObjectRelationsDeriver;
use OCA\OpenRegister\Controller\Support\ObjectRelationsGraph;
use OCA\OpenRegister\Controller\Support\ObjectRelationsRequest;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ExportGuardInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Relation\ObjectRelationServiceInterface;
use OCA\OpenRegister\Service\Relation\ParentInheritance;
use OCA\OpenRegister\Service\Relation\RelationGraphServiceInterface;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectRelationsDeriver::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectDerivation::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectRelationsGraph::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectRelationsRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\ParentInheritance::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Relation\GraphExportOptions::class)]
final class ObjectRelationsDeriverTest extends TestCase {

	private ObjectRelationServiceInterface&MockObject $relations;

	private ObjectOperationsInterface&MockObject $objectService;

	private IRequest&MockObject $request;

	private ObjectRelationsDeriver $deriver;

	/**
	 * Build the deriver over mocked services and a request with no parameters.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->relations     = $this->createMock(ObjectRelationServiceInterface::class);
		$this->objectService = $this->createMock(ObjectOperationsInterface::class);
		$this->request       = $this->createMock(IRequest::class);
		$this->request->method('getParam')->willReturnCallback(static fn (string $name, $default = null) => $default);

		$this->deriver = $this->deriverFor();
	}//end setUp()

	/**
	 * A deriver reading the current request mock.
	 *
	 * @return ObjectRelationsDeriver
	 */
	private function deriverFor(): ObjectRelationsDeriver {
		return new ObjectRelationsDeriver(
			graph: new ObjectRelationsGraph(
				relations: $this->relations,
				graphs: $this->createMock(RelationGraphServiceInterface::class),
				objectService: $this->objectService,
				exportGate: $this->createMock(ExportGuardInterface::class),
			),
			params: new ObjectRelationsRequest(request: $this->request),
		);
	}//end deriverFor()

	/**
	 * A source object in schema 5.
	 *
	 * @return ObjectEntity
	 */
	private function source(): ObjectEntity {
		$source = new ObjectEntity();
		$source->setSchema('5');

		return $source;
	}//end source()

	/**
	 * The new object is saved with what it inherited, and the link comes back.
	 *
	 * @return void
	 */
	public function testDeriveSavesTheInheritedDataAndReturnsTheLink(): void {
		$created = new ObjectEntity();
		$this->relations->expects(self::once())->method('inherit')->willReturn(['data' => ['title' => 't', 'level' => 'high'], 'inherited' => ['level' => 'high']]);
		$this->objectService->expects(self::once())->method('saveObject')->with(
			self::callback(static fn (array $o): bool => $o === ['title' => 't', 'level' => 'high']),
			self::callback(static fn (ObjectSaveOptions $o): bool => $o->target->register === 'cases' && $o->target->schema === 'case')
		)->willReturn($created);

		$result = $this->deriver->derive(new ObjectDerivation($this->source(), 'cases', 'case'), ['title' => 't']);

		self::assertIsArray($result);
		self::assertSame($created, $result['created']);
		self::assertSame(['level' => 'high'], $result['inherited']);
		self::assertSame(['entry' => null, 'type' => null, 'inherits' => []], $result['link']);
	}//end testDeriveSavesTheInheritedDataAndReturnsTheLink()

	/**
	 * A refused save comes back as its message rather than an exception.
	 *
	 * @return void
	 */
	public function testRefusedSaveReturnsTheMessage(): void {
		$this->relations->method('inherit')->willReturn(['data' => [], 'inherited' => []]);
		$this->objectService->method('saveObject')->willThrowException(new \RuntimeException('schema refuses it'));

		$result = $this->deriver->derive(new ObjectDerivation($this->source(), 'cases', 'case'), []);

		self::assertSame('schema refuses it', $result);
	}//end testRefusedSaveReturnsTheMessage()

	/**
	 * With no `property`, the declaration is not looked up and nothing is inherited.
	 *
	 * @return void
	 */
	public function testNoPropertyMeansNoDeclarationLookup(): void {
		$this->relations->expects(self::never())->method('declarationFor');
		$this->relations->expects(self::once())->method('inherit')->with(
			self::callback(static fn (ParentInheritance $i): bool => $i->inherits === [] && $i->childData === ['a' => 1])
		)->willReturn(['data' => ['a' => 1], 'inherited' => []]);
		$this->objectService->method('saveObject')->willReturn(new ObjectEntity());

		$this->deriver->derive(new ObjectDerivation($this->source(), 'cases', 'case'), ['a' => 1]);
	}//end testNoPropertyMeansNoDeclarationLookup()

	/**
	 * A named property reads its declaration off the source schema, and the declared type applies when the request names none.
	 *
	 * @return void
	 */
	public function testDeclaredTypeAndInheritanceApplyWhenTheRequestNamesNone(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $name, $default = null) => ['property' => 'parentCase', 'entry' => ' e1 ', 'language' => 'en'][$name] ?? $default
		);
		$this->relations->expects(self::once())->method('declarationFor')->with(5, 'parentCase', 'en')
			->willReturn(['type' => 'subcase', 'inherits' => ['confidentiality' => 'level']]);
		$this->relations->expects(self::once())->method('inherit')->with(
			self::callback(static fn (ParentInheritance $i): bool => $i->inherits === ['confidentiality' => 'level'])
		)->willReturn(['data' => [], 'inherited' => []]);
		$this->objectService->method('saveObject')->willReturn(new ObjectEntity());

		$result = $this->deriverFor()->derive(new ObjectDerivation($this->source(), 'cases', 'case'), []);

		self::assertSame('e1', $result['link']['entry']);
		self::assertSame('subcase', $result['link']['type']);
		self::assertSame(['confidentiality' => 'level'], $result['link']['inherits']);
	}//end testDeclaredTypeAndInheritanceApplyWhenTheRequestNamesNone()

	/**
	 * A type the request names wins over the declared one.
	 *
	 * @return void
	 */
	public function testRequestedTypeWinsOverTheDeclaredOne(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $name, $default = null) => ['property' => 'parentCase', 'type' => 'follow-up'][$name] ?? $default
		);
		$this->relations->method('declarationFor')->willReturn(['type' => 'subcase']);
		$this->relations->method('inherit')->willReturn(['data' => [], 'inherited' => []]);
		$this->objectService->method('saveObject')->willReturn(new ObjectEntity());

		$result = $this->deriverFor()->derive(new ObjectDerivation($this->source(), 'cases', 'case'), []);

		self::assertSame('follow-up', $result['link']['type']);
	}//end testRequestedTypeWinsOverTheDeclaredOne()

	/**
	 * A property the schema does not declare leaves the link as the request gave it.
	 *
	 * @return void
	 */
	public function testUndeclaredPropertyLeavesTheLinkAsRequested(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $name, $default = null) => ['property' => 'x', 'type' => 'asked'][$name] ?? $default
		);
		$this->relations->method('declarationFor')->willReturn(null);
		$this->relations->method('inherit')->willReturn(['data' => [], 'inherited' => []]);
		$this->objectService->method('saveObject')->willReturn(new ObjectEntity());

		$result = $this->deriverFor()->derive(new ObjectDerivation($this->source(), 'cases', 'case'), []);

		self::assertSame(['entry' => null, 'type' => 'asked', 'inherits' => []], $result['link']);
	}//end testUndeclaredPropertyLeavesTheLinkAsRequested()
}//end class
