<?php

declare(strict_types=1);

/**
 * Characterisation tests for AuditTrailController::withActionPrefix().
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\AuditTrailController;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * A wildcard action becomes an action prefix; anything else is kept.
 */
class AuditTrailActionPrefixTest extends TestCase
{
	/**
	 * Call the helper.
	 *
	 * @param array $filters The filters.
	 *
	 * @return array The filters after the helper.
	 */
	private static function withActionPrefix(array $filters): array {
		return (new ReflectionMethod(AuditTrailController::class, 'withActionPrefix'))->invoke(null, $filters);
	}//end withActionPrefix()

	/**
	 * `settings.*` moves to actionPrefix `settings.`; an explicit prefix wins; a plain action stays.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#scenario-the-admin-list-filters-on-an-action-prefix
	 *
	 * @return void
	 */
	public function testWildcardActionBecomesPrefix(): void {
		$this->assertSame(
			['action' => null, 'actionPrefix' => 'settings.'],
			self::withActionPrefix(['action' => 'settings.*', 'actionPrefix' => null])
		);
		$this->assertSame(
			['action' => null, 'actionPrefix' => 'kept'],
			self::withActionPrefix(['action' => 'settings.*', 'actionPrefix' => 'kept'])
		);
		$this->assertSame(
			['action' => 'create', 'actionPrefix' => null],
			self::withActionPrefix(['action' => 'create', 'actionPrefix' => null])
		);
	}//end testWildcardActionBecomesPrefix()
}//end class
