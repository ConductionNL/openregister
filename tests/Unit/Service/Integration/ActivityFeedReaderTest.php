<?php

/**
 * Unit tests for the activity feed reader's page answer.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Integration\ActivityFeedExport;
use OCA\OpenRegister\Service\Integration\ActivityFeedObject;
use OCA\OpenRegister\Service\Integration\ActivityFeedOptions;
use OCA\OpenRegister\Service\Integration\ActivityFeedReader;
use OCA\OpenRegister\Service\Integration\ActivityFeedService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * ActivityFeedReader reads the object, applies the visibility the caller may see, and shapes the page answer.
 *
 * @spec openspec/specs/integration-activity/spec.md#requirement-blended-feed
 */
#[CoversClass(ActivityFeedReader::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\ActivityFeedExport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\ActivityFeedObject::class)]
final class ActivityFeedReaderTest extends TestCase
{

    /**
     * The feed page the service returns.
     *
     * @var array<string, mixed>
     */
    private const PAGE = [
        'rows'       => [['type' => 'note', 'id' => 'n1']],
        'nextCursor' => '2026-12-29T10:00:00+00:00',
        'counts'     => ['note' => 1],
        'degraded'   => ['mail'],
    ];

    /**
     * The object the feed is about, or null when it does not exist.
     *
     * @var ObjectEntity|null
     */
    private ?ObjectEntity $object = null;

    /**
     * The options the feed service was asked for, and the object it was asked about.
     *
     * @var array<int, mixed>
     */
    private array $feedCall = [];

    /**
     * The visibility asked for when computing the effective filter.
     *
     * @var array<int, string|null>
     */
    private array $requested = [];

    /**
     * A reader over a stubbed object service, feed and visibility policy.
     *
     * @param string|null $effective The filter the policy settles on.
     * @param bool        $mayManage Whether the caller may set visibility.
     *
     * @return ActivityFeedReader The reader.
     */
    private function reader(?string $effective='internal', bool $mayManage=false): ActivityFeedReader
    {
        $objects = $this->createMock(type: ObjectOperationsInterface::class);
        $objects->expects($this->once())->method('setRegister')->with('3');
        $objects->expects($this->once())->method('setSchema')->with('7');
        $objects->expects($this->once())->method('setObject')->with('42');
        $objects->method('getObject')->willReturnCallback(
            function (): ObjectEntity {
                if ($this->object === null) {
                    throw new DoesNotExistException('gone');
                }

                return $this->object;
            }
        );

        $feed = $this->createMock(type: ActivityFeedService::class);
        $feed->method('page')->willReturnCallback(
            function (ActivityFeedObject $object, ActivityFeedOptions $options): array {
                $this->feedCall = [$object, $options];
                return self::PAGE;
            }
        );

        $visibility = $this->createMock(type: ObjectTimelineInterface::class);
        $visibility->method('effectiveFilter')->willReturnCallback(
            function (?ObjectEntity $object, ?string $requested) use ($effective): ?string {
                $this->requested[] = $requested;
                return $effective;
            }
        );
        $visibility->method('mayManage')->willReturn($mayManage);

        return new ActivityFeedReader(
            feed: $feed,
            export: new ActivityFeedExport(),
            objectService: $objects,
            visibility: $visibility
        );

    }//end reader()

    /**
     * An existing object with a uuid.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->object = new ObjectEntity();
        $this->object->setUuid('6f1c2d1e-0000-4000-8000-000000000042');

    }//end setUp()

    /**
     * The page answer carries the rows, the cursor twice, the counts, the degraded sources and the visibility.
     *
     * @return void
     */
    public function testPageShapesTheAnswer(): void
    {
        $answer = $this->reader(effective: 'public', mayManage: true)->page(
            address: new ActivityFeedObject(register: '3', schema: '7', id: '42'),
            query: []
        );

        $this->assertSame(
            expected: [
                'results'          => self::PAGE['rows'],
                'nextCursor'       => self::PAGE['nextCursor'],
                'cursor'           => self::PAGE['nextCursor'],
                'counts'           => self::PAGE['counts'],
                'degraded'         => self::PAGE['degraded'],
                'visibility'       => 'public',
                'canSetVisibility' => true,
            ],
            actual: $answer
        );

    }//end testPageShapesTheAnswer()

    /**
     * The feed is asked about the object by its uuid, with the effective visibility in its criteria.
     *
     * @return void
     */
    public function testPageAsksTheFeedByUuidWithTheEffectiveVisibility(): void
    {
        $this->reader(effective: 'internal')->page(
            address: new ActivityFeedObject(register: '3', schema: '7', id: '42'),
            query: ['visibility' => ' public ', 'pageSize' => '10']
        );

        [$object, $options] = $this->feedCall;
        $this->assertSame(expected: '3', actual: $object->register);
        $this->assertSame(expected: '7', actual: $object->schema);
        $this->assertSame(expected: '6f1c2d1e-0000-4000-8000-000000000042', actual: $object->id);
        $this->assertSame(expected: 'internal', actual: $options->criteria['visibility']);
        $this->assertSame(expected: ['public'], actual: $this->requested);

    }//end testPageAsksTheFeedByUuidWithTheEffectiveVisibility()

    /**
     * A blank or missing requested visibility is asked for as none.
     *
     * @return void
     */
    public function testBlankRequestedVisibilityIsNone(): void
    {
        $address = new ActivityFeedObject(register: '3', schema: '7', id: '42');

        $this->reader()->page(address: $address, query: ['visibility' => '  ']);
        $this->reader()->page(address: $address, query: []);

        $this->assertSame(expected: [null, null], actual: $this->requested);

    }//end testBlankRequestedVisibilityIsNone()

    /**
     * A missing object gives no page and never reaches the feed.
     *
     * @return void
     */
    public function testPageOfAMissingObjectIsNull(): void
    {
        $this->object = null;

        $this->assertNull(
            actual: $this->reader()->page(address: new ActivityFeedObject(register: '3', schema: '7', id: '42'), query: [])
        );
        $this->assertSame(expected: [], actual: $this->feedCall);

    }//end testPageOfAMissingObjectIsNull()

    /**
     * A missing object gives no CSV either.
     *
     * @return void
     */
    public function testCsvOfAMissingObjectIsNull(): void
    {
        $this->object = null;

        $this->assertNull(
            actual: $this->reader()->csv(address: new ActivityFeedObject(register: '3', schema: '7', id: '42'), rows: [])
        );

    }//end testCsvOfAMissingObjectIsNull()
}//end class
