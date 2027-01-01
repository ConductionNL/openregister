<?php

/**
 * Tests for ExampleSetPlaceholderLookup: what each placeholder kind stands for.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetMoment;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetPlaceholderLookup;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPlaceholderLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetMoment::class)]
class ExampleSetPlaceholderLookupTest extends TestCase {
	private ExampleSetPlaceholderLookup $lookup;

	protected function setUp(): void {
		parent::setUp();
		$this->lookup = new ExampleSetPlaceholderLookup(moment: new ExampleSetMoment());
	}//end setUp()

	public function testAPathKindReadsTheDottedPathOfItsMap(): void {
		$context = ['views' => ['board' => ['uuid' => 'v-1', 'nested' => ['id' => 7]]]];

		self::assertSame('v-1', $this->lookup->valueOf(placeholder: 'view:board.uuid', context: $context));
		self::assertSame(7, $this->lookup->valueOf(placeholder: 'view:board.nested.id', context: $context));
	}//end testAPathKindReadsTheDottedPathOfItsMap()

	public function testAPathWithoutAKeyOrOnAMissingEntryIsAGap(): void {
		$context = ['views' => ['board' => ['uuid' => 'v-1']]];

		self::assertNull($this->lookup->valueOf(placeholder: 'view:board', context: $context));
		self::assertNull($this->lookup->valueOf(placeholder: 'view:other.uuid', context: $context));
		self::assertNull($this->lookup->valueOf(placeholder: 'view:board.uuid.deeper', context: $context));
		self::assertNull($this->lookup->valueOf(placeholder: 'task:a.b', context: []));
	}//end testAPathWithoutAKeyOrOnAMissingEntryIsAGap()

	public function testANamedKindReadsOneValueByItsName(): void {
		$context = ['registers' => ['crm' => 12], 'schemas' => ['lead' => 34], 'lookups' => ['status' => 'open']];

		self::assertSame(12, $this->lookup->valueOf(placeholder: 'register:crm', context: $context));
		self::assertSame(34, $this->lookup->valueOf(placeholder: 'schema:lead', context: $context));
		self::assertSame('open', $this->lookup->valueOf(placeholder: 'lookup:status', context: $context));
	}//end testANamedKindReadsOneValueByItsName()

	public function testAnEmptyOrMissingNamedValueIsAGap(): void {
		$context = ['registers' => ['crm' => '', 'empty' => []]];

		self::assertNull($this->lookup->valueOf(placeholder: 'register:crm', context: $context));
		self::assertNull($this->lookup->valueOf(placeholder: 'register:empty', context: $context));
		self::assertNull($this->lookup->valueOf(placeholder: 'register:none', context: $context));
	}//end testAnEmptyOrMissingNamedValueIsAGap()

	public function testAFlowsSelfReadsAsItsOwnUuid(): void {
		$context = ['flows' => ['self' => ['uuid' => 'f-9']]];

		self::assertSame('f-9', $this->lookup->valueOf(placeholder: 'flow:self', context: $context));
	}//end testAFlowsSelfReadsAsItsOwnUuid()

	public function testAFileIdIsTheNthFileOfAnObjectAndNeverZeroOrNonNumeric(): void {
		$context = ['files' => ['doc' => [11, 0, 'x']]];

		self::assertSame(11, $this->lookup->valueOf(placeholder: 'file:doc.0', context: $context));
		self::assertNull($this->lookup->valueOf(placeholder: 'file:doc.1', context: $context));
		self::assertNull($this->lookup->valueOf(placeholder: 'file:doc.2', context: $context));
		self::assertNull($this->lookup->valueOf(placeholder: 'file:doc.5', context: $context));
		self::assertNull($this->lookup->valueOf(placeholder: 'file:doc.first', context: $context));
		self::assertNull($this->lookup->valueOf(placeholder: 'file:doc', context: $context));
	}//end testAFileIdIsTheNthFileOfAnObjectAndNeverZeroOrNonNumeric()

	public function testAnObjectFieldReadsARowDeclaredEarlier(): void {
		$context = ['objects' => ['lead' => ['uuid' => 'o-1']]];

		self::assertSame('o-1', $this->lookup->valueOf(placeholder: 'object:lead.uuid', context: $context));
		self::assertNull($this->lookup->valueOf(placeholder: 'object:lead.missing', context: $context));
	}//end testAnObjectFieldReadsARowDeclaredEarlier()

	public function testAPlannedObjectStandsInForAFieldItDoesNotHaveYet(): void {
		$context = ['objects' => ['lead' => [ExampleSetValues::PLANNED => true]]];

		self::assertSame('example-set-stand-in:lead.uuid', $this->lookup->valueOf(placeholder: 'object:lead.uuid', context: $context));
		self::assertNull($this->lookup->valueOf(placeholder: 'object:lead', context: $context));
		self::assertNull($this->lookup->valueOf(placeholder: 'object:other.uuid', context: $context));
	}//end testAPlannedObjectStandsInForAFieldItDoesNotHaveYet()

	public function testARuntimeTemplateIsWrittenOnlyInAFlow(): void {
		self::assertSame('{{ assignee }}', $this->lookup->valueOf(placeholder: 'runtime:assignee', context: [ExampleSetValues::RUNTIME => true]));
		self::assertNull($this->lookup->valueOf(placeholder: 'runtime:assignee', context: []));
		self::assertNull($this->lookup->valueOf(placeholder: 'runtime:', context: [ExampleSetValues::RUNTIME => true]));
	}//end testARuntimeTemplateIsWrittenOnlyInAFlow()

	public function testAnUnknownKindIsAGap(): void {
		self::assertNull($this->lookup->valueOf(placeholder: 'nothing:here', context: ['registers' => ['here' => 1]]));
		self::assertNull($this->lookup->valueOf(placeholder: 'plain', context: []));
	}//end testAnUnknownKindIsAGap()

	public function testADayKindIsHandedToTheMomentReader(): void {
		$today = '2026-11-20';

		self::assertSame(
			(new ExampleSetMoment())->dayOrMoment(parts: ['kind' => 'date', 'rest' => 'today'], today: $today),
			$this->lookup->valueOf(placeholder: 'date:today', context: ['today' => $today])
		);
		self::assertSame(
			(new ExampleSetMoment())->month(rest: 'start', today: $today),
			$this->lookup->valueOf(placeholder: 'month:start', context: ['today' => $today])
		);
	}//end testADayKindIsHandedToTheMomentReader()
}//end class
