<?php

/**
 * ReferenceValidator refusing a malformed URL on a property whose `$ref` is
 * already a bare slug: the refusal names that slug unchanged.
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
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\ReferenceValidationException;
use OCA\OpenRegister\Service\Object\SaveObject\ReferenceCheck;
use OCA\OpenRegister\Service\Object\SaveObject\ReferenceEvents;
use OCA\OpenRegister\Service\Object\SaveObject\ReferenceExistence;
use OCA\OpenRegister\Service\Object\SaveObject\ReferenceFilterGuard;
use OCA\OpenRegister\Service\Object\SaveObject\ReferencePropertyRun;
use OCA\OpenRegister\Service\Object\SaveObject\ReferenceValidator;
use OCA\OpenRegister\Service\Object\SaveObject\SaveCallStack;
use OCA\OpenRegister\Service\Object\SaveObject\SaveLookups;
use OCP\EventDispatcher\IEventDispatcher;
use OCA\OpenRegister\Db\MagicMapper\StatisticsScope;
use OCA\OpenRegister\Event\AbstractReferenceValidationEvent;
use OCA\OpenRegister\Exception\BrokenReference;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Object\SaveObject\ReferenceStrictness;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(ReferenceValidator::class)]
#[UsesClass(SaveLookups::class)]
#[UsesClass(ReferenceStrictness::class)]
#[UsesClass(ReferencePropertyRun::class)]
#[UsesClass(ReferenceFilterGuard::class)]
#[UsesClass(ReferenceExistence::class)]
#[UsesClass(ReferenceEvents::class)]
#[UsesClass(ListQuery::class)]
#[UsesClass(ValidationException::class)]
#[UsesClass(ReferenceValidationException::class)]
#[UsesClass(BrokenReference::class)]
#[UsesClass(ReferenceCheck::class)]
#[UsesClass(AbstractReferenceValidationEvent::class)]
#[UsesClass(Schema::class)]
#[UsesClass(StatisticsScope::class)]
#[UsesClass(SaveCallStack::class)]
final class ReferenceValidatorBareRefTest extends TestCase {

	public function testAMalformedUrlUnderABareRefNamesThatSlug(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findAll')->willReturn([]);
		$lookups = new SaveLookups($schemas, $this->createMock(RegisterMapperInterface::class));
		$events  = new ReferenceEvents($this->createMock(IEventDispatcher::class), new NullLogger());
		$finder  = $this->createMock(MagicObjectFinderInterface::class);
		$finder->expects($this->never())->method('find');

		$validator = new ReferenceValidator(
			new ReferenceExistence($lookups, new SaveCallStack(), $finder, $events),
			new ReferenceFilterGuard($lookups, $this->createMock(MagicMapperInterface::class)),
			$events,
			new NullLogger()
		);

		$schema = new Schema();
		$schema->setProperties(['site' => ['$ref' => 'contact', 'validateReference' => true]]);

		try {
			$validator->validate($schema, ReferencePropertyRun::forSave(data: ['site' => 'http://'], register: null));
			$this->fail('A malformed URL must be refused.');
		} catch (ReferenceValidationException $e) {
			$this->assertSame('contact', $e->getTargetSchemaSlug());
		}
	}//end testAMalformedUrlUnderABareRefNamesThatSlug()
}//end class
