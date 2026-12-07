<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Listener\LifecycleDeclaration;
use OCA\OpenRegister\Listener\LifecycleEdit;
use OCA\OpenRegister\Listener\LifecycleEditReader;
use OCA\OpenRegister\Listener\SchemaFlowImportListener;
use OCA\OpenRegister\Service\Lifecycle\LifecycleTransitionResolverInterface;
use OCA\OpenRegister\Service\Lifecycle\SchemaReading;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Public methods other code calls directly, without the event that usually reaches them:
 * SchemaFlowImportListener::importFor (the configuration import of an unchanged schema)
 * and LifecycleEditReader::namesTransition.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-an-import-of-an-unchanged-schema-still-installs-what-it-declares
 * @spec openspec/specs/object-lifecycle/spec.md
 */
class ImportForAndNamesTransitionDirectTest extends TestCase {
	/** @var array<int, Flow> */
	private array $inserted = [];

	/** @var array<int, Flow> */
	private array $updated = [];

	private function importer(array $existing = [], ?LoggerInterface $logger = null, int $searches = -1): SchemaFlowImportListener {
		$mapper = $this->createMock(FlowMapper::class);
		$find = $mapper->expects($searches < 0 ? $this->any() : $this->exactly($searches))->method('findAllFlows');
		$find->willReturn($existing);
		$mapper->method('insert')->willReturnCallback(function (Flow $f): Flow {
			$this->inserted[] = $f;
			return $f;
		});
		$mapper->method('update')->willReturnCallback(function (Flow $f): Flow {
			$this->updated[] = $f;
			return $f;
		});
		return new SchemaFlowImportListener($mapper, $logger ?? new \Psr\Log\NullLogger());
	}//end importer()

	private function schema(?array $configuration, string $slug = 'case'): Schema {
		$schema = new Schema();
		$schema->setSlug($slug);
		$schema->setConfiguration($configuration);
		return $schema;
	}//end schema()

	public function testImportForInstallsEveryDeclarationWithoutAnEvent(): void {
		$this->importer()->importFor($this->schema([SchemaFlowImportListener::ANNOTATION_KEY => [
			['name' => '  Triage ', 'nodes' => [], 'edges' => []],
			['name' => 'Close', 'app' => 'dossiq', 'nodes' => [], 'edges' => []],
		]]));

		$this->assertSame(['Triage', 'Close'], array_map(static fn (Flow $f) => $f->getName(), $this->inserted));
		$this->assertSame(['openregister', 'dossiq'], array_map(static fn (Flow $f) => $f->getApp(), $this->inserted));
		$this->assertSame(['case', 'case'], array_map(static fn (Flow $f) => $f->getTriggerSchema(), $this->inserted));
	}//end testImportForInstallsEveryDeclarationWithoutAnEvent()

	public function testImportForWithNothingDeclaredSearchesNothing(): void {
		$this->importer([], null, 0)->importFor($this->schema(null));
		$this->importer([], null, 0)->importFor($this->schema([]));
		$this->importer([], null, 0)->importFor($this->schema([SchemaFlowImportListener::ANNOTATION_KEY => []]));
		$this->importer([], null, 0)->importFor($this->schema([SchemaFlowImportListener::ANNOTATION_KEY => 'not a list']));
		$this->assertSame([], $this->inserted);
	}//end testImportForWithNothingDeclaredSearchesNothing()

	public function testImportForSkipsEntriesThatAreNoDeclaration(): void {
		$this->importer([], null, 1)->importFor($this->schema([SchemaFlowImportListener::ANNOTATION_KEY => [
			'just a string',
			42,
			['name' => 'Real', 'nodes' => [], 'edges' => []],
		]]));
		$this->assertCount(1, $this->inserted);
		$this->assertSame('Real', $this->inserted[0]->getName());
	}//end testImportForSkipsEntriesThatAreNoDeclaration()

	public function testImportForLogsAFailedDeclarationWithTheSchemaSlugAndGoesOn(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->logicalAnd(
				$this->stringContains('on schema "permit"'),
				$this->stringContains('a declared flow needs a name')
			),
			$this->anything()
		);
		$this->importer([], $logger)->importFor($this->schema([SchemaFlowImportListener::ANNOTATION_KEY => [
			['name' => '   '],
			['name' => 'After', 'nodes' => [], 'edges' => []],
		]], 'permit'));
		$this->assertSame(['After'], array_map(static fn (Flow $f) => $f->getName(), $this->inserted));
	}//end testImportForLogsAFailedDeclarationWithTheSchemaSlugAndGoesOn()

	public function testImportForMatchesAnExistingFlowOnNameAndTriggerSchema(): void {
		$sameNameOtherSchema = new Flow();
		$sameNameOtherSchema->setName('Triage');
		$sameNameOtherSchema->setTriggerSchema('permit');
		$match = new Flow();
		$match->setName('Triage');
		$match->setTriggerSchema('case');

		$this->importer([$sameNameOtherSchema, $match])->importFor($this->schema([SchemaFlowImportListener::ANNOTATION_KEY => [
			['name' => 'Triage', 'nodes' => [['id' => 'n']], 'edges' => []],
		]]));

		$this->assertSame([], $this->inserted);
		$this->assertCount(1, $this->updated);
		$this->assertSame($match, $this->updated[0]);
		$this->assertSame([['id' => 'n']], $match->getNodes());
	}//end testImportForMatchesAnExistingFlowOnNameAndTriggerSchema()

	private function edit(string $uuid): LifecycleEdit {
		$stored = new ObjectEntity();
		$stored->setUuid($uuid);
		$incoming = new ObjectEntity();
		$incoming->setUuid($uuid);
		return new LifecycleEdit(new ObjectUpdatingEvent($incoming, $stored), $stored, new LifecycleDeclaration(new Schema(), ['field' => 'status']));
	}//end edit()

	public function testNamesTransitionAsksTheResolverForTheEditsUuid(): void {
		$resolver = $this->createMock(LifecycleTransitionResolverInterface::class);
		$resolver->method('namesTransition')->willReturnCallback(static fn (string $uuid): bool => $uuid === 'named');
		$reader = new LifecycleEditReader(new SchemaReading($this->createMock(SchemaMapperInterface::class), $this->createMock(LoggerInterface::class)), $resolver);

		$this->assertTrue($reader->namesTransition($this->edit('named')));
		$this->assertFalse($reader->namesTransition($this->edit('other')));
	}//end testNamesTransitionAsksTheResolverForTheEditsUuid()

	/**
	 * Whether an edit moves off the declared transitions is the resolver's answer for the edit's uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
	 */
	public function testMovesOffTheEdgesAsksTheResolverForTheEditsUuid(): void {
		$resolver = $this->createMock(LifecycleTransitionResolverInterface::class);
		$resolver->expects($this->exactly(2))->method('movesOffTheEdges')->willReturnCallback(static fn (string $uuid): bool => $uuid === 'strict');
		$resolver->expects($this->never())->method('namesTransition');
		$reader = new LifecycleEditReader(new SchemaReading($this->createMock(SchemaMapperInterface::class), $this->createMock(LoggerInterface::class)), $resolver);

		$this->assertTrue($reader->movesOffTheEdges($this->edit('strict')));
		$this->assertFalse($reader->movesOffTheEdges($this->edit('free')));
	}//end testMovesOffTheEdgesAsksTheResolverForTheEditsUuid()
}//end class
