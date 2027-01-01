<?php

/**
 * Unit tests for the EscalationAudience value object.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Timer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

use OCA\OpenRegister\Service\Flow\Timer\EscalationAudience;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The subject task and role bindings an escalation rung reaches. Every constructor argument is carried unchanged.
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(EscalationAudience::class)]
final class EscalationAudienceValueTest extends TestCase {

	/**
	 * Each argument comes back on its own public property, by identity.
	 *
	 * @return void
	 */
	public function testCarriesEveryArgumentUnchanged(): void {
		$subject = null;
		$roleBindings = ['manager' => ['bob']];

		$value = new EscalationAudience(subject: $subject, roleBindings: $roleBindings);

		$this->assertSame($subject, $value->subject);
		$this->assertSame($roleBindings, $value->roleBindings);

	}//end testCarriesEveryArgumentUnchanged()
}//end class
