<?php

/**
 * ObjectDateCalendarTarget: the scope the feed's event generator lists for a platform calendar.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Calendar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Calendar;

use Error;
use OCA\OpenRegister\Calendar\ObjectDateCalendarTarget;
use OCA\OpenRegister\Db\CalendarFeedToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A target is a schema or a saved view, named by its scope type and id, and never changes once built.
 */
#[CoversClass(ObjectDateCalendarTarget::class)]
#[UsesClass(CalendarFeedToken::class)]
final class ObjectDateCalendarTargetTest extends TestCase {

	/**
	 * A schema target keeps its scope type and id.
	 *
	 * @return void
	 */
	public function testASchemaTargetKeepsItsScope(): void {
		$target = new ObjectDateCalendarTarget(scopeType: CalendarFeedToken::SCOPE_SCHEMA, scopeId: '12');

		$this->assertSame(expected: CalendarFeedToken::SCOPE_SCHEMA, actual: $target->scopeType);
		$this->assertSame(expected: '12', actual: $target->scopeId);
	}//end testASchemaTargetKeepsItsScope()

	/**
	 * A saved-view target keeps its scope type and id.
	 *
	 * @return void
	 */
	public function testASavedViewTargetKeepsItsScope(): void {
		$target = new ObjectDateCalendarTarget(scopeType: CalendarFeedToken::SCOPE_VIEW, scopeId: 'view-uuid');

		$this->assertSame(expected: CalendarFeedToken::SCOPE_VIEW, actual: $target->scopeType);
		$this->assertSame(expected: 'view-uuid', actual: $target->scopeId);
	}//end testASavedViewTargetKeepsItsScope()

	/**
	 * A target cannot be repointed after it is built.
	 *
	 * @return void
	 */
	public function testATargetCannotBeRepointed(): void {
		$target = new ObjectDateCalendarTarget(scopeType: CalendarFeedToken::SCOPE_SCHEMA, scopeId: '12');

		$this->expectException(exception: Error::class);
		$this->expectExceptionMessage(message: 'readonly');

		// @phpstan-ignore-next-line assign.readOnlyProperty
		$target->scopeId = '13';
	}//end testATargetCannotBeRepointed()
}//end class
