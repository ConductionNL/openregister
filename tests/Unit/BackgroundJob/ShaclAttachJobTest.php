<?php

/**
 * ShaclAttachJobTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\ShaclAttachJob;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\ShaclConfigurationException;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\Shacl\ShaclAttachPending;
use OCA\OpenRegister\Service\Shacl\ShapeAttachment;
use OCA\OpenRegister\Service\Shacl\ShapesDocument;
use OCA\OpenRegister\Service\Shacl\ShapesSource;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * A large shapes document is attached in the background, and the pending
 * record is cleared or carries the refusal (shacl-validation design 7).
 *
 * @covers \OCA\OpenRegister\BackgroundJob\ShaclAttachJob
 * @uses \OCA\OpenRegister\Service\Shacl\ShapesDocument
 * @uses \OCA\OpenRegister\Db\Schema\ShaclConfigurationException
 * @uses \OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
class ShaclAttachJobTest extends TestCase
{

	/**
	 * The source.
	 *
	 * @var ShapesSource&MockObject
	 */
	private ShapesSource&MockObject $sources;

	/**
	 * The attachment.
	 *
	 * @var ShapeAttachment&MockObject
	 */
	private ShapeAttachment&MockObject $attachment;

	/**
	 * The pending store.
	 *
	 * @var ShaclAttachPending&MockObject
	 */
	private ShaclAttachPending&MockObject $pending;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->sources    = $this->createMock(ShapesSource::class);
		$this->attachment = $this->createMock(ShapeAttachment::class);
		$this->pending    = $this->createMock(ShaclAttachPending::class);
	}//end setUp()

	/**
	 * Run the job with arguments.
	 *
	 * @param mixed $argument The arguments.
	 *
	 * @return void
	 */
	private function runJob(mixed $argument): void {
		$schema = new Schema();
		$schema->setId(7);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);

		$job = new ShaclAttachJob(
			time: $this->createMock(ITimeFactory::class),
			sources: $this->sources,
			attachment: $this->attachment,
			schemas: $schemas,
			pending: $this->pending,
			logger: $this->createMock(LoggerInterface::class)
		);
		(new ReflectionMethod($job, 'run'))->invoke($job, $argument);
	}//end runJob()

	/**
	 * A successful attach fetches through the named provider, stores the slice and clears the state.
	 *
	 * @return void
	 */
	public function testTheAttachRunsAndClearsThePendingState(): void {
		$this->sources->expects($this->once())->method('fromUrl')
			->with('https://example.org/s.ttl', 'ggm', null)
			->willReturn(new ShapesDocument(body: '# shapes'));
		$this->attachment->expects($this->once())->method('attach')
			->with($this->isInstanceOf(Schema::class), $this->isInstanceOf(ShapesDocument::class), 'admin', null)
			->willReturn(new Schema());
		$this->pending->expects($this->once())->method('clear')->with(7);
		$this->pending->expects($this->never())->method('failed');

		$this->runJob(argument: ['schemaId' => 7, 'url' => 'https://example.org/s.ttl', 'provider' => 'ggm', 'userId' => 'admin']);
	}//end testTheAttachRunsAndClearsThePendingState()

	/**
	 * A refusal of the document is kept on the pending record.
	 *
	 * @return void
	 */
	public function testARefusalIsRecorded(): void {
		$this->sources->method('fromUrl')->willReturn(new ShapesDocument(body: '# shapes'));
		$this->attachment->method('attach')->willThrowException(
			new ShaclConfigurationException(errorCode: 'shapes_no_target', why: ['message' => 'No shape targets it.', 'detail' => ['classIri' => 'https://example.org/P']])
		);
		$this->pending->expects($this->never())->method('clear');
		$this->pending->expects($this->once())->method('failed')->with(7, 'shapes_no_target', 'No shape targets it.', ['classIri' => 'https://example.org/P']);

		$this->runJob(argument: ['schemaId' => 7, 'url' => 'https://example.org/s.ttl']);
	}//end testARefusalIsRecorded()

	/**
	 * A fetch refusal is recorded with its own code.
	 *
	 * @return void
	 */
	public function testAFetchRefusalIsRecorded(): void {
		$this->sources->method('fromUrl')->willThrowException(
			new SchemaFetchException(record: ['errorCode' => 'unsafe_url', 'httpStatus' => 422, 'message' => 'Not a public address.', 'detail' => ['url' => 'http://10.0.0.1/']])
		);
		$this->pending->expects($this->once())->method('failed')->with(7, 'unsafe_url', $this->anything(), ['url' => 'http://10.0.0.1/']);

		$this->runJob(argument: ['schemaId' => 7, 'url' => 'http://10.0.0.1/']);
	}//end testAFetchRefusalIsRecorded()

	/**
	 * Arguments without a schema or URL do nothing.
	 *
	 * @return void
	 */
	public function testMissingArgumentsDoNothing(): void {
		$this->sources->expects($this->never())->method('fromUrl');
		$this->pending->expects($this->never())->method('failed');

		$this->runJob(argument: ['url' => 'https://example.org/s.ttl']);
	}//end testMissingArgumentsDoNothing()
}//end class
