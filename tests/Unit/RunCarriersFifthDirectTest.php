<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for a fifth set of request, target and collaborator carriers,
 * split out of long units since 12 Dec and only reached through the services
 * that build them: each keeps what it is given, the optional parts default
 * to nothing.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\DraftTarget;
use OCA\OpenRegister\Controller\Support\VersionsTarget;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\DraftVersionMapper;
use OCA\OpenRegister\Db\IdentifierSchemeRunMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RunningNumbersInterface;
use OCA\OpenRegister\Kernel\Contracts\McpEndpoint;
use OCA\OpenRegister\Kernel\Contracts\McpToolCall;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\ForeignIdentifierRegistry;
use OCA\OpenRegister\Service\Form\JourneyRunLookup;
use OCA\OpenRegister\Service\Form\JourneyStepInput;
use OCA\OpenRegister\Service\IdentifierSchemeCarryOver;
use OCA\OpenRegister\Service\IdentifierSchemeMigrationRequest;
use OCA\OpenRegister\Service\IdentifierSchemeProperty;
use OCA\OpenRegister\Service\IdentifierSchemeMigrationStores;
use OCA\OpenRegister\Service\Integration\McpPost;
use OCA\OpenRegister\Service\Object\DraftPromotionWrites;
use OCA\OpenRegister\Service\Object\ObjectCopyLinks;
use OCA\OpenRegister\Service\Rbac\BreakGlassPeople;
use OCA\OpenRegister\Service\Rbac\BreakGlassRuntime;
use OCA\OpenRegister\Service\Rules\RelativeTimeSweepTarget;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use OCP\Notification\IManager as INotificationManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class RunCarriersFifthDirectTest extends TestCase
{
    public function testAVersionsTargetAndTheDraftTargetBuiltOnItKeepTheirParts(): void
    {
        $object = new ObjectEntity();
        $schema = new Schema();
        $target = new VersionsTarget($object, $schema, 'alice');
        $draft  = new DraftVersion();
        $pair   = new DraftTarget($draft, $target);

        self::assertSame([$object, $schema, 'alice'], [$target->object, $target->schema, $target->caller]);
        self::assertSame([$draft, $target], [$pair->draft, $pair->target]);

        $access = $target->access();
        self::assertInstanceOf(\OCA\OpenRegister\Service\Object\DraftAccess::class, $access);
        self::assertSame([$object, $schema, 'alice'], [$access->object, $access->schema, $access->caller]);
    }

    public function testAnMcpToolCallKeepsItsEndpointToolAndArgumentsAndDefaultsToNoArguments(): void
    {
        $endpoint = new McpEndpoint('https://mcp.example.test/rpc', 'cred-1', 'bob');
        $call     = new McpToolCall($endpoint, 'lookup', ['q' => 'x']);
        $bare     = new McpEndpoint('https://mcp.example.test/rpc');

        self::assertSame(['https://mcp.example.test/rpc', 'cred-1', 'bob'], [$endpoint->url, $endpoint->credentialId, $endpoint->actingUserId]);
        self::assertSame([$endpoint, 'lookup', ['q' => 'x']], [$call->endpoint, $call->toolName, $call->arguments]);
        self::assertSame([null, null], [$bare->credentialId, $bare->actingUserId]);
        self::assertSame([], (new McpToolCall($bare, 'ping'))->arguments);
    }

    public function testAnMcpPostKeepsItsMessageAndStartsWithoutSessionHeaders(): void
    {
        $message = ['jsonrpc' => '2.0', 'method' => 'tools/call'];
        $post    = new McpPost($message, ['Mcp-Session-Id' => 's-1']);

        self::assertSame([$message, ['Mcp-Session-Id' => 's-1']], [$post->message, $post->headers]);
        self::assertSame([], (new McpPost($message))->headers);
    }

    public function testJourneyLookupsAndStepInputsKeepWhatTheyAreGivenAndDefaultToNothing(): void
    {
        $lookup = new JourneyRunLookup('journey-1');
        self::assertSame(['journey-1', null, null], [$lookup->journeyId, $lookup->runId, $lookup->token]);
        self::assertSame('run-7', (new JourneyRunLookup('journey-1', 'run-7', 'tok'))->runId);
        self::assertSame('tok', (new JourneyRunLookup('journey-1', 'run-7', 'tok'))->token);

        $input = new JourneyStepInput('journey-1', 'step-2', ['name' => 'Fictief']);
        self::assertSame(['journey-1', 'step-2', ['name' => 'Fictief'], null], [$input->journeyId, $input->stepId, $input->answers, $input->reference]);
        self::assertSame('ref-3', (new JourneyStepInput('journey-1', 'step-2', [], 'ref-3'))->reference);
    }

    public function testAnIdentifierSchemeMigrationRequestKeepsItsSchemePropertyAndStarter(): void
    {
        $request = new IdentifierSchemeMigrationRequest(new IdentifierSchemeProperty(3, 9, 'zaaknummer'), 'Z-{n}', 'alice');

        self::assertSame(
            [3, 9, 'zaaknummer', 'Z-{n}', 'alice'],
            [$request->registerId, $request->schemaId, $request->property, $request->previousFormat, $request->startedBy]
        );
        self::assertNull((new IdentifierSchemeMigrationRequest(new IdentifierSchemeProperty(3, 9, 'zaaknummer'), 'Z-{n}'))->startedBy);
    }

    public function testTheIdentifierSchemeCollaboratorBundlesHandOutTheirServices(): void
    {
        $foreign   = $this->createMock(ForeignIdentifierRegistry::class);
        $sequences = $this->createMock(RunningNumbersInterface::class);
        $config    = $this->createMock(IConfig::class);
        $carry     = new IdentifierSchemeCarryOver($foreign, $sequences, $config);

        $runs    = $this->createMock(IdentifierSchemeRunMapper::class);
        $schemas = $this->createMock(SchemaMapperInterface::class);
        $objects = $this->createMock(ObjectOperationsInterface::class);
        $stores  = new IdentifierSchemeMigrationStores($runs, $schemas, $objects);

        self::assertSame([$foreign, $sequences, $config], [$carry->foreignIds, $carry->sequences, $carry->config]);
        self::assertSame([$runs, $schemas, $objects], [$stores->runs, $stores->schemas, $stores->objects]);
    }

    public function testTheDraftPromotionAndCopyBundlesHandOutTheirParts(): void
    {
        $drafts  = $this->createMock(DraftVersionMapper::class);
        $audit   = $this->createMock(AuditTrailMapperInterface::class);
        $objects = $this->createMock(ObjectOperationsInterface::class);
        $db      = $this->createMock(IDBConnection::class);
        $writes  = new DraftPromotionWrites($drafts, $audit, $objects, $db);

        $source = new ObjectEntity();
        $copy   = new ObjectEntity();
        $links  = new ObjectCopyLinks($source, $copy, $objects);

        self::assertSame([$drafts, $audit, $objects, $db], [$writes->draftVersions, $writes->auditTrails, $writes->objects, $writes->db]);
        self::assertSame([$source, $copy, $objects], [$links->source, $links->copy, $links->objects]);
    }

    public function testTheBreakGlassBundlesHandOutTheirServices(): void
    {
        $session       = $this->createMock(IUserSession::class);
        $groups        = $this->createMock(IGroupManager::class);
        $notifications = $this->createMock(INotificationManager::class);
        $people        = new BreakGlassPeople($session, $groups, $notifications);

        $appConfig = $this->createMock(IAppConfig::class);
        $clock     = $this->createMock(ITimeFactory::class);
        $logger    = $this->createMock(LoggerInterface::class);
        $runtime   = new BreakGlassRuntime($appConfig, $clock, $logger);

        self::assertSame([$session, $groups, $notifications], [$people->userSession, $people->groupManager, $people->notifications]);
        self::assertSame([$appConfig, $clock, $logger], [$runtime->appConfig, $runtime->clock, $runtime->logger]);
    }

    public function testARelativeTimeSweepTargetKeepsItsTableAndOrganisationAndStartsUnfiltered(): void
    {
        $target = new RelativeTimeSweepTarget(3, 'zaken', 'org-uuid-1');

        self::assertSame([3, 'zaken', 'org-uuid-1', []], [$target->register, $target->schema, $target->organisation, $target->filters]);

        self::assertSame(['a' => 1], (new RelativeTimeSweepTarget('r', 's', null, ['a' => 1]))->filters);
    }
}
