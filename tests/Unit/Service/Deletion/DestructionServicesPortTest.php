<?php

/**
 * DestructionServices answers the destruction port through its scope service and recorder.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Deletion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Deletion;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Deletion\DestructionRecorder;
use OCA\OpenRegister\Service\Deletion\DestructionRefusedException;
use OCA\OpenRegister\Service\Deletion\DestructionScopeService;
use OCA\OpenRegister\Service\Deletion\DestructionServices;
use OCA\OpenRegister\Service\Deletion\RecordDestructionCommand;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Each port method calls one member of the bundle with the same arguments.
 */
final class DestructionServicesPortTest extends TestCase {

	/**
	 * Collaborator under test.
	 *
	 * @var DestructionScopeService&MockObject
	 */
	private DestructionScopeService&MockObject $scope;

	/**
	 * Collaborator under test.
	 *
	 * @var DestructionRecorder&MockObject
	 */
	private DestructionRecorder&MockObject $recorder;

	/**
	 * Collaborator under test.
	 *
	 * @var DestructionServices
	 */
	private DestructionServices $services;

	public function testPreviewAsksTheScopeService(): void {
		$object = new ObjectEntity();
		$schema = new Schema();
		$this->scope->expects($this->once())->method('preview')->with($object, $schema)->willReturn(['scope' => ['files']]);

		$this->assertSame(['scope' => ['files']], $this->services->previewDestruction(object: $object, schema: $schema));
	}

	public function testDestroyScopeCarriesOutTheScopeAndPassesItsRefusalOn(): void {
		$object = new ObjectEntity();
		$this->scope->expects($this->once())->method('destroy')->with($object, null)
			->willThrowException(new DestructionRefusedException(rule: 'scope', reason: 'held'));

		$this->expectException(DestructionRefusedException::class);
		$this->services->destroyScope(object: $object, schema: null);
	}

	public function testRecordDestructionWritesThroughTheRecorder(): void {
		$command = new RecordDestructionCommand(object: new ObjectEntity(), scope: [], rule: 'retention');
		$this->recorder->expects($this->once())->method('recordDestruction')->with($command)->willReturn(['id' => 1]);

		$this->assertSame(['id' => 1], $this->services->recordDestruction(command: $command));
	}

	protected function setUp(): void {
		$this->scope    = $this->createMock(DestructionScopeService::class);
		$this->recorder = $this->createMock(DestructionRecorder::class);
		$this->services = new DestructionServices(scope: $this->scope, recorder: $this->recorder);
	}
}
