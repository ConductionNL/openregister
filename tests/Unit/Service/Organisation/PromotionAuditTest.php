<?php

/**
 * Unit tests for the audit entries a promotion writes.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Organisation
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/environment-otap/spec.md#requirement-configuration-promotion-must-transfer-settings-between-otap-environments
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Organisation;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntryWriterInterface;
use OCA\OpenRegister\Service\Organisation\PromotionAudit;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * PromotionAudit writes one entry into each organisation, as the promoting user, and lets a failed write through.
 */
#[CoversClass(PromotionAudit::class)]
final class PromotionAuditTest extends TestCase {

	private const RESULT = [
		'source' => 'org-src',
		'target' => 'org-tgt',
		'set' => ['uuid' => 'set-9', 'name' => 'n'],
		'components' => ['schema' => 2],
	];

	/**
	 * The entries written, per call.
	 *
	 * @var list<list<AuditEntry>>
	 */
	private array $written = [];

	public function testEachOrganisationGetsOneEntryAsThePromotingUser(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$user->method('getDisplayName')->willReturn('Admin');

		$this->audit(user: $user)->record(source: $this->organisation('org-src'), target: $this->organisation('org-tgt'), result: self::RESULT);

		$this->assertCount(1, $this->written);
		[$source, $target] = $this->written[0];
		$this->assertSame('org-src', $source->change->objectUuid);
		$this->assertSame('org-tgt', $target->change->objectUuid);
		$this->assertSame('org-tgt', $target->actor->organisationId);
		$this->assertSame(PromotionAudit::ACTION_PROMOTED, $source->change->action);
		$this->assertSame(['admin', 'Admin'], [$source->actor->user, $source->actor->userName]);
		$this->assertSame(
			['old' => null, 'new' => ['source' => 'org-src', 'target' => 'org-tgt', 'set' => 'set-9', 'components' => ['schema' => 2]]],
			$target->change->changed['promotion']
		);
		$this->assertNotSame($source->uuid, $target->uuid);
	}//end testEachOrganisationGetsOneEntryAsThePromotingUser()

	public function testWithoutAUserTheSystemPromotesAndASetWithoutUuidIsNull(): void {
		$result = self::RESULT;
		$result['set'] = [];

		$this->audit(user: null)->record(source: $this->organisation('org-src'), target: $this->organisation('org-tgt'), result: $result);

		$entry = $this->written[0][0];
		$this->assertSame(['system', 'System'], [$entry->actor->user, $entry->actor->userName]);
		$this->assertNull($entry->change->changed['promotion']['new']['set']);
	}//end testWithoutAUserTheSystemPromotesAndASetWithoutUuidIsNull()

	public function testAFailedWriteReachesTheCaller(): void {
		$writer = $this->createMock(AuditEntryWriterInterface::class);
		$writer->method('writeAuditEntries')->willThrowException(new RuntimeException('trail down'));

		$this->expectExceptionMessage('trail down');
		(new PromotionAudit(auditEntries: $writer, userSession: $this->createMock(IUserSession::class)))
			->record(source: $this->organisation('a'), target: $this->organisation('b'), result: self::RESULT);
	}//end testAFailedWriteReachesTheCaller()

	private function audit(?IUser $user): PromotionAudit {
		$writer = $this->createMock(AuditEntryWriterInterface::class);
		$writer->method('writeAuditEntries')->willReturnCallback(
			function (array $entries): void {
				$this->written[] = $entries;
			}
		);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new PromotionAudit(auditEntries: $writer, userSession: $session);
	}//end audit()

	private function organisation(string $uuid): Organisation {
		$organisation = new Organisation();
		$organisation->setUuid($uuid);

		return $organisation;
	}//end organisation()
}//end class
