<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Kernel\Contracts\Value\AppImport;
use OCA\OpenRegister\Service\Configuration\AppImportJobRecorder;
use OCA\OpenRegister\Service\Configuration\FinishedImportJob;
use OCA\OpenRegister\Service\Configuration\ImportHandler;
use OCA\OpenRegister\Service\Configuration\ImportRun;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;

/**
 * The helpers ImportHandler's oversized units were split into keep the behaviour of the code they came from.
 *
 * @covers \OCA\OpenRegister\Service\Configuration\ImportHandler
 * @uses \OCA\OpenRegister\Db\Configuration
 * @uses \OCA\OpenRegister\Kernel\Contracts\Value\AppImport
 * @uses \OCA\OpenRegister\Service\Configuration\ImportRun
 * @uses \OCA\OpenRegister\Service\Configuration\FinishedImportJob
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
final class ImportHandlerUnitSizeHelpersTest extends TestCase {

	private function call(?ImportHandler $handler, string $method, mixed ...$args): mixed {
		return (new ReflectionMethod(ImportHandler::class, $method))->invoke($handler, ...$args);
	}

	private function handlerWithLogger(LoggerInterface $logger): ImportHandler {
		$handler = (new ReflectionClass(ImportHandler::class))->newInstanceWithoutConstructor();
		(new \ReflectionProperty(ImportHandler::class, 'logger'))->setValue($handler, $logger);

		return $handler;
	}

	private function importRun(array $failedSchemas = []): ImportRun {
		$run = new ImportRun([], new Configuration());
		$run->result = ['failed' => ['schemas' => $failedSchemas]];

		return $run;
	}

	public function testAMissingSchemaRejectedByTheSchemaPhaseSaysWhy(): void {
		$run = $this->importRun([['slug' => 'other', 'key' => 'other', 'error' => 'no'], ['slug' => 'x', 'key' => 'person', 'error' => 'bad type']]);

		$this->assertSame('It was REJECTED by the schema import phase (bad type). ', $this->call(null, 'missingSchemaReason', $run, 'person'));
	}

	public function testAMissingSchemaNeverRejectedShouldHaveBeenCreated(): void {
		$reason = $this->call(null, 'missingSchemaReason', $this->importRun([['slug' => 'other', 'key' => 'other', 'error' => 'no']]), 'person');

		$this->assertSame('This schema should have been created in the TWO-PASS schema import phase. ', $reason);
	}

	public function testWithArrayDataKeepsTheOtherFieldsAndTurnsObjectsIntoArrays(): void {
		$import = new AppImport(appId: 'demo', data: ['info' => (object)['title' => 'Demo']], version: '1.2.0', force: true);

		$normalised = $this->call(null, 'withArrayData', $import);

		$this->assertSame(['demo', '1.2.0', true], [$normalised->appId, $normalised->version, $normalised->force]);
		$this->assertSame(['info' => ['title' => 'Demo']], $normalised->data);
	}

	public function testTheDefinitionHashIsStoredUnlessAListenerRefusedAnObject(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$handler = $this->handlerWithLogger($logger);
		$run = $this->importRun();
		$run->result['failed']['objects'] = [];
		$run->definitionHash = 'abc';

		$this->assertSame('abc', $this->call($handler, 'hashToStore', $run));

		$run->refusedByListener = true;
		$this->assertSame('', $this->call($handler, 'hashToStore', $run));
	}

	private function handlerWithRecorder(AppImportJobRecorder $recorder): ImportHandler {
		$handler = (new ReflectionClass(ImportHandler::class))->newInstanceWithoutConstructor();
		(new \ReflectionProperty(ImportHandler::class, 'importJobRecorder'))->setValue($handler, $recorder);

		return $handler;
	}

	public function testAFinishedJobIdIsReturnedOnlyWhenTheRecorderKeptIt(): void {
		$recorder = $this->createMock(AppImportJobRecorder::class);
		$recorder->method('recordFinished')->willReturnOnConsecutiveCalls(true, false);
		$handler = $this->handlerWithRecorder($recorder);
		$job = new FinishedImportJob(appId: 'demo', importJobId: 'job-1', version: '1.0.0', objectsWritten: 3);

		$this->assertSame('job-1', $this->call($handler, 'recordedJobId', $job));
		$this->assertNull($this->call($handler, 'recordedJobId', $job));
	}
}
