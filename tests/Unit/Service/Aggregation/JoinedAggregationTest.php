<?php

/**
 * Tests for the joined side of an aggregation join.
 *
 * Pins the empty defaults, the joined fields in join-key order, the multi-key
 * check (a join key spanning more than one field) and the select aliases in
 * select order.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Aggregation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/aggregations-backend-native/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Aggregation;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Aggregation\JoinedAggregation;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for JoinedAggregation.
 */
class JoinedAggregationTest extends TestCase {

	private function joined(): JoinedAggregation {
		return new JoinedAggregation('orders', new Schema(), new Register(), true);
	}

	public function testAFreshJoinCarriesWhatItWasBuiltWithAndNothingElse(): void {
		$schema   = new Schema();
		$register = new Register();

		$joined = new JoinedAggregation('orders', $schema, $register, false);

		$this->assertSame('orders', $joined->through);
		$this->assertSame($schema, $joined->schema);
		$this->assertSame($register, $joined->register);
		$this->assertFalse($joined->rowRbac);
		$this->assertSame([], $joined->onMap);
		$this->assertSame([], $joined->selectEntries);
		$this->assertSame([], $joined->filter);
		$this->assertSame([], $joined->getJoinedFields());
		$this->assertSame([], $joined->getAliases());
	}

	public function testTheJoinedFieldsFollowTheJoinKeyOrder(): void {
		$joined        = $this->joined();
		$joined->onMap = ['customerId' => 'id', 'year' => 'orderYear'];

		$this->assertSame(['id', 'orderYear'], $joined->getJoinedFields());
	}

	public function testOnlyAJoinKeySpanningSeveralFieldsIsMultiKey(): void {
		$joined = $this->joined();
		$this->assertFalse($joined->isMultiKey());

		$joined->onMap = ['customerId' => 'id'];
		$this->assertFalse($joined->isMultiKey());

		$joined->onMap = ['customerId' => 'id', 'year' => 'orderYear'];
		$this->assertTrue($joined->isMultiKey());
	}

	public function testTheAliasesFollowTheSelectOrder(): void {
		$joined                = $this->joined();
		$joined->selectEntries = [
			['alias' => 'total', 'field' => 'amount', 'metric' => 'sum'],
			['alias' => 'orders', 'field' => 'id', 'metric' => 'count'],
		];

		$this->assertSame(['total', 'orders'], $joined->getAliases());
	}
}
