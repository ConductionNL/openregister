<?php

/**
 * Tests for SaveObject's @self.folder bind: which folder values are access-checked and what is stored.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\FolderAccessDeniedException;
use OCA\OpenRegister\Kernel\Contracts\Core\FolderBindingCheckInterface;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\SaveObject\FolderBind;
use OCP\Files\Folder;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

final class SaveObjectSelfFolderBindTest extends TestCase {

	/**
	 * Bind `$folder` on an object whose stored folder is `$stored`, with a check that records the folder ids it is asked
	 * about and refuses `$refused`.
	 *
	 * @param string|null        $stored  The object's stored folder.
	 * @param string             $folder  The requested folder.
	 * @param array<int, string> $asked   The folder ids the check was asked about.
	 * @param string|null        $refused A folder id the check refuses.
	 *
	 * @return ObjectEntity The object after the bind.
	 */
	private function bind(?string $stored, string $folder, array &$asked, ?string $refused = null): ObjectEntity {
		$check = $this->createMock(FolderBindingCheckInterface::class);
		$check->method('assertFolderIsAccessible')->willReturnCallback(
			function ($request) use (&$asked, $refused): Folder {
				$asked[] = $request->folderId;
				if ($request->folderId === $refused) {
					throw new FolderAccessDeniedException('denied');
				}

				return $this->createMock(Folder::class);
			}
		);

		$saveObject = (new ReflectionClass(SaveObject::class))->newInstanceWithoutConstructor();
		\Closure::bind(fn () => $this->folderManagementHandler = $check, $saveObject, SaveObject::class)();

		$object = new ObjectEntity();
		$object->setFolder($stored);
		(new ReflectionMethod(SaveObject::class, 'bindSelfFolder'))->invoke($saveObject, $object, new FolderBind(folder: $folder, actingUser: null));

		return $object;
	}//end bind()

	public function testANewNumericFolderIsCheckedAndStored(): void {
		$asked = [];

		$this->assertSame('42', $this->bind(null, '42', $asked)->getFolder());
		$this->assertSame(['42'], $asked);
	}

	public function testTheStoredFolderEchoedBackIsNotCheckedAgain(): void {
		$asked = [];

		$this->assertSame('42', $this->bind('42', '42', $asked)->getFolder());
		$this->assertSame([], $asked);
	}

	public function testANonIntegerValueIsStoredAsGivenWithoutACheck(): void {
		$asked = [];

		$this->assertSame('42.5', $this->bind(null, '42.5', $asked)->getFolder());
		$this->assertSame('legacy/path', $this->bind(null, 'legacy/path', $asked)->getFolder());
		$this->assertSame([], $asked);
	}

	public function testARefusedFolderIsNotStored(): void {
		$asked = [];

		try {
			$this->bind('7', '42', $asked, '42');
			$this->fail('A folder the user cannot read was bound.');
		} catch (FolderAccessDeniedException) {
			$this->assertSame(['42'], $asked);
		}
	}
}//end class
