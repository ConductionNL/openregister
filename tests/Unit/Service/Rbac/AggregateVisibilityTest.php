<?php

/**
 * Direct tests for AggregateVisibility: whether a summary over a property may be shown.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface;
use OCA\OpenRegister\Service\Rbac\AggregateVisibility;
use OCA\OpenRegister\Service\Rbac\ExplicitReveal;
use OCA\OpenRegister\Service\SchemaProperty;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\AggregateVisibility::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyAccessRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaProperty::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class AggregateVisibilityTest extends TestCase {

	/**
	 * Without a schema every summary may be shown and nothing is masked.
	 *
	 * @return void
	 */
	public function testNoSchemaShowsEverything(): void {
		$visibility = new AggregateVisibility();

		$this->assertTrue($visibility->maySummarise(null, 'bsn'));
		$this->assertFalse($visibility->isMaskedExplicit(null, 'bsn'));
		$this->assertTrue($visibility->maySummariseValues(null, 'bsn'));
	}

	/**
	 * A schema without property rules, or a property without its own rule, is summarised without asking.
	 *
	 * @return void
	 */
	public function testUngovernedPropertiesNeedNoRule(): void {
		$rbac = $this->createMock(PropertyRbacHandlerInterface::class);
		$rbac->expects($this->never())->method('canReadProperty');
		$visibility = new AggregateVisibility($rbac);

		$this->assertTrue($visibility->maySummarise($this->schema(['naam' => ['type' => 'string']]), 'naam'));
		$this->assertTrue($visibility->maySummarise($this->governed(), 'naam'));
	}

	/**
	 * A governed property asks the read rule for that property with an empty object, and follows it.
	 *
	 * @return void
	 */
	public function testGovernedPropertyFollowsTheReadRule(): void {
		$rbac = $this->createMock(PropertyRbacHandlerInterface::class);
		$rbac->expects($this->exactly(2))->method('canReadProperty')
			->with($this->callback(static fn (SchemaProperty $property): bool => $property->name === 'bsn'))
			->willReturnOnConsecutiveCalls(true, false);
		$visibility = new AggregateVisibility($rbac);

		$this->assertTrue($visibility->maySummarise($this->governed(), 'bsn'));
		$this->assertFalse($visibility->maySummarise($this->governed(), 'bsn'));
	}

	/**
	 * Without a rule to ask, or when the rule fails, a governed property is withheld with a warning.
	 *
	 * @return void
	 */
	public function testGovernedPropertyFailsClosed(): void {
		$failing = $this->createMock(PropertyRbacHandlerInterface::class);
		$failing->method('canReadProperty')->willThrowException(new RuntimeException('rbac weg'));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('warning')
			->with(
				$this->logicalOr(
					'[AggregateVisibility] Withholding a summary: no property read rule available to ask',
					'[AggregateVisibility] Withholding a summary: rbac weg'
				),
				$this->callback(static fn (array $context): bool => $context['property'] === 'bsn')
			);

		$this->assertFalse((new AggregateVisibility(null, $logger))->maySummarise($this->governed(), 'bsn'));
		$this->assertFalse((new AggregateVisibility($failing, $logger))->maySummarise($this->governed(), 'bsn'));
	}

	/**
	 * An explicit-reveal property is masked unless the reveal context is trusted, and only then asks its rule.
	 *
	 * @return void
	 */
	public function testExplicitRevealPropertyIsMaskedUnlessTrusted(): void {
		$untrusted = $this->createMock(ExplicitReveal::class);
		$untrusted->method('isTrusted')->willReturn(false);
		$trusted = $this->createMock(ExplicitReveal::class);
		$trusted->method('isTrusted')->willReturn(true);
		$rbac = $this->createMock(PropertyRbacHandlerInterface::class);
		$rbac->method('canReadProperty')->willReturn(true);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('[AggregateVisibility] Withholding a summary: the property is shown only on an explicit reveal');

		$masked = new AggregateVisibility($rbac, $logger, $untrusted);
		$open   = new AggregateVisibility($rbac, null, $trusted);

		$this->assertTrue($masked->isMaskedExplicit($this->governed(), 'geheim'));
		$this->assertFalse($masked->isMaskedExplicit($this->governed(), 'bsn'));
		$this->assertFalse($masked->maySummariseValues($this->governed(), 'geheim'));
		$this->assertTrue($masked->maySummariseValues($this->governed(), 'bsn'));
		$this->assertFalse($open->isMaskedExplicit($this->governed(), 'geheim'));
		$this->assertTrue($open->maySummariseValues($this->governed(), 'geheim'));
	}

	/**
	 * Without a reveal service an explicit-reveal property is masked outside a system operation.
	 *
	 * @return void
	 */
	public function testWithoutRevealServiceExplicitIsMasked(): void {
		$this->assertTrue((new AggregateVisibility())->isMaskedExplicit($this->governed(), 'geheim'));
	}

	/**
	 * Partition splits the fields into allowed and withheld, in order, as strings.
	 *
	 * @return void
	 */
	public function testPartitionSplitsTheFields(): void {
		$rbac = $this->createMock(PropertyRbacHandlerInterface::class);
		$rbac->method('canReadProperty')->willReturn(false);

		$this->assertSame(
			['allowed' => ['naam', '7'], 'withheld' => ['bsn', 'geheim']],
			(new AggregateVisibility($rbac))->partition($this->governed(), ['naam', 'bsn', 'geheim', 7])
		);
	}

	/**
	 * Some-row readability: no rule means yes; otherwise the rule's answer; no rule service or a failing one means no.
	 *
	 * @return void
	 */
	public function testMayReadOnSomeRow(): void {
		$yes = $this->createMock(PropertyRbacHandlerInterface::class);
		$yes->method('couldReadProperty')->willReturn(true);
		$no = $this->createMock(PropertyRbacHandlerInterface::class);
		$no->method('couldReadProperty')->willReturn(false);
		$failing = $this->createMock(PropertyRbacHandlerInterface::class);
		$failing->method('couldReadProperty')->willThrowException(new RuntimeException('weg'));

		$this->assertTrue((new AggregateVisibility())->mayReadOnSomeRow($this->governed(), 'naam'));
		$this->assertTrue((new AggregateVisibility($yes))->mayReadOnSomeRow($this->governed(), 'bsn'));
		$this->assertFalse((new AggregateVisibility($no))->mayReadOnSomeRow($this->governed(), 'bsn'));
		$this->assertFalse((new AggregateVisibility())->mayReadOnSomeRow($this->governed(), 'bsn'));
		$this->assertFalse((new AggregateVisibility($failing))->mayReadOnSomeRow($this->governed(), 'bsn'));
	}

	/**
	 * A schema with a plain, a read-governed and an explicit-reveal property.
	 *
	 * @return Schema
	 */
	private function governed(): Schema {
		return $this->schema(
			[
				'naam'   => ['type' => 'string'],
				'bsn'    => ['type' => 'string', 'authorization' => ['read' => [['group' => 'hr']]]],
				'geheim' => ['type' => 'string', 'authorization' => ['reveal' => 'explicit', 'read' => [['group' => 'hr']]]],
			]
		);
	}

	/**
	 * A schema with the given properties.
	 *
	 * @param array<string, array<string, mixed>> $properties The properties.
	 *
	 * @return Schema
	 */
	private function schema(array $properties): Schema {
		$schema = new Schema();
		$schema->setProperties($properties);

		return $schema;
	}
}
