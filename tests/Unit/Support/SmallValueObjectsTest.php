<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for small value objects whose methods no test named:
 * RegisterLanguages (a register without languages speaks Dutch only),
 * SchemaAnnotation (a written null is written but has no value; only an array
 * is a block), FlowStreamVisits (one-stream runs, parked/refused/exhausted
 * streams, exhausted forgotten between passes) and ShareDraft (immutable
 * withers, trimmed recipient, the share types that need one, blank password
 * and expiration read as none, a bad expiration answers 400).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Db\Register\RegisterLanguages;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation;
use OCA\OpenRegister\Service\Flow\FlowStreamVisits;
use OCA\OpenRegister\Service\ShareDraft;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\Register\RegisterLanguages::class)]
#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowStreamVisits::class)]
#[CoversClass(\OCA\OpenRegister\Service\ShareDraft::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class SmallValueObjectsTest extends TestCase {

	public function testARegisterWithoutLanguagesSpeaksDutch(): void {
		$languages = new RegisterLanguages();

		$this->assertSame('nl', $languages->defaultOf(null));
		$this->assertSame('nl', $languages->defaultOf([]));
		$this->assertSame('en', $languages->defaultOf(['en', 'nl']));
		$this->assertTrue($languages->has(null, 'nl'));
		$this->assertTrue($languages->has([], 'nl'));
		$this->assertFalse($languages->has(null, 'en'));
		$this->assertTrue($languages->has(['en', 'de'], 'de'));
		$this->assertFalse($languages->has(['en', 'de'], 'nl'));
		$this->assertFalse($languages->has(['en'], 'EN'));
	}

	/**
	 * A schema whose configuration holds exactly what is given (the real setter keeps only keys it validates).
	 *
	 * @param array<string, mixed>|null $configuration The configuration getConfiguration answers.
	 *
	 * @return Schema The schema.
	 */
	private function schema(?array $configuration): Schema {
		// The configuration is returned as given, past the setter's validation.
		$schema = new class($configuration) extends Schema {
			/**
			 * @param array<string, mixed>|null $givenConfiguration The configuration.
			 */
			public function __construct(private readonly ?array $givenConfiguration) {
				parent::__construct();
			}

			/**
			 * The configuration this test pins.
			 *
			 * @return ?array
			 */
			public function getConfiguration(): ?array {
				return $this->givenConfiguration;
			}
		};
		$schema->setProperties(['title' => ['type' => 'string']]);
		$schema->setSlug('zaak');
		return $schema;
	}

	public function testABlockAnnotation(): void {
		$annotation = new SchemaAnnotation($this->schema(['lifecycle' => ['states' => ['open']], 'other' => 1]), 'lifecycle');

		$this->assertTrue($annotation->isBlock());
		$this->assertTrue($annotation->isWritten());
		$this->assertTrue($annotation->hasValue());
		$this->assertSame(['states' => ['open']], $annotation->block());
		$this->assertSame(1, $annotation->configured('other'));
		$this->assertSame(
			['properties' => ['title' => ['type' => 'string']], 'lifecycle' => ['states' => ['open']]],
			$annotation->shape()
		);
		$this->assertSame('lifecycle annotation on schema "zaak"', $annotation->label());
	}

	public function testAWrittenNullIsWrittenButHasNoValue(): void {
		$annotation = new SchemaAnnotation($this->schema(['lifecycle' => null]), 'lifecycle');

		$this->assertTrue($annotation->isWritten());
		$this->assertFalse($annotation->hasValue());
		$this->assertFalse($annotation->isBlock());
		$this->assertSame([], $annotation->block());
	}

	public function testAScalarIsAValueButNotABlock(): void {
		$annotation = new SchemaAnnotation($this->schema(['lifecycle' => 'open']), 'lifecycle');

		$this->assertTrue($annotation->hasValue());
		$this->assertFalse($annotation->isBlock());
		$this->assertSame([], $annotation->block());
	}

	public function testAnAbsentAnnotation(): void {
		foreach ([null, [], ['other' => 1]] as $configuration) {
			$annotation = new SchemaAnnotation($this->schema($configuration), 'lifecycle');
			$this->assertFalse($annotation->isWritten());
			$this->assertFalse($annotation->hasValue());
			$this->assertNull($annotation->value());
		}
	}

	public function testStreamVisits(): void {
		$visits = new FlowStreamVisits();
		$this->assertTrue($visits->mayVisit('a'));

		$visits->park('a');
		$visits->refuse('b');
		$visits->exhaust('c');
		$this->assertFalse($visits->mayVisit('a'));
		$this->assertFalse($visits->mayVisit('b'));
		$this->assertFalse($visits->mayVisit('c'));
		$this->assertTrue($visits->mayVisit('d'));
		$this->assertTrue($visits->isParked('a'));
		$this->assertFalse($visits->isParked('b'));

		$visits->forgetExhausted();
		$this->assertTrue($visits->mayVisit('c'));
		$this->assertFalse($visits->mayVisit('a'));
		$this->assertFalse($visits->mayVisit('b'));
	}

	public function testAOneStreamRunVisitsThatStreamOnly(): void {
		$visits = new FlowStreamVisits('only');

		$this->assertTrue($visits->mayVisit('only'));
		$this->assertFalse($visits->mayVisit('other'));
		$visits->park('only');
		$this->assertFalse($visits->mayVisit('only'));
		$this->assertTrue($visits->isParked('only'));
	}

	public function testShareDraftWithersCopy(): void {
		$draft = new ShareDraft(fileId: 5, shareType: IShare::TYPE_USER);
		$withRecipient = $draft->withRecipient('  sanne ', 17);
		$protected = $withRecipient->withProtection('secret', '2027-01-31');

		$this->assertNull($draft->recipient());
		$this->assertSame(0, $draft->permissions());
		$this->assertSame('sanne', $withRecipient->recipient());
		$this->assertSame(17, $withRecipient->permissions());
		$this->assertNull($withRecipient->password());
		$this->assertSame('secret', $protected->password());
		$this->assertSame('2027-01-31', $protected->expiresAt()?->format('Y-m-d'));
		$this->assertSame('sanne', $protected->recipient());
		$this->assertSame(5, $protected->fileId);
	}

	public function testUserGroupAndEmailSharesNeedARecipient(): void {
		foreach ([IShare::TYPE_USER, IShare::TYPE_GROUP, IShare::TYPE_EMAIL] as $type) {
			$draft = new ShareDraft(fileId: 1, shareType: $type);
			$this->assertTrue($draft->lacksRecipient(), (string) $type);
			$this->assertTrue($draft->withRecipient('   ', 1)->lacksRecipient(), (string) $type);
			$this->assertFalse($draft->withRecipient('x', 1)->lacksRecipient(), (string) $type);
		}

		$this->assertFalse((new ShareDraft(fileId: 1, shareType: IShare::TYPE_LINK))->lacksRecipient());
	}

	public function testBlankProtectionReadsAsNone(): void {
		$draft = (new ShareDraft(fileId: 1, shareType: IShare::TYPE_LINK))->withProtection('  ', ' ');

		$this->assertNull($draft->password());
		$this->assertNull($draft->expiresAt());
		$this->assertSame(' pass ', $draft->withProtection(' pass ', null)->password());
	}

	public function testABadExpirationAnswers400(): void {
		$draft = (new ShareDraft(fileId: 1, shareType: IShare::TYPE_LINK))->withProtection(null, 'not a date');

		try {
			$draft->expiresAt();
			$this->fail('a bad expiration should be refused');
		} catch (Exception $e) {
			$this->assertSame('Invalid expiration date', $e->getMessage());
			$this->assertSame(400, $e->getCode());
		}
	}
}
