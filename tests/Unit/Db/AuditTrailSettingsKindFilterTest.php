<?php

/**
 * The audit list filtered to settings changes (apphost-settings-plane).
 *
 * Runs the real AuditTrailMapper over a migrated SQLite audit table holding
 * object rows and settings rows. The audit page's `settings` kind asks for
 * `action=settings.*` (src/store/modules/auditTrail.js); this proves that
 * filter lists only the settings rows, each with its app, key and diff.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/apphost-settings-plane/spec.md#scenario-an-officer-filters-to-configuration-changes
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Rbac\SettingsChangeAuditor;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

class AuditTrailSettingsKindFilterTest extends TestCase {

	private MigratedSqliteDatabase $database;

	private AuditTrailMapper $mapper;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase($this, ['openregister_audit_trails']);

		$this->mapper = new AuditTrailMapper(
			db: $this->database->idbConnection(),
			services: new AuditTrailMapperServices(container: $this->createMock(ContainerInterface::class), logger: new NullLogger(), userSession: $this->createMock(IUserSession::class), request: $this->createMock(IRequest::class))
		);

		$rows = [
			['create', ['title' => ['old' => null, 'new' => 'Aanvraag']]],
			[SettingsChangeAuditor::ACTION_UPDATED, ['app' => 'pipelinq', 'key' => 'retentionDays', 'old' => '30', 'new' => '90']],
			['update', ['title' => ['old' => 'Aanvraag', 'new' => 'Aanvraag 2']]],
			[SettingsChangeAuditor::ACTION_UPDATED, ['app' => 'openregister', 'key' => 'apiToken', 'old' => '***', 'new' => '***']],
			// Not a settings row: only the `settings.` prefix counts.
			['settingsx.updated', ['app' => 'other', 'key' => 'k', 'old' => '1', 'new' => '2']],
		];
		foreach ($rows as $index => [$action, $changed]) {
			$id = $index + 1;
			$this->database->insert(
				'openregister_audit_trails',
				[
					'id' => $id,
					'uuid' => sprintf('cccccccc-cccc-4ccc-8ccc-%012d', $id),
					'action' => $action,
					'created' => sprintf('2026-12-30 10:%02d:00', $id),
					'changed' => json_encode($changed),
				]
			);
		}
	}//end setUp()

	public function testFilteringOnTheSettingsKindListsOnlySettingsRowsWithAppKeyAndDiff(): void {
		$rows = $this->mapper->findTrail(ListQuery::unbounded(['action' => 'settings.*'], ['id' => 'ASC']));

		$this->assertSame([2, 4], array_map(static fn (AuditTrail $row): int => (int) $row->getId(), $rows));
		$this->assertSame(
			['app' => 'pipelinq', 'key' => 'retentionDays', 'old' => '30', 'new' => '90'],
			$rows[0]->getChanged()
		);
		$this->assertSame(
			['app' => 'openregister', 'key' => 'apiToken', 'old' => '***', 'new' => '***'],
			$rows[1]->getChanged()
		);
	}//end testFilteringOnTheSettingsKindListsOnlySettingsRowsWithAppKeyAndDiff()
}//end class
