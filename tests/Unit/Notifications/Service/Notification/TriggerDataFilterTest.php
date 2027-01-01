<?php

/**
 * TriggerDataFilter: does an object's data satisfy a trigger's `filter`.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Notifications\Service\Notification\TriggerDataFilter;
use PHPUnit\Framework\TestCase;

/**
 * The single-field form, the clause grammar and the fail-closed edges.
 *
 * @spec openspec/changes/notification-filter-on-change-triggers/specs/notificatie-engine/spec.md#requirement-a-trigger-filter-narrows-updated-and-transition-rules
 */
final class TriggerDataFilterTest extends TestCase {

	public function testTheSingleFieldFormComparesTheFieldToItsValue(): void {
		$filter = ['field' => 'type', 'value' => 'callbackRequest'];

		$this->assertTrue((new TriggerDataFilter([]))->holds($filter, ['type' => 'callbackRequest']));
		$this->assertFalse((new TriggerDataFilter([]))->holds($filter, ['type' => 'followUpTask']));
		$this->assertFalse((new TriggerDataFilter([]))->holds($filter, []), 'a missing field is not the value');
	}

	public function testInAndNotInTestMembershipOfTheListedValues(): void {
		$in    = ['field' => 'type', 'operator' => 'in', 'values' => ['callbackRequest', 'informationRequest']];
		$notIn = ['field' => 'type', 'operator' => 'notIn', 'values' => ['followUpTask']];
		$data  = ['type' => 'informationRequest'];

		$this->assertTrue((new TriggerDataFilter([]))->holds($in, $data));
		$this->assertTrue((new TriggerDataFilter([]))->holds($notIn, $data));
		$this->assertFalse((new TriggerDataFilter([]))->holds($in, ['type' => 'followUpTask']));
		$this->assertFalse((new TriggerDataFilter([]))->holds($notIn, ['type' => 'followUpTask']));
		$notAList = ['field' => 'type', 'operator' => 'in', 'values' => 'callbackRequest'];
		$this->assertFalse((new TriggerDataFilter([]))->holds($notAList, $data), 'values that are not a list never match');
	}

	public function testADeclaredNumberTypeComparesNumerically(): void {
		$filter = ['field' => 'priority', 'value' => '2'];

		$this->assertTrue((new TriggerDataFilter(['priority' => 'number']))->holds($filter, ['priority' => 2]));
		$this->assertFalse((new TriggerDataFilter(['priority' => 'number']))->holds($filter, ['priority' => 3]));
		// The declared type decides: as a number "2.0" is 2, as text it is not "2".
		$this->assertTrue((new TriggerDataFilter(['priority' => 'number']))->holds($filter, ['priority' => '2.0']));
		$this->assertFalse((new TriggerDataFilter([]))->holds($filter, ['priority' => '2.0']));
	}

	public function testAFilterInTheClauseGrammarIsEvaluatedAsTheScheduledTriggersDo(): void {
		$filter = ['type' => 'callbackRequest'];

		$this->assertTrue((new TriggerDataFilter(['type' => 'string']))->holds($filter, ['type' => 'callbackRequest', 'status' => 'completed']));
		$this->assertFalse((new TriggerDataFilter(['type' => 'string']))->holds($filter, ['type' => 'followUpTask']));
	}

	public function testAFilterThatCannotBeReadFailsClosed(): void {
		$data = ['type' => 'callbackRequest'];

		$this->assertFalse((new TriggerDataFilter([]))->holds(['field' => '', 'value' => 'callbackRequest'], $data), 'a filter naming no field');
		$this->assertFalse((new TriggerDataFilter([]))->holds('type == callbackRequest', $data), 'a filter that is not a map');
		$this->assertFalse((new TriggerDataFilter([]))->holds(['field' => 'type', 'value' => 'callbackRequest'], null), 'no object data');
	}
}//end class
