<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of public lib/Service methods no test called by name:
 * LifecycleOffEdgeSubject::read (object not found, schema unresolved,
 * no lifecycle declared, the declared lifecycle and properties returned)
 * and ::knownStates (initial, states and every transition's from/to, edges
 * ignored without a resolver), TransitionEventScope::of (ids when the slug
 * contract is off, slugs when on, the id kept when a slug is empty or the
 * lookup throws), AtomMoment::of and TransferAttempt::transportName and
 * ::recordOutcome.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\LifecycleOffEdgeRefusedException;
use OCA\OpenRegister\Exception\LifecycleSubjectNotFoundException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Edepot\TransferAttempt;
use OCA\OpenRegister\Service\Edepot\Transport\TransportInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleOffEdgeSubject;
use OCA\OpenRegister\Service\Lifecycle\TransitionEventScope;
use OCA\OpenRegister\Service\Lifecycle\TransitionSubjects;
use OCA\OpenRegister\Service\ObjectSource\AtomMoment;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

class LifecycleOffEdgeSubjectDirectTest extends TestCase
{
    private function subject(mixed $found, ?Schema $schema): LifecycleOffEdgeSubject
    {
        $objects = $this->createMock(ObjectOperationsInterface::class);
        if ($found instanceof \Throwable) {
            $objects->method('find')->willThrowException($found);
        } else {
            $objects->method('find')->willReturn($found);
        }

        $schemas = $this->createMock(SchemaMapperInterface::class);
        if ($schema === null) {
            $schemas->method('find')->willThrowException(new RuntimeException('gone'));
        } else {
            $schemas->method('find')->with('7')->willReturn($schema);
        }

        $catalog = $this->createMock(SchemaCatalogInterface::class);
        $catalog->method('schemas')->willReturn($schemas);

        return new LifecycleOffEdgeSubject(new TransitionSubjects($objects, $catalog));
    }

    private function object(): ObjectEntity
    {
        $object = new ObjectEntity();
        $object->setUuid('obj-1');
        $object->setSchema('7');
        $object->setRegister('3');
        return $object;
    }

    public function testReadRefusesAMissingObject(): void
    {
        $this->expectException(LifecycleSubjectNotFoundException::class);
        $this->expectExceptionMessage('Object "obj-9" not found.');
        $this->subject(new DoesNotExistException('no'), new Schema())->read('obj-9');
    }

    public function testReadRefusesANonEntityAnswer(): void
    {
        $this->expectException(LifecycleSubjectNotFoundException::class);
        $this->subject(null, new Schema())->read('obj-9');
    }

    public function testReadRefusesAnUnresolvedSchema(): void
    {
        $this->expectException(LifecycleOffEdgeRefusedException::class);
        $this->expectExceptionMessage('schema could not be resolved');
        $this->subject($this->object(), null)->read('obj-1');
    }

    public function testReadRefusesASchemaWithoutLifecycle(): void
    {
        $this->expectException(LifecycleOffEdgeRefusedException::class);
        $this->expectExceptionMessage('declares no lifecycle');
        $this->subject($this->object(), new Schema())->read('obj-1');
    }

    public function testReadReturnsObjectAnnotationAndProperties(): void
    {
        $lifecycle = ['field' => 'status', 'initial' => 'nieuw'];
        $schema    = new Schema();
        $schema->setConfiguration(['x-openregister-lifecycle' => $lifecycle]);
        $schema->setProperties(['status' => ['type' => 'string']]);
        $object = $this->object();

        $read = $this->subject($object, $schema)->read('obj-1');

        $this->assertSame($object, $read['object']);
        $this->assertSame($lifecycle, $read['annotation']);
        $this->assertSame(['status' => ['type' => 'string']], $read['properties']);
    }

    public function testKnownStatesGathersInitialStatesAndTransitionEnds(): void
    {
        $annotation = [
            'initial'     => 'nieuw',
            'states'      => ['nieuw' => [], 'in_behandeling' => [], 3 => []],
            'transitions' => [
                'start'  => ['from' => 'nieuw', 'to' => 'in_behandeling'],
                'sluit'  => ['from' => ['in_behandeling', 'heropend'], 'to' => 'gesloten'],
                'leeg'   => ['from' => '', 'to' => ''],
                'kapot'  => 'geen-array',
            ],
            'edges'       => [['to' => 'nooit']],
        ];

        $known = $this->subject($this->object(), new Schema())->knownStates($annotation, $this->object());

        $this->assertSame(
            ['nieuw', 'in_behandeling', '3', 'heropend', 'gesloten'],
            array_map('strval', array_keys($known))
        );
    }

    public function testKnownStatesOfAnEmptyAnnotation(): void
    {
        $this->assertSame([], $this->subject($this->object(), new Schema())->knownStates(['initial' => ''], $this->object()));
    }

    private function scope(string $flag, mixed $registerSlug, mixed $schemaSlug): TransitionEventScope
    {
        $config = $this->createMock(IAppConfig::class);
        $config->method('getValueString')
            ->with('openregister', TransitionEventScope::SLUG_CONTRACT_FLAG, TransitionEventScope::SLUG_CONTRACT_DEFAULT)
            ->willReturn($flag);

        $registers = $this->createMock(RegisterMapperInterface::class);
        $schemas   = $this->createMock(SchemaMapperInterface::class);
        if ($registerSlug instanceof \Throwable) {
            $registers->method('find')->willThrowException($registerSlug);
        } else {
            $register = new Register();
            $register->setSlug($registerSlug);
            $registers->method('find')->with('3')->willReturn($register);
        }
        $schema = new Schema();
        $schema->setSlug($schemaSlug);
        $schemas->method('find')->with('7')->willReturn($schema);

        return new TransitionEventScope($registers, $schemas, $config, new NullLogger());
    }

    public function testScopeKeepsIdsWhenTheSlugContractIsOff(): void
    {
        $ref = $this->scope('no', 'zaken', 'zaak')->of($this->object());
        $this->assertSame(['3', '7'], [$ref->register, $ref->schema]);
    }

    public function testScopeUsesSlugsWhenTheSlugContractIsOn(): void
    {
        $ref = $this->scope('yes', 'zaken', 'zaak')->of($this->object());
        $this->assertSame(['zaken', 'zaak'], [$ref->register, $ref->schema]);
    }

    public function testScopeKeepsTheIdForAnEmptyOrUnresolvedSlug(): void
    {
        $ref = $this->scope('yes', new RuntimeException('gone'), '')->of($this->object());
        $this->assertSame(['3', '7'], [$ref->register, $ref->schema]);
    }

    public function testAtomMoment(): void
    {
        $this->assertSame('2026-12-06T14:30:00+00:00', AtomMoment::of(new DateTimeImmutable('2026-12-06T14:30:00+00:00')));
        $this->assertNull(AtomMoment::of('2026-12-06'));
        $this->assertNull(AtomMoment::of(null));
    }

    public function testTransferAttemptRecordsEachOutcomeWithItsTransport(): void
    {
        $transport = $this->createMock(TransportInterface::class);
        $transport->method('getName')->willReturn('sftp');

        $attempt = new TransferAttempt(2, $transport);
        $attempt->transferList = ['id' => 'tl-1', 'attempts' => 'kapot'];

        $this->assertSame('sftp', $attempt->transportName());

        $attempt->recordOutcome('failed', 'timeout');
        $list = $attempt->recordOutcome('sent', null);

        $this->assertSame('tl-1', $list['id']);
        $this->assertCount(2, $list['attempts']);
        $this->assertSame(
            ['attempt' => 2, 'transport' => 'sftp', 'outcome' => 'failed', 'error' => 'timeout'],
            array_diff_key($list['attempts'][0], ['timestamp' => 1])
        );
        $this->assertSame(['attempt' => 2, 'transport' => 'sftp', 'outcome' => 'sent'], array_diff_key($list['attempts'][1], ['timestamp' => 1]));
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT/', $list['attempts'][1]['timestamp']);
    }
}
