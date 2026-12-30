<?php

/**
 * Direct tests for AuditSink::renderLine(): one JSON line per entry, the canonical form plus the line version,
 * the purpose and whether the row is sealed, slashes and non-ASCII left as they are.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit and Entity __call use positional args.

use DateTime;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Service\Audit\AuditSink;
use OCA\OpenRegister\Service\Audit\AuditSinkStatus;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Service\Audit\AuditSink::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditSinkStatus::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailSealedForm::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class AuditSinkRenderLineTest extends TestCase {

	/**
	 * A sink whose configuration is never read.
	 *
	 * @return AuditSink
	 */
	private function sink(): AuditSink {
		$config = $this->createStub(IAppConfig::class);

		return new AuditSink($config, new AuditSinkStatus($config), new NullLogger());
	}

	/**
	 * An entry with a purpose and a path-like, non-ASCII user name.
	 *
	 * @return AuditTrail
	 */
	private static function entry(): AuditTrail {
		$entry = new AuditTrail();
		$entry->setId(4711);
		$entry->setUuid('entry-1');
		$entry->setAction('read');
		$entry->setUser('jan');
		$entry->setUserName('Jan Jansen / Zuiddrecht é');
		$entry->setCreated(new DateTime('2026-09-16T08:00:00+02:00'));
		$entry->setPurpose('brp-adresonderzoek');

		return $entry;
	}

	/**
	 * The line is the canonical form with v, purpose and sealed added, ending in one newline.
	 *
	 * @return void
	 */
	public function testTheLineIsTheCanonicalFormPlusThreeKeys(): void {
		$entry = self::entry();
		$line  = $this->sink()->renderLine($entry);

		$this->assertStringEndsWith("}\n", $line);
		$this->assertSame(1, substr_count($line, "\n"));
		$decoded = json_decode($line, true);
		$this->assertSame(
			array_merge(json_decode(json_encode($entry->jsonSerialize()), true), ['v' => 1, 'purpose' => 'brp-adresonderzoek', 'sealed' => false]),
			$decoded
		);
		$this->assertSame(['v', 'purpose', 'sealed'], array_slice(array_keys($decoded), -3));
	}

	/**
	 * Slashes and non-ASCII characters are written as they are.
	 *
	 * @return void
	 */
	public function testSlashesAndUnicodeAreNotEscaped(): void {
		$line = $this->sink()->renderLine(self::entry());

		$this->assertStringContainsString('Jan Jansen / Zuiddrecht é', $line);
		$this->assertStringNotContainsString('\\/', $line);
		$this->assertStringNotContainsString('\\u00e9', $line);
	}

	/**
	 * A row is sealed only when it carries a non-empty hash.
	 *
	 * @return void
	 */
	public function testARowIsSealedOnlyWithANonEmptyHash(): void {
		$entry = self::entry();
		$this->assertFalse(json_decode($this->sink()->renderLine($entry), true)['sealed']);

		$entry->setHash('');
		$this->assertFalse(json_decode($this->sink()->renderLine($entry), true)['sealed']);

		$entry->setHash('ab12');
		$this->assertTrue(json_decode($this->sink()->renderLine($entry), true)['sealed']);
	}

	/**
	 * An entry without a purpose says so with null.
	 *
	 * @return void
	 */
	public function testAMissingPurposeIsNull(): void {
		$entry = self::entry();
		$entry->setPurpose(null);

		$this->assertNull(json_decode($this->sink()->renderLine($entry), true)['purpose']);
	}
}//end class
