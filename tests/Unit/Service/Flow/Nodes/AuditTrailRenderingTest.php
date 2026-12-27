<?php

/**
 * AuditTrailRendering: the target rendered from an item, the refusal of a
 * template that renders empty or unresolved, and entries turned into records.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-rule-parity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use JsonSerializable;
use OCA\OpenRegister\Service\Flow\Nodes\AuditTrailRendering;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Flow\Nodes\AuditTrailRendering
 * @uses \OCA\OpenRegister\Service\Flow\Nodes\AuditTrailTarget
 * @uses \OCA\OpenRegister\Service\Flow\FlowValueRenderer
 * @uses \OCA\OpenRegister\Service\Flow\FlowValueTemplate
 */
final class AuditTrailRenderingTest extends TestCase {

	private AuditTrailRendering $rendering;

	protected function setUp(): void {
		parent::setUp();
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		$this->rendering = new AuditTrailRendering(l10n: $l10n);
	}//end setUp()

	/**
	 * Without an entry the target names only the object, rendered and trimmed.
	 *
	 * @return void
	 */
	public function testTheObjectIsRenderedFromTheItem(): void {
		$target = $this->rendering->target(config: ['object' => ' {{uuid}} '], json: ['uuid' => 'obj-1']);

		$this->assertSame('obj-1', $target->object);
		$this->assertNull($target->entry);
	}//end testTheObjectIsRenderedFromTheItem()

	/**
	 * A blank entry reads the whole trail; a set one is rendered too.
	 *
	 * @return void
	 */
	public function testAnEntryIsRenderedOnlyWhenSet(): void {
		$whole = $this->rendering->target(config: ['object' => 'obj-1', 'entry' => '  '], json: []);
		$one   = $this->rendering->target(config: ['object' => 'obj-1', 'entry' => '{{log}}'], json: ['log' => 'log-9']);

		$this->assertNull($whole->entry);
		$this->assertSame('log-9', $one->entry);
		$this->assertSame(['uuid' => 'log-9'], $one->filters());
	}//end testAnEntryIsRenderedOnlyWhenSet()

	/**
	 * A placeholder the item cannot fill refuses the read, naming the config key.
	 *
	 * @return void
	 */
	public function testAnUnresolvedPlaceholderIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage("The audit-trail step's object could not be rendered from this item.");

		$this->rendering->target(config: ['object' => '{{missing}}'], json: ['uuid' => 'obj-1']);
	}//end testAnUnresolvedPlaceholderIsRefused()

	/**
	 * An entry that renders empty is refused rather than reading the whole trail.
	 *
	 * @return void
	 */
	public function testAnEntryThatRendersEmptyIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage("The audit-trail step's entry could not be rendered from this item.");

		$this->rendering->target(config: ['object' => 'obj-1', 'entry' => '{{log}}'], json: ['log' => '']);
	}//end testAnEntryThatRendersEmptyIsRefused()

	/**
	 * A serialisable entry becomes its serialised form; an array stays as it is.
	 *
	 * @return void
	 */
	public function testEntriesBecomePlainRecords(): void {
		$log = new class implements JsonSerializable {
			public function jsonSerialize(): array {
				return ['uuid' => 'log-1', 'action' => 'update'];
			}
		};

		$this->assertSame(['uuid' => 'log-1', 'action' => 'update'], $this->rendering->record(log: $log));
		$this->assertSame(['uuid' => 'log-2'], $this->rendering->record(log: ['uuid' => 'log-2']));
	}//end testEntriesBecomePlainRecords()
}//end class
