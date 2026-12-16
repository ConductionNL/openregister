<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\BackgroundJob\FileTextExtractionJob;
use OCA\OpenRegister\Kernel\Contracts\DocumentStoreRootInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\ManagedFilesInterface;
use OCA\OpenRegister\Listener\FileChangeListener;
use OCA\OpenRegister\Service\File\DocumentStore;
use OCA\OpenRegister\Service\SettingsService;
use OCA\OpenRegister\Files\Service\TextExtractionService;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use OCP\Files\Events\Node\NodeCreatedEvent;
use OCP\Files\File;
use OCP\Files\Folder;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class FileChangeListenerTest extends TestCase {
	private FileChangeListener $listener;
	private TextExtractionService&MockObject $textExtractSvc;
	private SettingsService&MockObject $settingsService;
	private IJobList&MockObject $jobList;
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		parent::setUp();
		$this->textExtractSvc = $this->createMock(TextExtractionService::class);
		$this->settingsService = $this->createMock(SettingsService::class);
		$this->jobList = $this->createMock(IJobList::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		// Reset static cache between tests.
		$ref = new \ReflectionProperty(FileChangeListener::class, 'cachedExtractScope');
		$ref->setAccessible(true);
		$ref->setValue(null, null);

		$ref2 = new \ReflectionProperty(FileChangeListener::class, 'cachedExtractionMode');
		$ref2->setAccessible(true);
		$ref2->setValue(null, null);

		$this->listener = new FileChangeListener(
			$this->settingsService,
			$this->jobList,
			$this->logger,
		);
	}

	public function testHandleIgnoresNonFileEvents(): void {
		$event = $this->createMock(Event::class);

		$this->jobList->expects($this->never())
			->method('add');

		$this->listener->handle($event);
	}

	public function testHandleIgnoresFolderNodes(): void {
		$folder = $this->createMock(Folder::class);
		$event = $this->createMock(NodeCreatedEvent::class);
		$event->method('getNode')->willReturn($folder);

		$this->jobList->expects($this->never())
			->method('add');

		$this->listener->handle($event);
	}

	public function testHandleSkipsWhenScopeIsNone(): void {
		$file = $this->createMock(File::class);
		$file->method('getPath')->willReturn('/admin/files/Open Registers/test.txt');
		$file->method('getId')->willReturn(42);
		$file->method('getName')->willReturn('test.txt');

		$event = $this->createMock(NodeCreatedEvent::class);
		$event->method('getNode')->willReturn($file);

		$this->settingsService->method('getFileSettingsOnly')
			->willReturn(['extractionScope' => 'none', 'extractionMode' => 'background']);

		$this->jobList->expects($this->never())
			->method('add');

		$this->listener->handle($event);
	}

	public function testHandleSkipsAnonymizedFiles(): void {
		$file = $this->createMock(File::class);
		$file->method('getPath')->willReturn('/admin/files/Open Registers/doc_anonymized.pdf');
		$file->method('getId')->willReturn(42);
		$file->method('getName')->willReturn('doc_anonymized.pdf');

		$event = $this->createMock(NodeCreatedEvent::class);
		$event->method('getNode')->willReturn($file);

		$this->settingsService->method('getFileSettingsOnly')
			->willReturn(['extractionScope' => 'all', 'extractionMode' => 'background']);

		$this->jobList->expects($this->never())
			->method('add');

		$this->listener->handle($event);
	}

	public function testHandleQueuesBackgroundJobForOpenRegisterFile(): void {
		$file = $this->createMock(File::class);
		$file->method('getPath')->willReturn('/admin/files/Open Registers/test.pdf');
		$file->method('getId')->willReturn(42);
		$file->method('getName')->willReturn('test.pdf');

		$event = $this->createMock(NodeCreatedEvent::class);
		$event->method('getNode')->willReturn($file);

		$this->settingsService->method('getFileSettingsOnly')
			->willReturn(['extractionScope' => 'objects', 'extractionMode' => 'background']);

		$this->jobList->expects($this->once())
			->method('add')
			->with(FileTextExtractionJob::class, ['file_id' => 42]);

		$this->listener->handle($event);
	}

	public function testHandleImmediateModeQueuesExtractionJob(): void {
		// OPS-14: immediate mode no longer extracts synchronously on the
		// instance-wide NodeWritten hot path — it enqueues a background job so
		// the write returns immediately.
		$file = $this->createMock(File::class);
		$file->method('getPath')->willReturn('/admin/files/Open Registers/test.pdf');
		$file->method('getId')->willReturn(42);
		$file->method('getName')->willReturn('test.pdf');

		$event = $this->createMock(NodeCreatedEvent::class);
		$event->method('getNode')->willReturn($file);

		$this->settingsService->method('getFileSettingsOnly')
			->willReturn(['extractionScope' => 'objects', 'extractionMode' => 'immediate']);

		$this->jobList->expects($this->once())
			->method('add')
			->with(
				\OCA\OpenRegister\BackgroundJob\FileTextExtractionJob::class,
				['file_id' => 42]
			);

		$this->listener->handle($event);
	}

	public function testHandleScopeObjectsSkipsNonOpenRegisterFiles(): void {
		$file = $this->createMock(File::class);
		$file->method('getPath')->willReturn('/admin/files/Documents/random.pdf');
		$file->method('getId')->willReturn(42);
		$file->method('getName')->willReturn('random.pdf');

		$event = $this->createMock(NodeCreatedEvent::class);
		$event->method('getNode')->willReturn($file);

		$this->settingsService->method('getFileSettingsOnly')
			->willReturn(['extractionScope' => 'objects', 'extractionMode' => 'background']);

		$this->jobList->expects($this->never())
			->method('add');

		$this->listener->handle($event);
	}
	public function testAFileUnderTheConfiguredDocumentRootIsManaged(): void {
		// With the managed-files port the root is read from it, so an instance that
		// renamed its document folder still has its files extracted.
		$documentStore = $this->createMock(ManagedFilesInterface::class);
		$documentStore->method('root')->willReturn('Dossierstukken');
		$listener = new FileChangeListener(
			$this->settingsService,
			$this->jobList,
			$this->logger,
			$documentStore,
		);

		$file = $this->createMock(File::class);
		$file->method('getPath')->willReturn('/admin/files/Dossierstukken/levering.pdf');
		$file->method('getId')->willReturn(43);
		$file->method('getName')->willReturn('levering.pdf');
		$event = $this->createMock(NodeCreatedEvent::class);
		$event->method('getNode')->willReturn($file);
		$this->settingsService->method('getFileSettingsOnly')
			->willReturn(['extractionScope' => 'objects', 'extractionMode' => 'background']);

		$this->jobList->expects($this->once())->method('add')
			->with(FileTextExtractionJob::class, ['file_id' => 43]);

		$listener->handle($event);
	}

	/**
	 * A matching file event whose job enqueue throws is logged once with the
	 * file id and the error, and the listener returns normally.
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#requirement-test-all-backgroundjob-command-cron-and-listener-classes
	 */
	public function testAFailingEnqueueIsLoggedAndNotThrown(): void {
		$file = $this->createMock(File::class);
		$file->method('getPath')->willReturn('/admin/files/Open Registers/test.pdf');
		$file->method('getId')->willReturn(42);
		$file->method('getName')->willReturn('test.pdf');

		$event = $this->createMock(NodeCreatedEvent::class);
		$event->method('getNode')->willReturn($file);

		$this->settingsService->method('getFileSettingsOnly')
			->willReturn(['extractionScope' => 'objects', 'extractionMode' => 'background']);
		$this->jobList->method('add')->willThrowException(new \RuntimeException('job list down'));

		$this->logger->expects($this->once())
			->method('error')
			->with(
				$this->stringContains('FileChangeListener'),
				$this->callback(
					static fn (array $context): bool => $context['file_id'] === 42 && $context['error'] === 'job list down'
				)
			);

		$this->listener->handle($event);
	}

	public function testTheRootOfAListenerWithoutTheStoreIsTheStoresDefault(): void {
		$this->assertSame(DocumentStoreRootInterface::DEFAULT_ROOT, DocumentStore::DEFAULT_ROOT);

		$file = $this->createMock(File::class);
		$file->method('getPath')->willReturn('/admin/files/' . DocumentStore::DEFAULT_ROOT . '/root.pdf');
		$file->method('getId')->willReturn(44);
		$file->method('getName')->willReturn('root.pdf');

		$event = $this->createMock(NodeCreatedEvent::class);
		$event->method('getNode')->willReturn($file);

		$this->settingsService->method('getFileSettingsOnly')
			->willReturn(['extractionScope' => 'objects', 'extractionMode' => 'background']);

		$this->jobList->expects($this->once())
			->method('add')
			->with(FileTextExtractionJob::class, ['file_id' => 44]);

		$this->listener->handle($event);
	}

	public function testTheListenerAsksTheManagedFilesPort(): void {
		$parameter = (new \ReflectionMethod(FileChangeListener::class, '__construct'))->getParameters()[3];

		$this->assertSame(ManagedFilesInterface::class, (string)$parameter->getType()?->getName());
		$this->assertTrue($parameter->allowsNull());
		$this->assertTrue($parameter->isDefaultValueAvailable());
		$this->assertNull($parameter->getDefaultValue());
	}
}
