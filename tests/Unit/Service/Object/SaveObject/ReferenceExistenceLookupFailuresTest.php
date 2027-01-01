<?php

/**
 * ReferenceExistence when the target schema has gone between resolving its id
 * and reading it (the raw reference names the refusal), and when the object
 * lookup itself fails (the failure is not swallowed as "not found").
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\ObjectLookupFailedException;
use OCA\OpenRegister\Exception\ReferenceValidationException;
use OCA\OpenRegister\Service\Object\SaveObject\ReferenceCheck;
use OCA\OpenRegister\Service\Object\SaveObject\ReferenceEvents;
use OCA\OpenRegister\Service\Object\SaveObject\ReferenceExistence;
use OCA\OpenRegister\Service\Object\SaveObject\SaveCallStack;
use OCA\OpenRegister\Service\Object\SaveObject\SaveLookups;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\EventDispatcher\IEventDispatcher;
use OCA\OpenRegister\Formats\UuidFormat;
use OCA\OpenRegister\Service\Object\SaveObject\ReferenceText;
use OCA\OpenRegister\Event\AbstractReferenceValidationEvent;
use OCA\OpenRegister\Exception\BrokenReference;
use OCA\OpenRegister\Exception\ValidationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Throwable;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(ReferenceExistence::class)]
#[UsesClass(ValidationException::class)]
#[UsesClass(ReferenceValidationException::class)]
#[UsesClass(BrokenReference::class)]
#[UsesClass(AbstractReferenceValidationEvent::class)]
#[UsesClass(SaveLookups::class)]
#[UsesClass(SaveCallStack::class)]
#[UsesClass(ReferenceText::class)]
#[UsesClass(ReferenceEvents::class)]
#[UsesClass(UuidFormat::class)]
#[UsesClass(Schema::class)]
#[UsesClass(ObjectLookupFailedException::class)]
#[UsesClass(ReferenceCheck::class)]
final class ReferenceExistenceLookupFailuresTest extends TestCase {

	/**
	 * The existence check over a schema store and an object finder.
	 *
	 * @param SchemaMapperInterface      $schemas The schemas.
	 * @param MagicObjectFinderInterface $finder  The objects.
	 *
	 * @return ReferenceExistence
	 */
	private function existence(SchemaMapperInterface $schemas, MagicObjectFinderInterface $finder): ReferenceExistence {
		return new ReferenceExistence(
			new SaveLookups($schemas, $this->createMock(RegisterMapperInterface::class)),
			new SaveCallStack(),
			$finder,
			new ReferenceEvents($this->createMock(IEventDispatcher::class), new NullLogger())
		);
	}//end existence()

	/**
	 * A reference to `melding` from property `meldingen`.
	 *
	 * @return ReferenceCheck
	 */
	private static function check(): ReferenceCheck {
		$check = new ReferenceCheck();
		$check->propertyName = 'meldingen';
		$check->uuid = 'm-404';
		$check->schemaRef = 'melding';
		return $check;
	}//end check()

	public function testATargetSchemaGoneOnReadLeavesTheRawReferenceInTheRefusal(): void {
		// The slug lookup answers a schema whose id then no longer reads back.
		$found = $this->createMock(Schema::class);
		$ids = [5, 6];
		$found->method('__call')->willReturnCallback(
			static function (string $method) use (&$ids): mixed {
				return match ($method) {
					'getId' => (array_shift($ids) ?? 6),
					'getSlug' => 'melding',
					default => null,
				};
			}
		);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findAll')->willReturn([]);
		$schemas->method('find')->willReturnCallback(
			static function (int|string $id) use ($found): Schema {
				if ($id === 'melding') {
					return $found;
				}

				throw new DoesNotExistException('schema ' . $id . ' is gone');
			}
		);
		$finder = $this->createMock(MagicObjectFinderInterface::class);
		$finder->method('find')->willThrowException(new DoesNotExistException('no object'));

		try {
			$this->existence($schemas, $finder)->assertExists(check: self::check());
			$this->fail('A missing object must be refused.');
		} catch (ReferenceValidationException $e) {
			$this->assertSame('melding', $e->getTargetSchemaSlug());
		}
	}//end testATargetSchemaGoneOnReadLeavesTheRawReferenceInTheRefusal()

	public function testAFailedObjectLookupIsRethrown(): void {
		$schema = new Schema();
		$schema->setId(5);
		$schema->setSlug('melding');
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findAll')->willReturn([$schema]);
		$failure = new ObjectLookupFailedException('magic table unreadable');
		$finder = $this->createMock(MagicObjectFinderInterface::class);
		$finder->method('find')->willThrowException($failure);

		try {
			$this->existence($schemas, $finder)->assertExists(check: self::check());
			$this->fail('A failed lookup must not pass as found or missing.');
		} catch (Throwable $e) {
			$this->assertSame($failure, $e);
		}
	}//end testAFailedObjectLookupIsRethrown()
}//end class
