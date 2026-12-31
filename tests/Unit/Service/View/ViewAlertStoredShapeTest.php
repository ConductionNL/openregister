<?php

/**
 * Direct tests of ViewAlert::jsonSerialize(): the block a view stores.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\View
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/saved-search-views/spec.md#requirement-a-view-may-declare-a-count-alert
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\View;

use OCA\OpenRegister\Service\View\ViewAlert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\View\ViewAlert::class)]
#[UsesClass(\OCA\OpenRegister\Service\View\ViewAlertLine::class)]
class ViewAlertStoredShapeTest extends TestCase {

	/**
	 * Every field is stored under its own name, in a fixed order.
	 *
	 * @return void
	 */
	public function testStoresEveryFieldUnderItsName(): void {
		$alert = ViewAlert::parse(['operator' => 'lte', 'threshold' => 3, 'recipients' => ['teamlead', 'bob'], 'channels' => ['mail'], 'every' => 3600]);

		$this->assertNotNull($alert);
		$this->assertSame(
			['operator' => 'lte', 'threshold' => 3, 'recipients' => ['teamlead', 'bob'], 'channels' => ['mail'], 'every' => 3600],
			$alert->jsonSerialize()
		);
	}

	/**
	 * The defaults a parse filled in are what is stored, and the stored block parses to the same alert.
	 *
	 * @return void
	 */
	public function testStoresTheDefaultsAndRoundTrips(): void {
		$alert = ViewAlert::parse(['operator' => 'gte', 'threshold' => 20, 'recipients' => ['teamlead']]);
		$this->assertNotNull($alert);

		$stored = json_decode((string)json_encode($alert), true);
		$this->assertSame(['nc-notification'], $stored['channels']);
		$this->assertSame(ViewAlert::MIN_EVERY, $stored['every']);
		$this->assertSame($stored, ViewAlert::parse($stored)?->jsonSerialize());
	}
}
