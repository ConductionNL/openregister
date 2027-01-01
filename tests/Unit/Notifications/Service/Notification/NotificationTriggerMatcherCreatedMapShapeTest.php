<?php

/**
 * A created rule may declare its filter in the scheduled grammar.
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

use OCA\OpenRegister\Notifications\Service\Notification\NotificationTriggerMatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationTriggerMatcher::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\FilterValueComparison::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterClause::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterDates::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterGrammar::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterParser::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterPosition::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterTarget::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterOperands::class)]
final class NotificationTriggerMatcherCreatedMapShapeTest extends TestCase {

	/**
	 * Filter, created object, whether the rule fires.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2: bool}>
	 */
	public static function cases(): array {
		$selfActive = ['source' => 'self', 'lifecycle' => 'active'];

		return [
			'map: every field matches' => [$selfActive, ['source' => 'self', 'lifecycle' => 'active', 'learner' => 'u1'], true],
			'map: one field differs' => [$selfActive, ['source' => 'admin', 'lifecycle' => 'active'], false],
			'map: a field is missing' => [$selfActive, ['lifecycle' => 'active'], false],
			'map: operator entry' => [['status' => ['operator' => 'in', 'values' => ['open', 'new']]], ['status' => 'new'], true],
			'combinator any' => [['any' => [['field' => 'status', 'operator' => 'equals', 'value' => 'open'], ['field' => 'priority', 'operator' => 'equals', 'value' => 'high']]], ['status' => 'closed', 'priority' => 'high'], true],
			'combinator all, one fails' => [['all' => [['field' => 'status', 'operator' => 'equals', 'value' => 'open'], ['field' => 'priority', 'operator' => 'equals', 'value' => 'high']]], ['status' => 'open', 'priority' => 'low'], false],
			'unparsable map fails closed' => [['status' => ['operator' => 'nonsense', 'value' => 'x']], ['status' => 'x'], false],
			'empty filter still matches nothing' => [[], ['status' => 'open'], false],
			'clause shape keeps its text comparison' => [['field' => 'code', 'operator' => 'equals', 'value' => 400], ['code' => '400'], true],
			'clause shape: a missing field reads as empty' => [['field' => 'ref', 'operator' => 'notIn', 'values' => ['']], [], false],
		];
	}

	#[DataProvider('cases')]
	public function testCreatedFilter(array $filter, array $data, bool $fires): void {
		$matcher = new NotificationTriggerMatcher(trigger: 'created', context: ['_data' => $data]);

		$this->assertSame($fires, $matcher->matches(['type' => 'created', 'filter' => $filter]));
	}
}
