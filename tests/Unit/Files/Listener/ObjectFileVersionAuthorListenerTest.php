<?php

/**
 * ObjectFileVersionAuthorListenerTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Listener
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-nextcloud-office-opens-an-objects-document-by-the-object-rule-req-ofoa-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Listener;

use OCA\OpenRegister\Files\Listener\ObjectFileVersionAuthorListener;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCP\EventDispatcher\Event;
use OCP\Files\Events\Node\NodeWrittenEvent;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\Node;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\AbstractLogger;

/**
 * A write to an object's file names its writer on the new version.
 */
#[RunTestsInSeparateProcesses]
class ObjectFileVersionAuthorListenerTest extends TestCase {

	private const MANAGER = 'OCA\Files_Versions\Versions\IVersionManager';

	private const OBJECT_FILE = '/openregister/files/Open Registers/Zaken/zaak-1/report.odt';

	/**
	 * Every user the session was switched to, in order.
	 *
	 * @var list<string>
	 */
	private array $switches = [];

	/**
	 * The user the session holds now.
	 *
	 * @var IUser|null
	 */
	private ?IUser $active = null;

	/**
	 * Services the container hands out, by id.
	 *
	 * @var array<string,mixed>
	 */
	private array $services = [];

	/**
	 * The openregister account, or null when it does not exist.
	 *
	 * @var IUser|null
	 */
	private ?IUser $account = null;

	/**
	 * Recorded log lines.
	 *
	 * @var list<string>
	 */
	public array $logLines = [];

	/**
	 * Declare the manager interface as files_versions does, and start as the editor.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		if (interface_exists(self::MANAGER) === false) {
			eval('namespace OCA\Files_Versions\Versions; interface IVersionManager {}');
		}

		$this->active  = $this->user(uid: 'behandelaar');
		$this->account = $this->user(uid: 'openregister');
	}//end setUp()

	/**
	 * A user with a uid.
	 *
	 * @param string $uid The uid.
	 *
	 * @return IUser
	 */
	private function user(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		return $user;
	}//end user()

	/**
	 * A file at a path.
	 *
	 * @param string $path The path.
	 *
	 * @return File
	 */
	private function file(string $path): File {
		$file = $this->createMock(File::class);
		$file->method('getPath')->willReturn($path);
		$file->method('getMTime')->willReturn(1700000000);
		$file->method('getId')->willReturn(224);
		return $file;
	}//end file()

	/**
	 * A fake versions manager that records who stamped what, as whom.
	 *
	 * @param \Throwable|null $fails What setMetadataValue() throws, if anything.
	 *
	 * @return object
	 */
	private function manager(?\Throwable $fails=null): object {
		$test = $this;
		return new class ($test, $fails) {
			/**
			 * Recorded stamps.
			 *
			 * @var list<string>
			 */
			public array $stamps = [];

			public function __construct(private readonly ObjectFileVersionAuthorListenerTest $test, private readonly ?\Throwable $fails) {
			}

			public function getRevision(Node $node): int {
				return $node->getMTime();
			}

			public function setMetadataValue(Node $node, int $revision, string $key, string $value): void {
				if ($this->fails !== null) {
					throw $this->fails;
				}

				$this->stamps[] = $revision . ' ' . $key . '=' . $value . ' as ' . $this->test->activeUid();
			}
		};
	}//end manager()

	/**
	 * The uid the session holds now.
	 *
	 * @return string|null
	 */
	public function activeUid(): ?string {
		return $this->active?->getUID();
	}//end activeUid()

	/**
	 * The listener over the current fakes.
	 *
	 * @return ObjectFileVersionAuthorListener
	 */
	private function listener(): ObjectFileVersionAuthorListener {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnCallback(fn (): ?IUser => $this->active);
		$session->method('setVolatileActiveUser')->willReturnCallback(
			function (?IUser $user): void {
				$this->active     = $user;
				$this->switches[] = (string)$user?->getUID();
			}
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id): mixed {
				$service = ($this->services[$id] ?? null);
				if ($service instanceof \Throwable) {
					throw $service;
				}

				return $service;
			}
		);
		$test   = $this;
		$logger = new class ($test) extends AbstractLogger {
			public function __construct(private readonly ObjectFileVersionAuthorListenerTest $test) {
			}

			public function log($level, \Stringable|string $message, array $context=[]): void {
				$this->test->logLines[] = $level . ': ' . $message;
			}
		};

		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(fn (string $uid): ?IUser => $uid === 'openregister' ? $this->account : null);

		return new ObjectFileVersionAuthorListener(userSession: $session, userManager: $users, container: $container, logger: $logger);
	}//end listener()

	/**
	 * An Office save of an object's file names the editor on the new version,
	 * written as the openregister account, and the editor is back afterwards.
	 *
	 * @return void
	 */
	public function testTheWriterIsRecordedAsTheVersionAuthor(): void {
		$manager = $this->manager();
		$this->services[self::MANAGER] = $manager;

		$this->listener()->handle(new NodeWrittenEvent($this->file(path: self::OBJECT_FILE)));

		self::assertSame(['1700000000 author=behandelaar as openregister'], $manager->stamps);
		self::assertSame(['openregister', 'behandelaar'], $this->switches);
		self::assertSame('behandelaar', $this->activeUid());
		self::assertSame([], $this->logLines);
	}//end testTheWriterIsRecordedAsTheVersionAuthor()

	/**
	 * Writes the listener leaves alone: another event, a folder, nobody signed
	 * in, the openregister account itself, a file outside its home, no
	 * versions manager, and no openregister account.
	 *
	 * @return void
	 */
	public function testWritesItLeavesAlone(): void {
		$manager = $this->manager();
		$this->services[self::MANAGER] = $manager;
		$listener = $this->listener();

		$listener->handle(new Event());
		$listener->handle(new NodeWrittenEvent($this->createMock(Folder::class)));
		$listener->handle(new NodeWrittenEvent($this->file(path: '/behandelaar/files/report.odt')));

		$this->active = $this->user(uid: 'openregister');
		$listener->handle(new NodeWrittenEvent($this->file(path: self::OBJECT_FILE)));

		$this->active = null;
		$listener->handle(new NodeWrittenEvent($this->file(path: self::OBJECT_FILE)));

		$this->active = $this->user(uid: 'behandelaar');
		$this->services[self::MANAGER] = null;
		$listener->handle(new NodeWrittenEvent($this->file(path: self::OBJECT_FILE)));

		$this->services[self::MANAGER] = new \RuntimeException('files_versions is disabled');
		$listener->handle(new NodeWrittenEvent($this->file(path: self::OBJECT_FILE)));

		$this->services[self::MANAGER] = $manager;
		$this->account = null;
		$listener->handle(new NodeWrittenEvent($this->file(path: self::OBJECT_FILE)));

		self::assertSame([], $manager->stamps);
		self::assertSame([], $this->switches);
		self::assertSame([], $this->logLines);
	}//end testWritesItLeavesAlone()

	/**
	 * A version that cannot be stamped is logged and the editor is back in the session.
	 *
	 * @return void
	 */
	public function testAFailedStampIsLoggedAndTheWriterRestored(): void {
		$this->services[self::MANAGER] = $this->manager(fails: new \RuntimeException('no version row'));

		$this->listener()->handle(new NodeWrittenEvent($this->file(path: self::OBJECT_FILE)));

		self::assertSame(['openregister', 'behandelaar'], $this->switches);
		self::assertSame('behandelaar', $this->activeUid());
		self::assertSame(['info: [ObjectFileVersionAuthorListener] Could not record the author of a version: no version row'], $this->logLines);
	}//end testAFailedStampIsLoggedAndTheWriterRestored()

	/**
	 * Without the files_versions app (its manager interface unknown) the
	 * container is never asked and nothing is stamped.
	 *
	 * @return void
	 */
	public function testWithoutTheVersionsAppNothingIsStamped(): void {
		$manager = $this->manager();
		$this->services[self::MANAGER] = $manager;
		$asked = [];
		FunctionShadow::override(
			'interface_exists',
			static function (array $args, callable $real) use (&$asked): bool {
				$asked[] = $args[0];
				return false;
			}
		);

		try {
			$this->listener()->handle(new NodeWrittenEvent($this->file(path: self::OBJECT_FILE)));
		} finally {
			FunctionShadow::reset();
		}

		self::assertSame([self::MANAGER], $asked);
		self::assertSame([], $manager->stamps);
		self::assertSame([], $this->switches);
		self::assertSame([], $this->logLines);
	}//end testWithoutTheVersionsAppNothingIsStamped()
}//end class
