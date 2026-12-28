<?php

/**
 * Unit tests for ExtendReferenceReader.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-rule-parity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Flow\Nodes\ExtendReferenceReader;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\WriteCauseLookup;
use OCA\OpenRegister\Tests\Support\RealObjectEntity;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Flow\Nodes\ExtendReferenceReader
 * @uses \OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation
 * @uses \OCA\OpenRegister\Service\WriteCauseLookup
 * @uses \OCA\OpenRegister\Service\CauseFrame
 * @uses \OCA\OpenRegister\Service\WriteCause
 * @uses \OCA\OpenRegister\Db\ObjectEntity
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 * @uses \OCA\OpenRegister\Contract\ObjectFindOptions
 */
class ExtendReferenceReaderTest extends TestCase {

	private const KNOWN = 'f1c4a7e0-0000-4000-8000-00000000000a';

	private const OTHER = 'f1c4a7e0-0000-4000-8000-00000000000b';

	/**
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface $objects;

	private ExtendReferenceReader $reader;

	/**
	 * The uids the reads ran as, in order.
	 *
	 * @var list<string>
	 */
	private array $actedAs = [];

	/**
	 * The identifiers read, in order.
	 *
	 * @var list<string>
	 */
	private array $read = [];

	protected function setUp(): void {
		parent::setUp();
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->objects->method('runAs')->willReturnCallback(
			function (IUser $user, callable $operation) {
				$this->actedAs[] = $user->getUID();
				return $operation();
			}
		);
		$this->objects->method('find')->willReturnCallback(
			function (string $id, ?ObjectFindOptions $options = null): ObjectEntity {
				$this->read[] = $id;
				if (in_array($id, [self::KNOWN, self::OTHER], true) === false) {
					throw new DoesNotExistException('Object not found');
				}

				return RealObjectEntity::fromSerialised(['id' => $id, 'name' => 'object ' . substr($id, -1)]);
			}
		);

		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(
			function (string $uid): ?IUser {
				if ($uid === 'nobody') {
					return null;
				}

				$user = $this->createMock(IUser::class);
				$user->method('getUID')->willReturn($uid);
				$user->method('isEnabled')->willReturn($uid !== 'gone');
				return $user;
			}
		);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));

		$this->reader = new ExtendReferenceReader(
			objects: $this->objects,
			userManager: $users,
			presentation: new FlowNodePresentation(l10n: $l10n, urls: $this->createMock(IURLGenerator::class)),
			lookups: new WriteCauseLookup()
		);
	}//end setUp()

	public function testOwnerIsTheEnabledRunAsAccountTrimmed(): void {
		$owner = $this->reader->owner(context: ['runAs' => '  alice ']);

		$this->assertSame('alice', $owner->getUID());
	}

	/**
	 * @return array<string, array{0: array, 1: string}>
	 */
	public static function unusableContexts(): array {
		return [
			'no runAs'       => [[], 'no acting identity'],
			'blank runAs'    => [['runAs' => '  '], 'no acting identity'],
			'not text'       => [['runAs' => 42], 'no acting identity'],
			'unknown user'   => [['runAs' => 'nobody'], '"nobody"'],
			'disabled user'  => [['runAs' => 'gone'], '"gone"'],
		];
	}

	#[DataProvider('unusableContexts')]
	public function testOwnerRefusesAnUnusableIdentity(array $context, string $expected): void {
		try {
			$this->reader->owner(context: $context);
			$this->fail('An unusable acting identity must be refused.');
		} catch (RuntimeException $e) {
			$this->assertStringContainsString($expected, $e->getMessage());
		}
	}

	public function testOneReferenceBecomesTheObjectReadAsTheOwner(): void {
		$owner  = $this->reader->owner(context: ['runAs' => 'alice']);
		$object = $this->reader->extend(owner: $owner, value: ' ' . self::KNOWN . ' ', property: 'doc');

		$this->assertSame(self::KNOWN, $object['id'] ?? null);
		$this->assertSame('object a', $object['name'] ?? null);
		$this->assertSame([self::KNOWN], $this->read);
		$this->assertSame(['alice'], $this->actedAs);
	}

	public function testAUrlNamesItsObjectByItsLastPathSegment(): void {
		$owner  = $this->reader->owner(context: ['runAs' => 'alice']);
		$object = $this->reader->extend(owner: $owner, value: 'https://example.com/api/objects/' . self::OTHER . '/', property: 'doc');

		$this->assertSame(self::OTHER, $object['id'] ?? null);
		$this->assertSame([self::OTHER], $this->read);
	}

	public function testAListOfReferencesKeepsItsOrder(): void {
		$owner   = $this->reader->owner(context: ['runAs' => 'alice']);
		$objects = $this->reader->extend(owner: $owner, value: [self::OTHER, self::KNOWN], property: 'docs');

		$this->assertSame([self::OTHER, self::KNOWN], array_map(static fn (array $o) => $o['id'] ?? null, $objects));
	}

	public function testAnUnreadableReferenceNamesTheObjectAndTheField(): void {
		$owner = $this->reader->owner(context: ['runAs' => 'alice']);

		try {
			$this->reader->extend(owner: $owner, value: 'missing-id', property: 'doc');
			$this->fail('A reference that cannot be read must fail the step.');
		} catch (RuntimeException $e) {
			$this->assertStringContainsString('"missing-id"', $e->getMessage());
			$this->assertStringContainsString('"doc"', $e->getMessage());
			$this->assertStringContainsString('Object not found', $e->getMessage());
			$this->assertInstanceOf(DoesNotExistException::class, $e->getPrevious());
		}
	}
}//end class
