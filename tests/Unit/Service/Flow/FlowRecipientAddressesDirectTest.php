<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of FlowRecipientAddresses' two resolvers: a literal is a user,
 * then a group (expanded), then an address (only when addresses are
 * accepted), else unknown; a template field resolves its relation, splits
 * off external addresses (bare or mapped, never a known user or a mapped
 * user id) and reports candidates that resolved to nobody.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageAudienceInterface;
use OCA\OpenRegister\Notifications\Service\Notification\RecipientSource;
use OCA\OpenRegister\Service\Flow\FlowRecipientAddresses;
use OCA\OpenRegister\Service\Flow\RecipientLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowRecipientAddresses::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowScalarText::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\RecipientLookup::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\RecipientSource::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\RecipientScope::class)]
final class FlowRecipientAddressesDirectTest extends TestCase {

	/**
	 * What the resolver last received for a relation, per field.
	 *
	 * @var array<string, mixed>
	 */
	private array $relationValues = [];

	private function addresses(): FlowRecipientAddresses {
		$users = ['anna', 'bo', 'cy', 'dee@example.org'];
		$resolver = $this->createMock(MessageAudienceInterface::class);
		$resolver->method('userExists')->willReturnCallback(static fn (string $uid): bool => in_array($uid, $users, true));
		$resolver->method('groupExists')->willReturnCallback(static fn (string $gid): bool => $gid === 'kcc');
		$resolver->method('extractUidsFromRelation')->willReturnCallback([self::class, 'uidsOf']);
		$resolver->method('resolveFromSource')->willReturnCallback(
			function (array $spec, RecipientSource $source) use ($users): array {
				if ($spec[0]['kind'] === 'groups') {
					$this->assertSame(['kcc'], $spec[0]['groups']);
					return ['uids' => [3 => 'anna', 7 => 'cy']];
				}

				$field = $spec[0]['relation'];
				$this->relationValues[$field] = $source->data[$field];
				return ['uids' => array_values(array_intersect(self::uidsOf($source->data[$field]), $users))];
			}
		);
		return new FlowRecipientAddresses($resolver);
	}//end addresses()

	public static function uidsOf(mixed $value): array {
		$uids = [];
		foreach ((array)$value as $entry) {
			if (is_string($entry) === true) {
				$uids[] = $entry;
			} else if (is_array($entry) === true && isset($entry['userId']) === true) {
				$uids[] = $entry['userId'];
			}
		}

		return $uids;
	}//end uidsOf()

	public function testALiteralIsAUserThenAGroupThenAnAddress(): void {
		$addresses = $this->addresses();
		$this->assertSame(['uids' => ['bo'], 'addresses' => [], 'unknown' => []], $addresses->resolveLiteral('bo', true));
		$this->assertSame(['uids' => ['anna', 'cy'], 'addresses' => [], 'unknown' => []], $addresses->resolveLiteral('kcc', false));
		$this->assertSame(
			['uids' => [], 'addresses' => [['address' => 'x@example.org', 'name' => '']], 'unknown' => []],
			$addresses->resolveLiteral('x@example.org', true)
		);
		$this->assertSame(['uids' => ['dee@example.org'], 'addresses' => [], 'unknown' => []], $addresses->resolveLiteral('dee@example.org', true));
		$this->assertSame(['uids' => [], 'addresses' => [], 'unknown' => ['x@example.org']], $addresses->resolveLiteral('x@example.org', false));
		$this->assertSame(['uids' => [], 'addresses' => [], 'unknown' => ['ghost']], $addresses->resolveLiteral('ghost', true));
	}//end testALiteralIsAUserThenAGroupThenAnAddress()

	public function testATemplateResolvesItsRelationAndReportsUnknownCandidates(): void {
		$lookup = new RecipientLookup(['behandelaar' => ['anna', 'ghost', 'x@example.org']], false);
		$this->assertSame(
			['uids' => ['anna'], 'addresses' => [], 'unknown' => ['ghost', 'x@example.org']],
			$this->addresses()->resolveTemplate('behandelaar', $lookup)
		);
		$this->assertSame(['uids' => [], 'addresses' => [], 'unknown' => []], $this->addresses()->resolveTemplate('missing', $lookup));
	}//end testATemplateResolvesItsRelationAndReportsUnknownCandidates()

	public function testATemplateSplitsOffExternalAddressesWhenAccepted(): void {
		$addresses = $this->addresses();
		$lookup = new RecipientLookup(
			[
				'aanvrager' => [
					' x@example.org ',
					'dee@example.org',
					'bo',
					['email' => 'y@example.org', 'name' => 'Yara'],
					['emailAddress' => 'z@example.org', 'displayName' => 'Zed'],
					['userId' => 'cy', 'email' => 'cy@example.org'],
					['name' => 'no address'],
					7,
				],
			],
			true
		);

		$result = $addresses->resolveTemplate('aanvrager', $lookup);
		$this->assertSame(
			[
				['address' => 'x@example.org', 'name' => ''],
				['address' => 'y@example.org', 'name' => 'Yara'],
				['address' => 'z@example.org', 'name' => 'Zed'],
			],
			$result['addresses']
		);
		$rest = ['dee@example.org', 'bo', ['userId' => 'cy', 'email' => 'cy@example.org'], ['name' => 'no address'], 7];
		$this->assertSame($rest, $this->relationValues['aanvrager']);
		$this->assertSame(['dee@example.org', 'bo', 'cy'], $result['uids']);
	}//end testATemplateSplitsOffExternalAddressesWhenAccepted()

	public function testASingleRecipientMapOrStringIsTreatedAsAList(): void {
		$addresses = $this->addresses();
		$map = ['email' => 'y@example.org', 'name' => 'Yara'];
		$found = $addresses->resolveTemplate('contact', new RecipientLookup(['contact' => $map], true))['addresses'];
		$this->assertSame([['address' => 'y@example.org', 'name' => 'Yara']], $found);
		$this->assertSame([], $this->relationValues['contact']);

		$found = $addresses->resolveTemplate('contact', new RecipientLookup(['contact' => 'x@example.org'], true))['addresses'];
		$this->assertSame([['address' => 'x@example.org', 'name' => '']], $found);

		$addresses->resolveTemplate('contact', new RecipientLookup(['contact' => $map], false));
		$this->assertSame([$map], $this->relationValues['contact']);

		$alt = ['emailAddress' => 'z@example.org', 'displayName' => 'Zed'];
		$found = $addresses->resolveTemplate('contact', new RecipientLookup(['contact' => $alt], true))['addresses'];
		$this->assertSame([['address' => 'z@example.org', 'name' => 'Zed']], $found);

		$notAMap = ['title' => 'Melding'];
		$addresses->resolveTemplate('contact', new RecipientLookup(['contact' => $notAMap], false));
		$this->assertSame($notAMap, $this->relationValues['contact']);

		$addresses->resolveTemplate('contact', new RecipientLookup(['contact' => 12], true));
		$this->assertSame(12, $this->relationValues['contact']);
	}//end testASingleRecipientMapOrStringIsTreatedAsAList()
}//end class
