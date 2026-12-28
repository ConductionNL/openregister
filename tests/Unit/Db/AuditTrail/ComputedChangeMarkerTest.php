<?php

/**
 * ComputedChangeMarker Test
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\AuditTrail
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md#scenario-computed-value-change-recorded-in-audit-trail
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\AuditTrail;

use OCA\OpenRegister\Db\AuditTrail\ComputedChangeMarker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The engine's changes in an audit entry are named under computedFields.
 */
#[CoversClass(ComputedChangeMarker::class)]
class ComputedChangeMarkerTest extends TestCase {

	/**
	 * The properties of a people schema.
	 *
	 * @return array<string, mixed>
	 */
	private static function properties(): array {
		return [
			'achternaam'  => ['type' => 'string'],
			'volledig'    => ['type' => 'string', 'computed' => ['expression' => '{{ voornaam }} {{ achternaam }}', 'evaluateOn' => 'save']],
			'standaard'   => ['type' => 'string', 'computed' => ['expression' => '{{ achternaam }}']],
			'bij_lezen'   => ['type' => 'string', 'computed' => ['expression' => '{{ achternaam }}', 'evaluateOn' => 'read']],
		];
	}//end properties()

	/**
	 * A recomputed field is named, a field the user changed is not.
	 *
	 * @return void
	 */
	public function testARecomputedFieldIsNamedAndAUserFieldIsNot(): void {
		$changed = [
			'achternaam' => ['old' => 'de Vries', 'new' => 'van Dijk'],
			'volledig'   => ['old' => 'Jan de Vries', 'new' => 'Jan van Dijk'],
		];

		$marked = (new ComputedChangeMarker())->mark(changed: $changed, properties: self::properties());

		$this->assertSame(expected: ['volledig'], actual: $marked['computedFields']);
		$this->assertSame(expected: $changed['volledig'], actual: $marked['volledig']);
		$this->assertSame(expected: $changed['achternaam'], actual: $marked['achternaam']);
	}//end testARecomputedFieldIsNamedAndAUserFieldIsNot()

	/**
	 * A computed field without an evaluateOn is stored on save, so it is named too.
	 *
	 * @return void
	 */
	public function testAComputedFieldWithoutEvaluateOnCountsAsStored(): void {
		$marked = (new ComputedChangeMarker())->mark(changed: ['standaard' => ['old' => 'a', 'new' => 'b']], properties: self::properties());

		$this->assertSame(expected: ['standaard'], actual: $marked['computedFields']);
	}//end testAComputedFieldWithoutEvaluateOnCountsAsStored()

	/**
	 * A read-time field is never stored, so it is never named, and nothing is added when no computed field changed.
	 *
	 * @return void
	 */
	public function testReadTimeFieldsAndUnchangedComputedFieldsAreLeftOut(): void {
		$onlyUser = ['achternaam' => ['old' => 'a', 'new' => 'b']];
		$this->assertSame(expected: $onlyUser, actual: (new ComputedChangeMarker())->mark(changed: $onlyUser, properties: self::properties()));

		$readTime = ['bij_lezen' => ['old' => 'a', 'new' => 'b']];
		$this->assertSame(expected: $readTime, actual: (new ComputedChangeMarker())->mark(changed: $readTime, properties: self::properties()));
	}//end testReadTimeFieldsAndUnchangedComputedFieldsAreLeftOut()
}//end class
