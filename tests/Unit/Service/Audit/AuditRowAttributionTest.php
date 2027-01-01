<?php

/**
 * AuditRowAttribution tests: the request-scoped context is resolved fail-soft,
 * and attributed entries are merged into a row's result summary without
 * dropping the keys already there.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use ArrayObject;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Service\Audit\AuditRowAttribution;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use stdClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Tests AuditRowAttribution.
 */
#[CoversClass(AuditRowAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
class AuditRowAttributionTest extends TestCase
{
	/**
	 * A context of the asked class is returned as it is.
	 *
	 * @return void
	 */
	public function testRequestContextReturnsTheContextOfTheAskedClass(): void
	{
		$context   = new ArrayObject();
		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->with(ArrayObject::class)->willReturn($context);

		$this->assertSame(expected: $context, actual: (new AuditRowAttribution())->requestContext(container: $container, class: ArrayObject::class));

	}//end testRequestContextReturnsTheContextOfTheAskedClass()

	/**
	 * A container that cannot resolve the class gives null, never an exception: an audit row must survive.
	 *
	 * @return void
	 */
	public function testRequestContextIsNullWhenTheContainerThrows(): void
	{
		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no request here'));

		$this->assertNull(actual: (new AuditRowAttribution())->requestContext(container: $container, class: ArrayObject::class));

	}//end testRequestContextIsNullWhenTheContainerThrows()

	/**
	 * Something that is not an instance of the asked class gives null.
	 *
	 * @return void
	 */
	public function testRequestContextIsNullWhenTheServiceIsOfAnotherClass(): void
	{
		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->willReturn(new stdClass());

		$this->assertNull(actual: (new AuditRowAttribution())->requestContext(container: $container, class: ArrayObject::class));

	}//end testRequestContextIsNullWhenTheServiceIsOfAnotherClass()

	/**
	 * Merging sets the new keys, overwrites a key it names and leaves every other key where it was.
	 *
	 * @return void
	 */
	public function testMergeIntoSummaryKeepsTheKeysItDoesNotName(): void
	{
		$auditTrail = new AuditTrail();
		$auditTrail->setResultSummary(['kept' => 1, 'replaced' => 'old']);

		(new AuditRowAttribution())->mergeIntoSummary(auditTrail: $auditTrail, entries: ['replaced' => 'new', 'added' => true]);

		$this->assertSame(expected: ['kept' => 1, 'replaced' => 'new', 'added' => true], actual: $auditTrail->getResultSummary());

	}//end testMergeIntoSummaryKeepsTheKeysItDoesNotName()

	/**
	 * A row without a summary gets one holding just the merged entries.
	 *
	 * @return void
	 */
	public function testMergeIntoSummaryStartsASummaryWhenThereIsNone(): void
	{
		$auditTrail = new AuditTrail();

		(new AuditRowAttribution())->mergeIntoSummary(auditTrail: $auditTrail, entries: ['purpose' => 'case-handling']);

		$this->assertSame(expected: ['purpose' => 'case-handling'], actual: $auditTrail->getResultSummary());

	}//end testMergeIntoSummaryStartsASummaryWhenThereIsNone()
}//end class
