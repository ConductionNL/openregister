<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Confidentiality;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadAsk;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The question ConfidentialityReadGate answers: its defaults and the two bypasses it reads.
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(ConfidentialityReadAsk::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class ConfidentialityReadAskTest extends TestCase {

	/**
	 * A fresh ask for a read of an object of a schema.
	 *
	 * @return ConfidentialityReadAsk
	 */
	private static function ask(): ConfidentialityReadAsk {
		return new ConfidentialityReadAsk(schema: new Schema(), action: 'read');
	}

	public function testAnUnfilledAskIsAnAnonymousCallerWithoutGroupsAboutNoObject(): void {
		$ask = self::ask();

		$this->assertSame('read', $ask->action);
		$this->assertSame([], $ask->envelope);
		$this->assertNull($ask->owner);
		$this->assertNull($ask->userId);
		$this->assertSame([], $ask->groups);
		$this->assertNull($ask->administrator);
		$this->assertFalse($ask->byAdministrator());
		$this->assertFalse($ask->byOwner());
	}

	public function testTheStepsFillTheObjectAndTheCaller(): void {
		$ask = self::ask()
			->about(envelope: ['confidentialityTier' => 'confidential'], owner: 'pieter')
			->askedBy(userId: 'jan', groups: ['raadsleden'])
			->administrator(administrator: false);

		$this->assertSame(['confidentialityTier' => 'confidential'], $ask->envelope);
		$this->assertSame('pieter', $ask->owner);
		$this->assertSame('jan', $ask->userId);
		$this->assertSame(['raadsleden'], $ask->groups);
		$this->assertFalse($ask->administrator);
	}

	public function testTheAdminGroupPassesOnlyWithoutAVerdict(): void {
		$this->assertTrue(self::ask()->askedBy(userId: 'root', groups: ['admin'])->byAdministrator());
		$this->assertFalse(self::ask()->askedBy(userId: 'root', groups: ['admin'])->administrator(administrator: false)->byAdministrator());
		$this->assertTrue(self::ask()->askedBy(userId: 'root', groups: [])->administrator(administrator: true)->byAdministrator());
	}

	public function testOnlyASignedInOwnerPassesAsOwner(): void {
		$this->assertTrue(self::ask()->about(envelope: [], owner: 'pieter')->askedBy(userId: 'pieter', groups: [])->byOwner());
		$this->assertFalse(self::ask()->about(envelope: [], owner: 'pieter')->askedBy(userId: 'jan', groups: [])->byOwner());
		$this->assertFalse(self::ask()->about(envelope: [], owner: null)->askedBy(userId: null, groups: [])->byOwner());
	}
}
