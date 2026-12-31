<?php

/**
 * Scenario test: selecting every match is not the same as selecting the page.
 *
 * A job created from every match of a query records the query itself and the
 * count at creation, and its JSON says the selection is the query, not a page
 * of ids.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\BulkJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md#scenario-selecting-every-match-is-not-the-same-as-selecting-the-page
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\BulkJob;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\BulkAction\BulkActionInterface;
use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\BulkJobMapper;
use OCA\OpenRegister\Db\BulkJobMemberMapper;
use OCA\OpenRegister\Service\BulkActionRegistry;
use OCA\OpenRegister\Service\BulkJob\BulkJobActionCall;
use OCA\OpenRegister\Service\BulkJob\BulkJobActions;
use OCA\OpenRegister\Service\BulkJob\BulkJobEnvironment;
use OCA\OpenRegister\Service\BulkJob\BulkJobExecutor;
use OCA\OpenRegister\Service\BulkJob\BulkJobRequest;
use OCA\OpenRegister\Service\BulkJob\BulkJobSelection;
use OCA\OpenRegister\Service\BulkJob\BulkJobService;
use OCA\OpenRegister\Service\BulkJob\BulkJobStore;
use OCA\OpenRegister\Service\BulkJob\BulkSelectionResolver;
use OCA\OpenRegister\Service\ObjectService;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A query matching 400 objects, shown 25 to a page, becomes a job over all 400.
 */
final class BulkJobEveryMatchSelectionTest extends TestCase
{


    /**
     * The job records the query and the count 400, and says it holds the whole result set.
     *
     * @return void
     */
    public function testAJobFromEveryMatchRecordsTheQueryAndItsCount(): void
    {
        $uuids = array_map(static fn (int $i): string => 'obj-'.$i, range(1, 400));
        $query = ['query' => ['status' => 'open', '_limit' => 25, '_page' => 1]];

        $action = $this->createMock(BulkActionInterface::class);
        $action->method('getId')->willReturn('openregister:assign');
        $action->method('getGuards')->willReturn([]);
        $registry = $this->createMock(BulkActionRegistry::class);
        $registry->method('get')->willReturn($action);

        $resolver = $this->createMock(BulkSelectionResolver::class);
        $resolver->expects($this->never())->method('idsOf');
        $resolver->expects($this->once())->method('queryUuids')->willReturn($uuids);
        $resolver->method('hydrate')->willReturn([]);

        $rows      = [];
        $jobMapper = $this->createMock(BulkJobMapper::class);
        $jobMapper->method('save')->willReturnArgument(0);
        $jobMapper->method('createFromArray')->willReturnCallback(
            static function (array $data) use (&$rows): BulkJob {
                $rows[] = $data;
                $job    = new BulkJob();
                $job->hydrate($data);
                $job->setId(12);

                return $job;
            }
        );

        $appConfig = $this->createMock(IAppConfig::class);
        $appConfig->method('getValueInt')->willReturnCallback(
            static fn (string $app, string $key, int $default=0): int => $key === BulkJobService::CEILING_KEY ? 1000 : $default
        );

        $service = new BulkJobService(
            new BulkJobStore($jobMapper, $this->createMock(BulkJobMemberMapper::class), $this->createMock(IJobList::class), new NullLogger()),
            new BulkJobActions($registry, $resolver, $this->createMock(BulkJobExecutor::class)),
            new BulkJobEnvironment($this->createMock(ObjectService::class), $this->createMock(IUserManager::class), $appConfig)
        );

        $job = $service->createFromRequest(
            new BulkJobRequest(new BulkJobActionCall('openregister:assign', ['assignee' => 'bob']), new BulkJobSelection($query, 1, 2), 'coordinator', null)
        );

        $this->assertCount(1, $rows);
        $this->assertSame(BulkJob::SELECTION_QUERY, $rows[0]['selectionType']);
        $this->assertSame($query, $rows[0]['selection']);
        $this->assertSame(400, $rows[0]['total']);
        $this->assertSame(['selection' => ['kind' => BulkJob::SELECTION_QUERY, 'countAtCreation' => 400]], $rows[0]['report']);

        $json = $job->jsonSerialize();
        $this->assertSame(BulkJob::SELECTION_QUERY, $json['selectionType']);
        $this->assertSame(400, $json['total']);
        $this->assertSame(400, $json['report']['selection']['countAtCreation']);

    }//end testAJobFromEveryMatchRecordsTheQueryAndItsCount()


}//end class
