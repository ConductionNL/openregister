<?php

/**
 * FilinqRuleMapper: a filinq object as the term rule it becomes, and its uuid.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\RedactionPolicy;

use OCA\OpenRegister\Service\RedactionPolicy\FilinqPolicyImporter;
use OCA\OpenRegister\Service\RedactionPolicy\FilinqRuleMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\RedactionPolicy\FilinqRuleMapper::class)]
final class FilinqRuleMapperTest extends TestCase {

	/**
	 * A prohibition without match rules gets an exact match on its name, and its validity fields.
	 *
	 * @return void
	 */
	public function testAProhibitionBecomesAnAlwaysRule(): void {
		$rule = (new FilinqRuleMapper())->ruleFor(
			row: [
				'@self' => ['id' => 'p-9'], 'primaryName' => 'De Vries', 'reason' => 'threat',
				'validUntil' => '2027-01-01', 'active' => false, 'bases' => [],
			],
			list: 'always'
		);

		$this->assertSame(
			[
				'list' => 'always', 'matchRules' => [['type' => 'exact', 'value' => 'De Vries']], 'reason' => 'threat',
				'validUntil' => '2027-01-01', 'active' => false, 'scope' => 'organisation', 'layer' => 'local', 'source' => 'p-9',
			],
			$rule
		);
	}//end testAProhibitionBecomesAnAlwaysRule()

	/**
	 * A consent keeps only its match rules of a known type with text, each cut to 500 characters.
	 *
	 * @return void
	 */
	public function testAConsentKeepsOnlyUsableMatchRules(): void {
		$rule = (new FilinqRuleMapper())->ruleFor(
			row: [
				'id'         => 'c-9',
				'entityText' => 'Visser',
				'matchRules' => [
					['type' => 'bsn', 'value' => '   '],
					['type' => 'unknown', 'value' => 'x'],
					['type' => 'normalized', 'value' => str_repeat('b', 700)],
				],
			],
			list: 'never'
		);

		$this->assertNotNull($rule);
		$this->assertSame('never', $rule['list']);
		$this->assertCount(1, $rule['matchRules']);
		$this->assertSame('normalized', $rule['matchRules'][0]['type']);
		$this->assertSame(500, mb_strlen($rule['matchRules'][0]['value']));
	}//end testAConsentKeepsOnlyUsableMatchRules()

	/**
	 * No rule when there is no name and no usable match rule, or no uuid.
	 *
	 * @return void
	 */
	public function testNoRuleWithoutMatchOrSource(): void {
		$this->assertNull((new FilinqRuleMapper())->ruleFor(row: ['id' => 'x', 'primaryName' => '  '], list: 'always'));
		$this->assertNull((new FilinqRuleMapper())->ruleFor(row: ['entityText' => 'Visser'], list: 'never'));
	}//end testNoRuleWithoutMatchOrSource()

	/**
	 * The uuid comes from @self first, then id, and is '' when it is not a string.
	 *
	 * @return void
	 */
	public function testUuidComesFromSelfThenId(): void {
		$this->assertSame('a', (new FilinqRuleMapper())->uuidOf(row: ['@self' => ['id' => 'a'], 'id' => 'b']));
		$this->assertSame('b', (new FilinqRuleMapper())->uuidOf(row: ['id' => 'b']));
		$this->assertSame('', (new FilinqRuleMapper())->uuidOf(row: ['id' => 5]));
		$this->assertSame('', (new FilinqRuleMapper())->uuidOf(row: []));
	}//end testUuidComesFromSelfThenId()

	/**
	 * The importer's public ruleFor gives the same rule as the mapper.
	 *
	 * @return void
	 */
	public function testTheImporterDelegatesToTheMapper(): void {
		$row = ['id' => 'p-1', 'primaryName' => 'Jansen'];

		$this->assertSame((new FilinqRuleMapper())->ruleFor(row: $row, list: 'always'), FilinqPolicyImporter::ruleFor(row: $row, list: 'always'));
	}//end testTheImporterDelegatesToTheMapper()
}//end class
