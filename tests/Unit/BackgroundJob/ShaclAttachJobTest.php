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
use OCA\OpenRegister\Service\Shacl\ShaclAttachOutcome;
use OCA\OpenRegister\Service\Shacl\ShaclAttachPending;
use OCA\OpenRegister\Service\Shacl\ShaclAttachRun;
use OCA\OpenRegister\Service\Shacl\ShaclAttachStep;
use OCA\OpenRegister\Service\Shacl\ShapesAttachRequest;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * A large shapes document is attached in the background, and the pending
 * record is cleared or carries the refusal (shacl-validation design 7).
 *
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
#[CoversClass(\OCA\OpenRegister\BackgroundJob\ShaclAttachJob::class)]
#[CoversClass(\OCA\OpenRegister\Service\Shacl\ShaclAttachRun::class)]
#[CoversClass(\OCA\OpenRegister\Service\Shacl\ShaclAttachStep::class)]
#[CoversClass(\OCA\OpenRegister\Service\Shacl\ShaclAttachOutcome::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ShaclConfigurationException::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class ShaclAttachJobTest extends TestCase
{

	/**
	 * The attach request the step calls.
	 *
	 * @var ShapesAttachRequest&MockObject
	 */
	private ShapesAttachRequest&MockObject $request;

	/**
	 * The pending store.
	 *
	 * @var ShaclAttachPending&MockObject
	 */
	private ShaclAttachPending&MockObject $pending;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->request = $this->createMock(type: ShapesAttachRequest::class);
		$this->pending = $this->createMock(type: ShaclAttachPending::class);
		$this->logger  = $this->createMock(type: LoggerInterface::class);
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
		$schemas = $this->createMock(type: SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);

		$run = new ShaclAttachRun(
			step: new ShaclAttachStep(schemas: $schemas, request: $this->request),
			outcome: new ShaclAttachOutcome(pending: $this->pending, logger: $this->logger)
		);
		$job = new ShaclAttachJob(time: $this->createMock(type: ITimeFactory::class), attachRun: $run);
		(new ReflectionMethod($job, 'run'))->invoke($job, $argument);
	}//end runJob()

	/**
	 * A successful attach goes in now, whatever its size, with the job's options, and clears the state.
	 *
	 * @return void
	 */
	public function testTheAttachRunsAndClearsThePendingState(): void {
		$this->request->expects($this->once())->method('attachUrl')
			->with(
				$this->isInstanceOf(className: Schema::class),
				['inline' => true, 'schemaId' => 7, 'url' => 'https://example.org/s.ttl', 'provider' => 'ggm', 'userId' => 'admin']
			)
			->willReturn(['queued' => false, 'schema' => new Schema()]);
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
		$this->request->method('attachUrl')->willThrowException(
			new ShaclConfigurationException(errorCode: 'shapes_no_target', why: ['message' => 'No shape targets it.', 'detail' => ['classIri' => 'https://example.org/P']])
		);
		$this->pending->expects($this->never())->method('clear');
		$this->pending->expects($this->once())->method('failed')
			->with(7, ['error' => 'shapes_no_target', 'message' => 'No shape targets it.', 'detail' => ['classIri' => 'https://example.org/P']]);

		$this->runJob(argument: ['schemaId' => 7, 'url' => 'https://example.org/s.ttl']);
	}//end testARefusalIsRecorded()

	/**
	 * A fetch refusal is recorded with its own code and without the exception it wraps.
	 *
	 * @return void
	 */
	public function testAFetchRefusalIsRecorded(): void {
		$this->request->method('attachUrl')->willThrowException(
			new SchemaFetchException(record: ['errorCode' => 'unsafe_url', 'httpStatus' => 422, 'message' => 'Not a public address.', 'detail' => ['url' => 'http://10.0.0.1/']])
		);
		$this->pending->expects($this->once())->method('failed')
			->with(7, ['error' => 'unsafe_url', 'message' => 'Not a public address.', 'detail' => ['url' => 'http://10.0.0.1/']]);

		$this->runJob(argument: ['schemaId' => 7, 'url' => 'http://10.0.0.1/']);
	}//end testAFetchRefusalIsRecorded()

	/**
	 * Any other failure is logged, and the pending record says the log has the reason.
	 *
	 * @return void
	 */
	public function testAFailureIsLoggedAndRecorded(): void {
		$this->request->method('attachUrl')->willThrowException(new RuntimeException('database gone'));
		$this->logger->expects($this->once())->method('error');
		$this->pending->expects($this->once())->method('failed')
			->with(7, $this->callback(callback: static fn (array $refusal): bool => $refusal['error'] === 'shapes_attach_failed'));

		$this->runJob(argument: ['schemaId' => 7, 'url' => 'https://example.org/s.ttl']);
	}//end testAFailureIsLoggedAndRecorded()

	/**
	 * Arguments without a schema or URL are logged and do nothing else.
	 *
	 * @return void
	 */
	public function testMissingArgumentsDoNothing(): void {
		$this->request->expects($this->never())->method('attachUrl');
		$this->pending->expects($this->never())->method('failed');
		$this->logger->expects($this->once())->method('error');

		$this->runJob(argument: ['url' => 'https://example.org/s.ttl']);
	}//end testMissingArgumentsDoNothing()
}//end class
