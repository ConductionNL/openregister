<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of public lib/Service methods no test called by name:
 * LifecycleActionRecorder::reached (held per object until flush, written at
 * once without an object; a failure rolls the held ones back; discard drops
 * them), NonAggregatedFacetKey::under, FacetRun::elapsedMs,
 * ListFacetCache::keyFor (paging keys left out, the caller's sorted groups
 * and organisation folded in) and RegisterNameReader::names (address book
 * by key or uri, schema objects by the name property, blanks skipped).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AutomationRecord;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Anonymisation\PersonRegisterSource;
use OCA\OpenRegister\Service\Anonymisation\RegisterNameReader;
use OCA\OpenRegister\Service\AutomationRecordWriter;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionRecorder;
use OCA\OpenRegister\Service\Lifecycle\TransitionPayload;
use OCA\OpenRegister\Service\Object\FacetResponseCache;
use OCA\OpenRegister\Service\Object\FacetRun;
use OCA\OpenRegister\Service\Object\ListFacetCache;
use OCA\OpenRegister\Service\Object\NonAggregatedFacetKey;
use OCP\Contacts\IManager as ContactsManager;
use OCP\IAddressBook;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

class LifecycleActionRecorderAndFacetKeysDirectTest extends TestCase
{
    /** @var list<array{string, string, string}> */
    private array $written = [];

    private function recorder(): LifecycleActionRecorder
    {
        $writer = $this->createMock(AutomationRecordWriter::class);
        $writer->method('write')->willReturnCallback(
            function (AutomationRecord $record): void {
                $this->written[] = [(string) $record->getName(), (string) $record->getOutcome(), (string) $record->getMessage()];
            }
        );
        return new LifecycleActionRecorder($writer);
    }

    private function payload(?string $uuid): TransitionPayload
    {
        $object = null;
        if ($uuid !== null) {
            $object = new ObjectEntity();
            $object->setUuid($uuid);
            $object->setSchema('7');
            $object->setRegister('3');
        }
        return new TransitionPayload('afronden', [], [], $object);
    }

    public function testReachedIsHeldUntilFlushedPerObject(): void
    {
        $recorder = $this->recorder();
        $recorder->reached($this->payload('obj-1'), ['action' => 'mail', 'key' => 'k1'], LifecycleActionRecorder::OUTCOME_SUCCEEDED);
        $recorder->reached($this->payload('obj-1'), ['action' => 42], LifecycleActionRecorder::OUTCOME_SKIPPED, 'no match');
        $recorder->reached($this->payload('obj-2'), ['action' => 'taak'], LifecycleActionRecorder::OUTCOME_SUCCEEDED);

        $this->assertSame([], $this->written);
        $this->assertSame(2, $recorder->flush('obj-1'));
        $this->assertSame([['mail', 'succeeded', ''], ['', 'skipped', 'no match']], $this->written);
        $this->assertSame(0, $recorder->flush('obj-1'));

        $recorder->discard('obj-2');
        $this->assertSame(0, $recorder->flush('obj-2'));
    }

    public function testReachedWithoutAnObjectIsWrittenAtOnce(): void
    {
        $this->recorder()->reached($this->payload(null), ['action' => 'webhook'], LifecycleActionRecorder::OUTCOME_SUCCEEDED, 'ok');

        $this->assertSame([['webhook', 'succeeded', 'ok']], $this->written);
    }

    public function testFailedRollsBackWhatWasHeld(): void
    {
        $recorder = $this->recorder();
        $recorder->reached($this->payload('obj-1'), ['action' => 'mail'], LifecycleActionRecorder::OUTCOME_SUCCEEDED);
        $recorder->failed($this->payload('obj-1'), 'kapot', 'boom');

        $this->assertSame(
            [['mail', 'failed', LifecycleActionRecorder::ROLLED_BACK], ['', 'failed', 'boom']],
            $this->written
        );
        $this->assertSame(1, count(array_filter($this->written, static fn ($w) => $w[2] === 'boom')));
    }

    public function testNonAggregatedFacetKey(): void
    {
        $key = new NonAggregatedFacetKey('zaakType', 9);

        $this->assertSame('zaak_type', $key->under(['title' => 'zaakType']));
        $this->assertSame('soort_zaak', $key->under(['title' => 'Soort zaak!']));
        $this->assertSame('zaakType_schema_9', $key->under(['title' => '']));
        $this->assertSame('zaakType_schema_9', $key->under([]));
    }

    public function testFacetRunElapsedMs(): void
    {
        $run = new FacetRun(['_facets' => 'extend'], microtime(true) - 0.25);

        $elapsed = $run->elapsedMs();
        $this->assertGreaterThanOrEqual(250.0, $elapsed);
        $this->assertLessThan(5000.0, $elapsed);
        $this->assertSame($elapsed, round($elapsed, 2));
    }

    public function testListFacetCacheKeyFoldsInTheCaller(): void
    {
        $responses = $this->createMock(FacetResponseCache::class);
        $responses->expects($this->once())->method('keyFor')
            ->with(
                [
                    'status'           => 'open',
                    '_facets'          => 'extend',
                    '_listFacetCaller' => ['groups' => ['admin', 'redactie'], 'organisation' => 'org-1'],
                ],
                ['_facets' => 'extend']
            )
            ->willReturn('key-1');

        $session = $this->createMock(IUserSession::class);
        $session->method('getUser')->willReturn($this->createMock(IUser::class));
        $groups = $this->createMock(IGroupManager::class);
        $groups->method('getUserGroupIds')->willReturn(['redactie', 'admin']);

        $query = ['status' => 'open', '_facets' => 'extend', '_limit' => 20, '_offset' => 40, '_page' => 3, '_facetable' => true];
        $this->assertSame('key-1', (new ListFacetCache($responses, $session, $groups))->keyFor($query, 'org-1'));
    }

    public function testRegisterNamesFromAnAddressBook(): void
    {
        $other = $this->createMock(IAddressBook::class);
        $other->method('getKey')->willReturn('1');
        $other->method('getUri')->willReturn('werk');
        $book = $this->createMock(IAddressBook::class);
        $book->method('getKey')->willReturn('2');
        $book->method('getUri')->willReturn('personen');
        $book->method('search')->with('', ['FN'], ['limit' => RegisterNameReader::LIMIT])
            ->willReturn([['FN' => ' Jan Jansen '], ['FN' => ''], ['EMAIL' => 'x'], ['FN' => 'Piet']]);
        $contacts = $this->createMock(ContactsManager::class);
        $contacts->method('getUserAddressBooks')->willReturn([$other, $book]);

        $reader = new RegisterNameReader($this->createMock(ContainerInterface::class), $contacts);

        $this->assertSame(['Jan Jansen', 'Piet'], $reader->names(['type' => PersonRegisterSource::CONTACTS, 'addressBook' => 'personen']));
        $this->assertSame(['Jan Jansen', 'Piet'], $reader->names(['type' => PersonRegisterSource::CONTACTS, 'addressBook' => '2']));

        $this->expectException(RuntimeException::class);
        $reader->names(['type' => PersonRegisterSource::CONTACTS, 'addressBook' => 'weg']);
    }

    public function testRegisterNamesFromSchemaObjects(): void
    {
        $entity = new ObjectEntity();
        $entity->setObject(['naam' => ' Klaas ']);

        $objects = $this->createMock(ObjectOperationsInterface::class);
        $objects->method('findAll')
            ->with(['filters' => ['register' => '3', 'schema' => '7'], 'limit' => RegisterNameReader::LIMIT], false, false)
            ->willReturn([$entity, ['naam' => 'Anna'], ['naam' => '  '], ['ander' => 'x'], 'tekst']);
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->with(ObjectOperationsInterface::class)->willReturn($objects);

        $reader = new RegisterNameReader($container, $this->createMock(ContactsManager::class));

        $this->assertSame(['Klaas', 'Anna'], $reader->names(['register' => '3', 'schema' => '7', 'nameProperty' => 'naam']));
    }
}
