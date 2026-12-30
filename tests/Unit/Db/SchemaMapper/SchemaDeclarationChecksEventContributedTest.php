<?php

/**
 * An advisory annotation check another area contributes through the declaration checks port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\SchemaMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationChecks;
use OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationRule;
use OCA\OpenRegister\Db\SchemaMapper\DiscardedAnnotations;
use OCA\OpenRegister\Db\SchemaMapper\PositionedDeclarationCheck;
use OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation;
use OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationChecksEvent;
use OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationOrder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(SchemaDeclarationChecksEvent::class)]
#[UsesClass(AdvisoryAnnotationChecks::class)]
#[UsesClass(AdvisoryAnnotationRule::class)]
#[UsesClass(DiscardedAnnotations::class)]
#[UsesClass(PositionedDeclarationCheck::class)]
#[UsesClass(SchemaAnnotation::class)]
#[UsesClass(Schema::class)]
final class SchemaDeclarationChecksEventContributedTest extends TestCase {

	/**
	 * A contributed rule becomes one check in its slot; an invalid block is warned about and recorded, not thrown.
	 *
	 * @return void
	 */
	public function testAnInvalidContributedBlockIsWarnedAndRecorded(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->logicalAnd(
				$this->stringContains('is invalid and was ignored (the widgets stay hidden)'),
				$this->stringContains('widget "w" is unknown')
			)
		);

		$event = new SchemaDeclarationChecksEvent();
		$event->addContributedAt(position: SchemaDeclarationOrder::PARTY, rule: self::rule(errors: [['message' => 'widget "w" is unknown']]), logger: $logger);

		$checks = $event->checks();
		$this->assertCount(1, $checks);
		$this->assertSame(SchemaDeclarationOrder::PARTY, $checks[0]->position());

		$discarded = new DiscardedAnnotations();
		$checks[0]->check(schema: self::schema(), discarded: $discarded);

		$this->assertSame(
			[['family' => 'widgets-test', 'schema' => 'zaak', 'messages' => ['widget "w" is unknown']]],
			$discarded->all()
		);
	}//end testAnInvalidContributedBlockIsWarnedAndRecorded()

	/**
	 * A valid contributed block is neither warned about nor recorded.
	 *
	 * @return void
	 */
	public function testAValidContributedBlockLeavesNoTrace(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$event = new SchemaDeclarationChecksEvent();
		$event->addContributedAt(position: SchemaDeclarationOrder::PARTY, rule: self::rule(errors: []), logger: $logger);

		$discarded = new DiscardedAnnotations();
		$event->checks()[0]->check(schema: self::schema(), discarded: $discarded);

		$this->assertSame([], $discarded->all());
	}//end testAValidContributedBlockLeavesNoTrace()

	/**
	 * A rule for the test annotation whose validation answers the given errors.
	 *
	 * @param array<int, array{message: string}> $errors The errors the validation answers.
	 *
	 * @return AdvisoryAnnotationRule
	 */
	private static function rule(array $errors): AdvisoryAnnotationRule {
		return new AdvisoryAnnotationRule(
			key: 'x-openregister-widgets-test',
			consequence: 'the widgets stay hidden',
			errors: static fn (SchemaAnnotation $annotation, Schema $schema): array => $errors
		);
	}//end rule()

	/**
	 * A schema carrying a block of the test annotation.
	 *
	 * @return Schema
	 */
	private static function schema(): Schema {
		$schema = new Schema();
		$schema->setSlug('zaak');
		$schema->setConfiguration(['x-openregister-widgets-test' => ['w' => ['kind' => 'nope']]]);

		return $schema;
	}//end schema()
}//end class
