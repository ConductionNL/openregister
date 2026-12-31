<?php

/**
 * Unit tests for the parts around the connection report: the kind's options
 * and run, the `@admins` recipient expansion, and the registry reader.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Connection
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-a-report-can-go-to-all-administrators
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Connection;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Service\AdminRecipientExpander;
use OCA\OpenRegister\Kernel\Contracts\ScheduledTemplateReportInterface;
use OCA\OpenRegister\Service\Connection\ConnectionHealthTemplateMail;
use OCA\OpenRegister\Service\Connection\ConnectionReportKind;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the connection report's options, recipients and reads.
 */
#[CoversClass(\OCA\OpenRegister\Service\Connection\ConnectionReportKind::class)]
#[CoversClass(\OCA\OpenRegister\Service\AdminRecipientExpander::class)]
#[UsesClass(\OCA\OpenRegister\Service\Connection\ConnectionHealthTemplateMail::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\Integrations\ConnectionHealthOptions::class)]
final class ConnectionReportPartsTest extends TestCase {

	/**
	 * Options default to every day and 24 hours, and are refused when malformed.
	 *
	 * @return void
	 */
	public function testOptionsDefaultAndRefuse(): void {
		$this->assertSame(['onlyWhenAttention' => false, 'lookbackHours' => 24], ConnectionReportKind::options(options: null));
		$this->assertSame(['onlyWhenAttention' => true, 'lookbackHours' => 168], ConnectionReportKind::options(options: ['onlyWhenAttention' => true, 'lookbackHours' => 168]));

		foreach ([['lookbackHours' => 0], ['lookbackHours' => 169], ['lookbackHours' => '24'], ['onlyWhenAttention' => 'yes'], 'nope'] as $bad) {
			try {
				ConnectionReportKind::options(options: $bad);
				$this->fail('Accepted ' . json_encode($bad));
			} catch (InvalidArgumentException $e) {
				$this->assertNotSame('', $e->getMessage());
			}
		}
	}//end testOptionsDefaultAndRefuse()

	/**
	 * A run renders the template over the lookback, as json for the mail and csv for the
	 * attachment, and is quiet only when asked and nothing needs attention.
	 *
	 * @return void
	 */
	public function testARunIsQuietOnlyWhenAskedAndAllClear(): void {
		$clear = json_encode(['sections' => []]);
		$busy = json_encode(['sections' => [['key' => 'attention-failed', 'title' => 'Failed', 'type' => 'grouped', 'groups' => [['key' => 'sync-1', 'value' => 1], ['key' => 'sync-2', 'value' => 3]]]]]);
		$asked = [];
		$templates = $this->createMock(ScheduledTemplateReportInterface::class);
		$templates->method('run')->willReturnCallback(
			static function (array $options) use (&$asked, $clear, $busy): array {
				$asked[] = $options;
				$json = $clear;
				if (count($asked) === 3) {
					$json = $busy;
				}

				if ($options['format'] === 'csv') {
					return ['bytes' => "\u{FEFF}a,b\r\n1,2\r\n\r\n3,4\r\n", 'rowCount' => 0, 'extension' => 'csv'];
				}

				return ['bytes' => $json, 'rowCount' => 0, 'extension' => 'json'];
			}
		);
		$l10n = $this->createMock(\OCP\IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));
		$kind = new ConnectionReportKind(templates: $templates, mail: new ConnectionHealthTemplateMail(l10n: $l10n));
		$now = new DateTimeImmutable('2026-11-13T07:00:00+00:00');

		$quiet = $kind->run(options: ['onlyWhenAttention' => true], now: $now);
		$busyRun = $kind->run(options: ['onlyWhenAttention' => true, 'lookbackHours' => 48], now: $now);
		$everyDay = $kind->run(options: [], now: $now);

		$this->assertTrue($quiet['quiet']);
		$this->assertFalse($busyRun['quiet']);
		$this->assertSame(2, $busyRun['attention']);
		$this->assertSame('Connection report 2026-11-13: 2 need attention', $busyRun['subject']);
		$this->assertSame(3, $busyRun['rowCount']);
		$this->assertStringStartsWith("\u{FEFF}a,b", $busyRun['bytes']);
		$this->assertFalse($everyDay['quiet']);
		$this->assertSame(0, $everyDay['attention']);
		$this->assertSame(
			['templateId' => 'connection-health-report', 'period' => 'last-hours', 'hours' => 48, 'format' => 'json'],
			$asked[2]
		);
		$this->assertSame('csv', $asked[3]['format']);
		$this->assertSame(24, $asked[0]['hours']);
	}//end testARunIsQuietOnlyWhenAskedAndAllClear()

	/**
	 * `@admins` expands to the administrators with an address; the others and the overflow are named.
	 *
	 * @return void
	 */
	public function testAdminsExpandWithNotes(): void {
		$users = [];
		foreach (['carol' => 'carol@example.nl', 'alice' => 'alice@example.nl', 'bob' => ''] as $uid => $address) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$user->method('getEMailAddress')->willReturn($address);
			$user->method('getDisplayName')->willReturn(ucfirst($uid));
			$users[] = $user;
		}

		$group = $this->createMock(IGroup::class);
		$group->method('getUsers')->willReturn($users);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->with('admin')->willReturn($group);
		$expander = new AdminRecipientExpander(groups: $groups);

		$all = $expander->expand(configured: ['ops@example.nl', '@admins'], cap: 20);
		$capped = $expander->expand(configured: ['ops@example.nl', '@admins'], cap: 2);

		$this->assertSame(['ops@example.nl' => 'ops@example.nl', 'alice@example.nl' => 'Alice', 'carol@example.nl' => 'Carol'], $all['recipients']);
		$this->assertSame(['Administrators without an e-mail address were skipped: bob.'], $all['notes']);
		$this->assertSame(['ops@example.nl', 'alice@example.nl'], array_keys($capped['recipients']));
		$this->assertSame('1 recipients were left out, over the cap of 2.', $capped['notes'][1]);
	}//end testAdminsExpandWithNotes()
}//end class
