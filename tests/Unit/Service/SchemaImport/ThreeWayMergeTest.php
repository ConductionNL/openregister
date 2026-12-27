<?php

/**
 * Unit tests for ThreeWayMerge — one assertion per merge-table row.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport;

use OCA\OpenRegister\Service\SchemaImport\MergeInstruction;
use OCA\OpenRegister\Service\SchemaImport\ThreeWayMerge;
use PHPUnit\Framework\TestCase;

class ThreeWayMergeTest extends TestCase {
	private ThreeWayMerge $merge;

	protected function setUp(): void {
		$this->merge = new ThreeWayMerge();
	}

	public function testSourceChangeAppliedWhenLocalUnchanged(): void {
		$baseline = ['email' => ['type' => 'string']];
		$current = ['email' => ['type' => 'string']];
		$incoming = ['email' => ['type' => 'string', 'format' => 'email']];

		$result = $this->merge->compute(new MergeInstruction($baseline, $current, $incoming));

		$this->assertSame(['email'], $result['changed']);
		$this->assertSame('email', $result['merged']['email']['format']);
		$this->assertTrue($result['applied']);
	}

	/**
	 * A property added locally is kept, unchanged, when the source does not know it.
	 *
	 * @spec openspec/specs/schema-import/spec.md#scenario-local-additions-survive-re-import
	 *
	 * @return void
	 */
	public function testLocalAdditionKept(): void {
		$baseline = ['email' => ['type' => 'string']];
		$current = ['email' => ['type' => 'string'], 'internalNote' => ['type' => 'string']];
		$incoming = ['email' => ['type' => 'string']];

		$result = $this->merge->compute(new MergeInstruction($baseline, $current, $incoming));

		$this->assertContains('internalNote', $result['keptLocal']);
		$this->assertSame(['type' => 'string'], $result['merged']['internalNote']);
	}

	public function testLocalModificationKeptWhenSourceUnchanged(): void {
		$baseline = ['age' => ['type' => 'integer']];
		$current = ['age' => ['type' => 'integer', 'minimum' => 0]];
		$incoming = ['age' => ['type' => 'integer']];

		$result = $this->merge->compute(new MergeInstruction($baseline, $current, $incoming));

		$this->assertContains('age', $result['keptLocal']);
		$this->assertSame(0, $result['merged']['age']['minimum']);
	}

	/**
	 * A locally tightened property that the source also changes is a conflict and is not overwritten.
	 *
	 * @spec openspec/specs/schema-import/spec.md#scenario-locally-modified-property-conflicts-are-reported
	 *
	 * @return void
	 */
	public function testConflictReportedWhenBothChanged(): void {
		$baseline = ['age' => ['type' => 'integer']];
		$current = ['age' => ['type' => 'integer', 'minimum' => 0]];
		$incoming = ['age' => ['type' => 'number']];

		$result = $this->merge->compute(new MergeInstruction($baseline, $current, $incoming));

		$this->assertSame(['age'], $result['conflicts']);
		$this->assertFalse($result['applied']);
		// Not overwritten without confirmation.
		$this->assertSame('integer', $result['merged']['age']['type']);
	}

	/**
	 * The conflicting property is overwritten only once it is confirmed per property.
	 *
	 * @spec openspec/specs/schema-import/spec.md#scenario-locally-modified-property-conflicts-are-reported
	 *
	 * @return void
	 */
	public function testConflictAppliedWhenResolved(): void {
		$baseline = ['age' => ['type' => 'integer']];
		$current = ['age' => ['type' => 'integer', 'minimum' => 0]];
		$incoming = ['age' => ['type' => 'number']];

		$result = $this->merge->compute(new MergeInstruction($baseline, $current, $incoming, ['age']));

		$this->assertSame([], $result['conflicts']);
		$this->assertTrue($result['applied']);
		$this->assertSame('number', $result['merged']['age']['type']);
	}

	public function testSourceRemovalReported(): void {
		$baseline = ['deprecated' => ['type' => 'string']];
		$current = ['deprecated' => ['type' => 'string']];
		$incoming = [];

		$result = $this->merge->compute(new MergeInstruction($baseline, $current, $incoming));

		$this->assertSame(['deprecated'], $result['removed']);
	}

	public function testSourceAddition(): void {
		$baseline = [];
		$current = [];
		$incoming = ['newProp' => ['type' => 'string']];

		$result = $this->merge->compute(new MergeInstruction($baseline, $current, $incoming));

		$this->assertSame(['newProp'], $result['added']);
		$this->assertArrayHasKey('newProp', $result['merged']);
	}

	public function testOrderInsensitiveComparison(): void {
		$baseline = ['p' => ['type' => 'string', 'format' => 'uri']];
		$current = ['p' => ['format' => 'uri', 'type' => 'string']];
		$incoming = ['p' => ['type' => 'string', 'format' => 'uri']];

		$result = $this->merge->compute(new MergeInstruction($baseline, $current, $incoming));

		// No change detected despite key ordering differences.
		$this->assertSame([], $result['changed']);
		$this->assertContains('p', $result['keptLocal']);
	}

	/**
	 * A conflict the caller keeps local lands in keptLocal with the local value; a settled name that is no conflict is reported.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 *
	 * @return void
	 */
	public function testKeptConflictStaysLocalAndUnknownIsReported(): void {
		$baseline = ['age' => ['type' => 'integer']];
		$current = ['age' => ['type' => 'integer', 'minimum' => 0]];
		$incoming = ['age' => ['type' => 'integer', 'minimum' => 18]];
		$instruction = (new MergeInstruction($baseline, $current, $incoming, ['ghost']))->withKept(['age']);

		$result = $this->merge->compute($instruction);

		$this->assertSame(['age'], $result['keptLocal']);
		$this->assertSame([], $result['conflicts']);
		$this->assertSame(0, $result['merged']['age']['minimum']);
		$this->assertTrue($result['applied']);
		$this->assertSame(['ghost'], $this->merge->unknownSettled($instruction));
	}
}
