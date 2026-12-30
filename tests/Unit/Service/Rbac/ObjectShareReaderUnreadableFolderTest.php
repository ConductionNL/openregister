<?php

/**
 * Tests for reading the shares on an object folder that cannot be resolved or whose owner cannot be read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/archive/2026-12-05-an-object-lists-its-grants-with-their-origin/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFolderLookupInterface;
use OCA\OpenRegister\Service\Rbac\ObjectShareReader;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Share\IManager;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;

/**
 * The lenient reading answers what it can; the complete reading says why it cannot.
 */
#[CoversClass(\OCA\OpenRegister\Service\Rbac\ObjectShareReader::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\FolderShareScan::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ShareGrantAttributes::class)]
final class ObjectShareReaderUnreadableFolderTest extends TestCase {

	/**
	 * Every getSharesBy() sharer asked.
	 *
	 * @var string[]
	 */
	private array $askedAs = [];

	/**
	 * The warnings logged, as [message, context].
	 *
	 * @var array<int, array{0: string, 1: array}>
	 */
	private array $warnings = [];

	/**
	 * Reset the records.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->askedAs = [];
		$this->warnings = [];
	}//end setUp()

	/**
	 * A reader whose folder lookup answers as given, over a manager that hands bea one user share.
	 *
	 * @param callable $folder Answers getObjectFolder() and getNodeById().
	 *
	 * @return ObjectShareReader The reader.
	 */
	private function reader(callable $folder): ObjectShareReader {
		$folders = $this->createMock(ObjectFolderLookupInterface::class);
		$folders->method('getObjectFolder')->willReturnCallback($folder);
		$folders->method('getNodeById')->willReturnCallback($folder);

		$share = $this->createMock(IShare::class);
		$share->method('getFullId')->willReturn('ocinternal:21');
		$share->method('getShareType')->willReturn(IShare::TYPE_USER);
		$manager = $this->createMock(IManager::class);
		$manager->method('getSharesBy')->willReturnCallback(
			function (string $sharer, int $type) use ($share): array {
				$this->askedAs[] = $sharer;
				return ($sharer === 'bea' && $type === IShare::TYPE_USER) ? [$share] : [];
			}
		);

		$warnings = &$this->warnings;
		$logger = new class($warnings) extends AbstractLogger {
			/**
			 * Constructor.
			 *
			 * @param array $warnings Where the warnings go.
			 */
			public function __construct(private array &$warnings) {
			}

			/**
			 * Keep a warning.
			 *
			 * @param mixed              $level   The level.
			 * @param string|Stringable $message The message.
			 * @param array             $context The context.
			 *
			 * @return void
			 */
			public function log($level, string|Stringable $message, array $context = []): void {
				if ($level === 'warning') {
					$this->warnings[] = [(string)$message, $context];
				}
			}
		};

		return new ObjectShareReader($folders, $manager, $logger, $this->createMock(IRootFolder::class));
	}//end reader()

	/**
	 * A folder whose owner lookup throws.
	 *
	 * @return Folder The folder.
	 */
	private function ownerUnreadable(): Folder {
		$folder = $this->createMock(Folder::class);
		$folder->method('getOwner')->willThrowException(new RuntimeException('user backend down'));

		return $folder;
	}//end ownerUnreadable()

	/**
	 * An object of bea's with a stored folder id.
	 *
	 * @return ObjectEntity The object.
	 */
	private static function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('case-7');
		$object->setOwner('bea');
		$object->setFolder('77');

		return $object;
	}//end object()

	/**
	 * A folder that cannot be resolved lists no shares and leaves a warning; core is not asked.
	 *
	 * @return void
	 */
	public function testAFolderThatCannotBeResolvedListsNothingAndSaysWhy(): void {
		$reader = $this->reader(static function (): Folder {
			throw new RuntimeException('storage offline');
		});

		$this->assertSame([], $reader->sharesOn(object: self::object(), sharers: ['bea']));
		$this->assertSame([], $this->askedAs);
		$this->assertCount(1, $this->warnings);
		$this->assertStringContainsString('Could not resolve an object folder', $this->warnings[0][0]);
		$this->assertSame('storage offline', $this->warnings[0][1]['error']);
	}//end testAFolderThatCannotBeResolvedListsNothingAndSaysWhy()

	/**
	 * An object without a folder lists no shares, and that is no warning.
	 *
	 * @return void
	 */
	public function testNoFolderListsNothingQuietly(): void {
		$reader = $this->reader(static fn (): ?Folder => null);

		$this->assertSame([], $reader->sharesOn(object: self::object(), sharers: ['bea']));
		$this->assertSame([], $this->warnings);
	}//end testNoFolderListsNothingQuietly()

	/**
	 * When the folder's owner cannot be read the lenient reading still lists what the sharers made, and asks as nobody else.
	 *
	 * @return void
	 */
	public function testTheLenientReadingListsTheSharersSharesWithoutAnOwner(): void {
		$folder = $this->ownerUnreadable();
		$reader = $this->reader(static fn (): Folder => $folder);

		$shares = $reader->sharesOn(object: self::object(), sharers: ['bea']);

		$this->assertSame(['ocinternal:21'], array_keys($shares));
		$this->assertSame('user', $shares['ocinternal:21']['type']);
		$this->assertSame(['bea'], array_values(array_unique($this->askedAs)), 'no owner reading is attempted');
	}//end testTheLenientReadingListsTheSharersSharesWithoutAnOwner()

	/**
	 * When the folder's owner cannot be read the complete reading refuses, carrying core's reason.
	 *
	 * @return void
	 */
	public function testTheCompleteReadingRefusesWhenTheOwnerCannotBeRead(): void {
		$folder = $this->ownerUnreadable();
		$reader = $this->reader(static fn (): Folder => $folder);

		try {
			$reader->completeSharesOn(object: self::object(), sharers: ['bea']);
			$this->fail('A complete reading without an owner answered');
		} catch (RuntimeException $e) {
			$this->assertSame('The owner of an object folder could not be read', $e->getMessage());
			$this->assertSame('user backend down', $e->getPrevious()?->getMessage());
		}

		$this->assertSame([], $this->askedAs);
	}//end testTheCompleteReadingRefusesWhenTheOwnerCannotBeRead()
}//end class
