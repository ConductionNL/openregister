<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Anonymisation\RegisterNameReader;
use OCP\Contacts\IManager as ContactsManager;
use OCP\IAddressBook;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The reader on its own: the names of a schema's objects or of an address book's contacts,
 * trimmed and without the empty ones, and a refusal for an address book that is not there.
 */
#[CoversClass(\OCA\OpenRegister\Service\Anonymisation\RegisterNameReader::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class RegisterNameReaderTest extends TestCase {

	private const SOURCE = ['type' => 'schema', 'register' => 'brp', 'schema' => 'personen', 'nameProperty' => 'naam'];

	private function reader(ObjectOperationsInterface $objects, ?ContactsManager $contacts = null): RegisterNameReader {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectOperationsInterface::class)->willReturn($objects);

		return new RegisterNameReader(container: $container, contacts: ($contacts ?? $this->createMock(ContactsManager::class)));
	}

	private function book(string $key, string $uri, array $contacts): IAddressBook {
		$book = $this->createMock(IAddressBook::class);
		$book->method('getKey')->willReturn($key);
		$book->method('getUri')->willReturn($uri);
		$book->method('search')->willReturn($contacts);

		return $book;
	}

	public function testASchemaIsReadWithoutAccessFiltersAndWithTheLimit(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('findAll')
			->with(
				['filters' => ['register' => 'brp', 'schema' => 'personen'], 'limit' => RegisterNameReader::LIMIT],
				false,
				false
			)
			->willReturn([]);

		$this->assertSame([], $this->reader($objects)->names(self::SOURCE));
	}

	public function testTheNamePropertyOfArraysAndEntitiesIsReadTrimmedAndEmptyOnesSkipped(): void {
		$entity = new ObjectEntity();
		$entity->setObject(['naam' => '  Jan Jansen ']);

		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('findAll')->willReturn(
			[
				['naam' => 'Fatima El-Amrani'],
				$entity,
				['naam' => '   '],
				['other' => 'Geen naam'],
				'not an object',
			]
		);

		$this->assertSame(['Fatima El-Amrani', 'Jan Jansen'], $this->reader($objects)->names(self::SOURCE));
	}

	public function testAnAddressBookIsFoundByItsUriAndGivesItsFullNames(): void {
		$contacts = $this->createMock(ContactsManager::class);
		$contacts->method('getUserAddressBooks')->willReturn(
			[
				$this->book('1', 'andere', [['FN' => 'Niet Deze']]),
				$this->book('7', 'inwoners', [['FN' => ' Ana Müller '], ['FN' => ''], ['UID' => 'u-3']]),
			]
		);

		$names = $this->reader($this->createMock(ObjectOperationsInterface::class), $contacts)
			->names(['type' => 'contacts', 'addressBook' => 'inwoners']);

		$this->assertSame(['Ana Müller'], $names);
	}

	public function testAnAddressBookIsFoundByItsKey(): void {
		$contacts = $this->createMock(ContactsManager::class);
		$contacts->method('getUserAddressBooks')->willReturn([$this->book('7', 'inwoners', [['FN' => 'Piet de Vries']])]);

		$names = $this->reader($this->createMock(ObjectOperationsInterface::class), $contacts)
			->names(['type' => 'contacts', 'addressBook' => '7']);

		$this->assertSame(['Piet de Vries'], $names);
	}

	public function testAnAddressBookThatIsNotThereIsRefused(): void {
		$contacts = $this->createMock(ContactsManager::class);
		$contacts->method('getUserAddressBooks')->willReturn([$this->book('7', 'inwoners', [])]);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The address book gone is not available');

		$this->reader($this->createMock(ObjectOperationsInterface::class), $contacts)->names(['type' => 'contacts', 'addressBook' => 'gone']);
	}
}
