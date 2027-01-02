<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct construction of fifty-one carriers across the app (commands, events,
 * repair, MCP, archival, store, sync, tenancy, the file service's handler bundles) that tests only reached through
 * their callers (cache/or-indirect-only-remaining-2026-12-06T1040). Each is
 * built from arguments derived from its own constructor signature, hands every
 * one back by identity under the property name its callers read, and refuses a
 * write after construction. Defaults, the Talk room marker, the identifier-issue
 * run record and the conversation column map are checked by value.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Carriers;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use Error;
use OCA\OpenRegister\AppHost\Store\StoreManifest;
use OCA\OpenRegister\AppHost\Store\StoreManifestCatalogue;
use OCA\OpenRegister\AppHost\Store\StoreManifestDiscovery;
use OCA\OpenRegister\Db\AuditTrail\NamedActor;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEventOptions;
use OCA\OpenRegister\Db\SearchTrail\SearchTrailPage;
use OCA\OpenRegister\Db\Tenancy\OrganisationFilterOptions;
use OCA\OpenRegister\Kernel\Contracts\Files\ShareLinkUrlInterface;
use OCA\OpenRegister\Listener\GeneratedIdentifierIssueRun;
use OCA\OpenRegister\Mcp\Db\ConversationColumns;
use OCA\OpenRegister\Service\File\FileServicePlatform;
use OCA\OpenRegister\Service\File\FileServiceSharing;
use OCA\OpenRegister\Service\Integration\Providers\TalkRoomScope;
use OCP\Files\IRootFolder;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionIntersectionType;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionUnionType;

class MiscCarriersDirectTest extends TestCase
{
    /**
     * @return array<string, array{0: class-string}>
     */
    public static function carriers(): array
    {
        $classes = [
            \OCA\OpenRegister\AppHost\Store\StoreManifestCatalogue::class,
            \OCA\OpenRegister\AppHost\Store\StoreManifestDiscovery::class,
            \OCA\OpenRegister\Command\DescriptorImportTarget::class,
            \OCA\OpenRegister\Db\AuditTrailFilterTerm::class,
            \OCA\OpenRegister\Db\AuditTrail\ObjectAuditEventOptions::class,
            \OCA\OpenRegister\Db\DecisionMetadataChange::class,
            \OCA\OpenRegister\Db\RegisterLookup::class,
            \OCA\OpenRegister\Db\SearchTrail\SearchTrailFilterRun::class,
            \OCA\OpenRegister\Db\SearchTrail\SearchTrailPage::class,
            \OCA\OpenRegister\Db\Tenancy\OrganisationFilterOptions::class,
            \OCA\OpenRegister\Db\TranslationBackfillScope::class,
            \OCA\OpenRegister\Event\FlowEmailItem::class,
            \OCA\OpenRegister\Event\FlowEmailContent::class,
            \OCA\OpenRegister\Event\FlowEmailRecipient::class,
            \OCA\OpenRegister\Event\FlowEmailRunRef::class,
            \OCA\OpenRegister\Event\FlowEmailSender::class,
            \OCA\OpenRegister\Mcp\BuiltIn\DerivedToolCall::class,
            \OCA\OpenRegister\Mcp\Listener\ContextChatCandidate::class,
            \OCA\OpenRegister\Mcp\Service\Chat\PromptTarget::class,
            \OCA\OpenRegister\Middleware\DispatchedMethod::class,
            \OCA\OpenRegister\Notifications\BackgroundJob\ReminderDue::class,
            \OCA\OpenRegister\Notifications\BackgroundJob\ReminderHit::class,
            \OCA\OpenRegister\Notifications\BackgroundJob\ReminderWrite::class,
            \OCA\OpenRegister\Reference\TeamResourcePage::class,
            \OCA\OpenRegister\Repair\FlowVersionNumbering::class,
            \OCA\OpenRegister\Repair\Support\ChainMigrationRun::class,
            \OCA\OpenRegister\Service\Archival\DecidedEntry::class,
            \OCA\OpenRegister\Service\Archival\MdtoMappingRun::class,
            \OCA\OpenRegister\Service\AuthFailureRun::class,
            \OCA\OpenRegister\Service\CalendarScanRun::class,
            \OCA\OpenRegister\Service\Case\CaseAdHocAttachment::class,
            \OCA\OpenRegister\Service\Case\CaseItemMove::class,
            \OCA\OpenRegister\Service\Configuration\RepositoryApiCall::class,
            \OCA\OpenRegister\Service\Deletion\DestroyRightRun::class,
            \OCA\OpenRegister\Service\DescriptorImportTarget::class,
            \OCA\OpenRegister\Service\DescriptorReimportRun::class,
            \OCA\OpenRegister\Service\ExampleSet\ExampleSetRecordedObject::class,
            \OCA\OpenRegister\Service\File\FileContentHandlers::class,
            \OCA\OpenRegister\Service\File\FileFolderHandlers::class,
            \OCA\OpenRegister\Service\File\FileHistoryHandlers::class,
            \OCA\OpenRegister\Service\File\FileLifecycleHandlers::class,
            \OCA\OpenRegister\Service\File\FileNodeHandlers::class,
            \OCA\OpenRegister\Service\File\FileServicePlatform::class,
            \OCA\OpenRegister\Service\File\FileStorageHandlers::class,
            \OCA\OpenRegister\Service\Hinge\DeclaredLens::class,
            \OCA\OpenRegister\Service\Integration\UpstreamCallRun::class,
            \OCA\OpenRegister\Service\Lifecycle\StateDeclarationScope::class,
            \OCA\OpenRegister\Service\MockImportRun::class,
            \OCA\OpenRegister\Service\Organisation\OrganisationChange::class,
            \OCA\OpenRegister\Service\Portal\TaskCompletionCommand::class,
            \OCA\OpenRegister\Service\Query\RelatedRowField::class,
            \OCA\OpenRegister\Service\ScheduledReportNotice::class,
            \OCA\OpenRegister\Service\ShareRequest::class,
            \OCA\OpenRegister\Service\ShippedBaseline\PartRevisions::class,
            \OCA\OpenRegister\Service\Sync\SourceMapping::class,
            \OCA\OpenRegister\Service\XwikiPendingLink::class,
        ];

        $cases = [];
        foreach ($classes as $class) {
            $cases[substr($class, strlen('OCA\\OpenRegister\\'))] = [$class];
        }

        return $cases;
    }

    #[DataProvider('carriers')]
    public function testHandsBackWhatItWasGivenAndRefusesAWrite(string $class): void
    {
        $reflection = new ReflectionClass($class);
        $this->assertTrue($reflection->isFinal(), $class.' is a final carrier');

        $arguments = [];
        foreach ($reflection->getConstructor()->getParameters() as $parameter) {
            $arguments[$parameter->getName()] = $this->sampleFor($parameter);
        }

        $carrier = new $class(...$arguments);

        foreach ($arguments as $property => $value) {
            $this->assertSame($value, $carrier->$property, $class.'::'.$property);
        }

        $first = array_key_first($arguments);
        try {
            $carrier->$first = $arguments[$first];
            $this->fail($class.'::'.$first.' accepted a write after construction');
        } catch (Error $error) {
            $this->assertStringContainsString('readonly', $error->getMessage());
        }
    }

    public function testOptionalArgumentsHaveTheirDocumentedDefaults(): void
    {
        $catalogue = new StoreManifestCatalogue();
        $this->assertSame([], $catalogue->installable);
        $this->assertSame([], $catalogue->kinds);
        $this->assertSame(StoreManifest::DEFAULT_CARD_FIELDS, $catalogue->cardFields);
        $this->assertSame([], $catalogue->builtIn);

        $discovery = new StoreManifestDiscovery();
        $this->assertSame([], $discovery->types);
        $this->assertSame(StoreManifest::DEFAULT_SOURCE, $discovery->source);
        $this->assertSame([], $discovery->topics);

        $tenancy = new OrganisationFilterOptions();
        $this->assertSame('organisation', $tenancy->columnName);
        $this->assertFalse($tenancy->allowNullOrg);
        $this->assertSame('', $tenancy->tableAlias);
        $this->assertTrue($tenancy->multiTenancyEnabled);

        $platform = new FileServicePlatform(
            logger: $this->createMock(LoggerInterface::class),
            rootFolder: $this->createMock(IRootFolder::class),
            userSession: $this->createMock(IUserSession::class),
            sharing: new FileServiceSharing(shareUrls: $this->createMock(ShareLinkUrlInterface::class))
        );
        $this->assertNull($platform->sharing->reviewGate);

        $page = new SearchTrailPage();
        $this->assertNull($page->limit);
        $this->assertNull($page->offset);
        $this->assertSame([], $page->sort);

        $options = new ObjectAuditEventOptions();
        $this->assertInstanceOf(NamedActor::class, $options->actor);
        $this->assertNull($options->actor->id);
        $this->assertNull($options->ipAddress);
    }

    public function testTalkRoomScopeMarksTheObjectInTheRoomDescription(): void
    {
        $scope = new TalkRoomScope('admin', 'a1b2-c3');

        $this->assertSame('admin', $scope->userId);
        $this->assertSame('[or:a1b2-c3]', $scope->marker);
    }

    public function testGeneratedIdentifierIssueRunStartsEmptyAndIsFilledInAsItGoes(): void
    {
        $run = new GeneratedIdentifierIssueRun();

        $this->assertNull($run->event);
        $this->assertSame([], $run->declarations);
        $this->assertSame([], $run->data);
        $this->assertNull($run->now);

        $now               = new DateTimeImmutable('2026-12-07T10:00:00Z');
        $run->declarations = ['zaaknummer' => ['pattern' => 'Z-{seq}']];
        $run->data         = ['titel' => 'Bouwvergunning'];
        $run->now          = $now;

        $this->assertSame(['zaaknummer' => ['pattern' => 'Z-{seq}']], $run->declarations);
        $this->assertSame(['titel' => 'Bouwvergunning'], $run->data);
        $this->assertSame($now, $run->now);
    }

    public function testConversationColumnsTypeEveryStoredField(): void
    {
        $this->assertSame('string', ConversationColumns::TYPES['uuid']);
        $this->assertSame('integer', ConversationColumns::TYPES['agentId']);
        $this->assertSame('json', ConversationColumns::TYPES['metadata']);
        foreach (['deletedAt', 'created', 'updated'] as $field) {
            $this->assertSame('datetime', ConversationColumns::TYPES[$field], $field);
        }

        $this->assertSame([], array_diff(array_unique(ConversationColumns::TYPES), ['string', 'integer', 'json', 'datetime']));
    }

    /**
     * A distinct value the parameter's declared type accepts.
     *
     * @param ReflectionParameter $parameter The constructor parameter.
     *
     * @return mixed The sample value.
     */
    private function sampleFor(ReflectionParameter $parameter): mixed
    {
        $type = $parameter->getType();
        $name = $parameter->getName();

        if ($type instanceof ReflectionUnionType || $type instanceof ReflectionIntersectionType) {
            $named = array_values(
                array_filter(
                    $type->getTypes(),
                    static fn ($member): bool => $member instanceof ReflectionNamedType && $member->getName() !== 'null'
                )
            );
            $type  = $named[0];
        }

        if ($type === null || $type->getName() === 'mixed') {
            return 'mixed-'.$name;
        }

        return match ($type->getName()) {
            'string' => 'value-'.$name,
            'int'    => strlen($name),
            'float'  => strlen($name) + 0.5,
            'bool'   => true,
            'array'  => ['key' => $name],
            default  => $this->objectOf($type->getName()),
        };
    }

    /**
     * An instance of a class or interface: final classes are built without their constructor.
     *
     * @param class-string $class The declared class or interface.
     *
     * @return object The instance.
     */
    private function objectOf(string $class): object
    {
        $reflection = new ReflectionClass($class);
        if ($reflection->isFinal() === true || $reflection->isEnum() === true) {
            if ($reflection->isEnum() === true) {
                return $class::cases()[0];
            }

            return $reflection->newInstanceWithoutConstructor();
        }

        return $this->createMock($class);
    }
}
