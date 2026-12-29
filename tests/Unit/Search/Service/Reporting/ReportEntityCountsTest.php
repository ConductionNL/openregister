<?php

/**
 * An `entities` report section counts one kind of OpenRegister entity, refuses an unknown kind and
 * reads the entities through the mappers, which hand the reader only what they may read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ConnectedSourcesInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\ConfigurationCountInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\WebhookLogStatisticsInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportEntityCounts;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Search\Service\Reporting\ReportEntityCounts
 * @covers \OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource
 */
class ReportEntityCountsTest extends TestCase {

	private function counts(bool $admin = true, string $uid = 'ann'): ReportEntityCounts {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('findAll')->willReturn([1, 2, 3]);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findAll')->willReturn([1, 2, 3, 4, 5]);
		$sources = $this->createMock(ConnectedSourcesInterface::class);
		$sources->method('connectedSources')->willReturn([1, 2]);
		$configurations = $this->createMock(ConfigurationCountInterface::class);
		$configurations->method('countReadable')->willReturn(1);
		$organisations = $this->createMock(OrganisationMapperInterface::class);
		$organisations->method('findByUserId')->willReturnCallback(static fn (string $user): array => ($user === 'ann' ? [1, 2, 3, 4] : [1]));
		$logs = $this->createMock(WebhookLogStatisticsInterface::class);
		$logs->method('getStatistics')->with(0)->willReturn(['total' => 42, 'successful' => 40, 'failed' => 2]);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($uid === '' ? null : $user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($admin);

		return new ReportEntityCounts($registers, $schemas, $sources, $configurations, $organisations, $logs, $session, $groups);
	}

	private function sectionRun(string $entity, string $type = 'total'): ReportSectionRun {
		$section = ['type' => $type, 'entity' => $entity, 'title' => 'Count'];
		$source = new ReportSectionSource(template: ['dataSource' => ['type' => 'entities']], section: $section);

		return new ReportSectionRun($source, $section, new ReportPeriod('2026-01-01', '2026-03-31'));
	}

	public function testASectionCountsOneKindOfEntity(): void {
		$counts = $this->counts();

		self::assertSame([['key' => 'Count', 'value' => 5]], $counts->data($this->sectionRun('schema'))['groups']);
		self::assertSame(3, $counts->data($this->sectionRun('register'))['groups'][0]['value']);
	}

	public function testEveryKindTheOverviewNeedsIsCounted(): void {
		$expected = ['register' => 3, 'schema' => 5, 'source' => 2, 'configuration' => 1, 'organisation' => 4, 'webhookLog' => 42];
		$counts = $this->counts();
		$actual = [];
		foreach (ReportSectionSource::ENTITIES as $entity) {
			$actual[$entity] = $counts->data($this->sectionRun($entity))['groups'][0]['value'];
		}

		self::assertSame($expected, $actual);
	}

	public function testAnUnknownKindIsRefusedNamingTheAllowedKinds(): void {
		try {
			new ReportSectionSource(template: ['dataSource' => ['type' => 'entities']], section: ['entity' => 'widget']);
			self::fail('accepted an unknown kind');
		} catch (InvalidArgumentException $refused) {
			self::assertStringContainsString('register, schema, source, configuration, organisation, webhookLog', $refused->getMessage());
		}
	}

	public function testASectionWithoutAKindIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		new ReportSectionSource(template: ['dataSource' => ['type' => 'entities']], section: []);
	}

	public function testOnlyATotalCanCountEntities(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->counts()->data($this->sectionRun('schema', 'grouped'));
	}

	public function testOrganisationsAreCountedForTheReaderOnly(): void {
		self::assertSame(4, $this->counts(true, 'ann')->data($this->sectionRun('organisation'))['groups'][0]['value']);
		self::assertSame(1, $this->counts(false, 'bob')->data($this->sectionRun('organisation'))['groups'][0]['value']);
	}

	public function testWebhookLogsAreForAdministratorsOnly(): void {
		foreach ([$this->counts(false, 'bob'), $this->counts(true, '')] as $counts) {
			try {
				$counts->data($this->sectionRun('webhookLog'));
				self::fail('counted webhook logs for a non-administrator');
			} catch (NotAuthorizedException $refused) {
				self::assertStringContainsString('administrator', $refused->getMessage());
			}
		}
	}
}
