<?php

declare(strict_types=1);

/**
 * ObjectLinkUse: one use of an access link on an object, carried whole to the audit trail.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Value
 *
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 *
 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-002-an-invitation-is-answerable-without-an-account
 */

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Value;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectLinkUse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ObjectLinkUse.
 *
 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-002-an-invitation-is-answerable-without-an-account
 */
#[CoversClass(ObjectLinkUse::class)]
#[UsesClass(ObjectEntity::class)]
class ObjectLinkUseTest extends TestCase {

	/**
	 * Every part of the use is kept as given.
	 *
	 * @return void
	 */
	public function testItKeepsTheObjectActAddressAndContext(): void {
		$object = new ObjectEntity();
		$use = new ObjectLinkUse(object: $object, act: 'survey.answered', ipAddress: '192.0.2.1', context: ['survey' => 's-1']);

		$this->assertSame($object, $use->object);
		$this->assertSame('survey.answered', $use->act);
		$this->assertSame('192.0.2.1', $use->ipAddress);
		$this->assertSame(['survey' => 's-1'], $use->context);
	}//end testItKeepsTheObjectActAddressAndContext()

	/**
	 * Without an address or context, the use carries none.
	 *
	 * @return void
	 */
	public function testAddressAndContextDefaultToNone(): void {
		$use = new ObjectLinkUse(object: new ObjectEntity(), act: 'survey.read');

		$this->assertNull($use->ipAddress);
		$this->assertSame([], $use->context);
	}//end testAddressAndContextDefaultToNone()
}//end class
