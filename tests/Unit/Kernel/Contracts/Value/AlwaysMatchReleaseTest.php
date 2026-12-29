<?php

declare(strict_types=1);

/**
 * AlwaysMatchRelease: the change a relation decision makes, carried whole to the always-match check.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Value
 *
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
 */

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Value;

use OCA\OpenRegister\Kernel\Contracts\Value\AlwaysMatchRelease;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for AlwaysMatchRelease.
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
 */
#[CoversClass(AlwaysMatchRelease::class)]
class AlwaysMatchReleaseTest extends TestCase {

	/**
	 * The rule, the decision fields and the note are kept as given.
	 *
	 * @return void
	 */
	public function testItKeepsTheRuleFieldsAndNote(): void {
		$release = new AlwaysMatchRelease(policyMatch: 'u-3', fields: ['decision' => 'release'], note: 'Openbaar ambt');

		$this->assertSame('u-3', $release->policyMatch);
		$this->assertSame(['decision' => 'release'], $release->fields);
		$this->assertSame('Openbaar ambt', $release->note);
	}//end testItKeepsTheRuleFieldsAndNote()

	/**
	 * Without a note, the release carries none.
	 *
	 * @return void
	 */
	public function testTheNoteDefaultsToNone(): void {
		$release = new AlwaysMatchRelease(policyMatch: null, fields: []);

		$this->assertNull($release->policyMatch);
		$this->assertNull($release->note);
	}//end testTheNoteDefaultsToNone()
}//end class
