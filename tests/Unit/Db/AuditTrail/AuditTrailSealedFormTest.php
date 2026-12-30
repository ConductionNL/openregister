<?php

/**
 * The sealed form of an audit trail row: the id, then exactly the sealed
 * fields in order, with dates as ISO 8601 and everything else unchanged.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\AuditTrail
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\AuditTrail;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use DateTimeImmutable;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailFieldTypes;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailSealedForm;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * AuditTrailSealedForm.
 */
#[CoversClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailSealedForm::class)]
class AuditTrailSealedFormTest extends TestCase {

	private function values(): array {
		$values = ['id' => 12];
		foreach (array_keys(AuditTrailFieldTypes::types()) as $field) {
			$values[$field] = 'v-'.$field;
		}

		return $values;
	}//end values()

	public function testTheIdLeadsAndOnlySealedFieldsFollowInOrder(): void {
		$form = (new AuditTrailSealedForm())->serialise($this->values());

		$this->assertSame(array_merge(['id'], AuditTrailFieldTypes::SEALED_FIELDS, AuditTrailFieldTypes::SEALED_WHEN_SET), array_keys($form));
		$this->assertSame(12, $form['id']);
		$this->assertSame('v-cause', $form['cause']);
	}//end testTheIdLeadsAndOnlySealedFieldsFollowInOrder()

	/**
	 * A read-rule field is sealed when set and left out when null, so an older row hashes as it did.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-rule-digest-is-part-of-the-hash-chain
	 */
	public function testReadRuleFieldsAreSealedOnlyWhenSet(): void {
		$values = $this->values();
		$values['ruleDigest'] = null;
		$values['ruleVersion'] = null;
		$values['occurredAt'] = null;
		$form = (new AuditTrailSealedForm())->serialise($values);

		$this->assertSame(array_merge(['id'], AuditTrailFieldTypes::SEALED_FIELDS), array_keys($form));

		$values['ruleDigest'] = str_repeat('a', 64);
		$values['ruleVersion'] = '1.2.0';
		$form = (new AuditTrailSealedForm())->serialise($values);

		$this->assertSame([str_repeat('a', 64), '1.2.0'], [$form['ruleDigest'], $form['ruleVersion']]);
	}//end testReadRuleFieldsAreSealedOnlyWhenSet()

	public function testUnsealedFieldsAreLeftOut(): void {
		$form = (new AuditTrailSealedForm())->serialise($this->values());

		foreach (['purgedAt', 'importJobId', 'purpose', 'consumer'] as $unsealed) {
			$this->assertArrayNotHasKey($unsealed, $form);
		}
	}//end testUnsealedFieldsAreLeftOut()

	public function testDatesAreSealedAsIso8601AndOtherValuesUnchanged(): void {
		$values            = $this->values();
		$values['created'] = new DateTimeImmutable('2026-03-04T05:06:07+01:00');
		$values['expires'] = null;
		$values['changed'] = ['title' => ['old' => 'a', 'new' => 'b']];
		$values['size']    = 42;

		$form = (new AuditTrailSealedForm())->serialise($values);

		$this->assertSame('2026-03-04T05:06:07+01:00', $form['created']);
		$this->assertNull($form['expires']);
		$this->assertSame(['title' => ['old' => 'a', 'new' => 'b']], $form['changed']);
		$this->assertSame(42, $form['size']);
	}//end testDatesAreSealedAsIso8601AndOtherValuesUnchanged()

	/**
	 * The original moment of an imported entry is sealed (ISO 8601) when set and left out when null,
	 * so a native row hashes exactly as before and a changed moment breaks the seal.
	 *
	 * @spec openspec/changes/historic-audit-trail-import/specs/audit-trail-immutable/spec.md#requirement-an-audit-row-records-when-the-change-happened-apart-from-when-it-was-written
	 */
	public function testOccurredAtIsSealedOnlyWhenSet(): void {
		$values = $this->values();
		$values['ruleDigest'] = null;
		$values['ruleVersion'] = null;
		$values['occurredAt'] = null;
		$native = (new AuditTrailSealedForm())->serialise($values);
		$this->assertArrayNotHasKey('occurredAt', $native);

		$values['occurredAt'] = new DateTimeImmutable('2024-05-06T07:08:09+00:00');
		$imported = (new AuditTrailSealedForm())->serialise($values);
		$this->assertSame('2024-05-06T07:08:09+00:00', $imported['occurredAt']);

		$values['occurredAt'] = new DateTimeImmutable('2024-05-06T07:08:10+00:00');
		$tampered = (new AuditTrailSealedForm())->serialise($values);
		$this->assertNotSame(json_encode($imported), json_encode($tampered));
	}//end testOccurredAtIsSealedOnlyWhenSet()
}//end class
