<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Mcp\BuiltIn;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditedObject;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\ToolInvocation;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Mcp\AttributeToolScanner;
use OCA\OpenRegister\Mcp\ToolScanSubject;
use OCA\OpenRegister\Mcp\BuiltIn\AttributeToolProvider;
use OCA\OpenRegister\Mcp\BuiltIn\SchemaDerivedToolProvider;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Mcp\Fixtures\AttributeFixtureService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Mcp\BuiltIn\SchemaDerivedToolServices;

/**
 * Pins the exact audit record the attribute and schema-derived providers
 * write per invocation: the digest of the key-sorted canonical arguments
 * and the result summary.
 */
#[CoversClass(\OCA\OpenRegister\Mcp\BuiltIn\AttributeToolProvider::class)]
#[CoversClass(\OCA\OpenRegister\Mcp\BuiltIn\SchemaDerivedToolProvider::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\AuditedObject::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\ToolInvocation::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\BuiltIn\AuditedInvocation::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\BuiltIn\DerivedSearchPage::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\BuiltIn\DerivedToolCall::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\BuiltIn\SchemaDerivedToolServices::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\BuiltIn\ToolAuditTarget::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\BuiltIn\ToolInvocationAudit::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\BuiltIn\ToolInvocationDigest::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\BuiltIn\ToolInvocationOutcome::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\AttributeToolScanner::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Attribute\McpTool::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\MethodScanRun::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\ReflectionJsonType::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\ToolDeclarationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\ToolDescriptorExtras::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\ToolDocblock::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\ToolScanSubject::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Mcp\ToolDescriptorBuilder::class)]
class ToolInvocationAuditGoldenTest extends TestCase
{

    /**
     * The attribute provider audits the sorted, unescaped JSON digest and the id summary.
     *
     * @return void
     */
    public function testAttributeInvocationAuditRecord(): void
    {
        $logger  = $this->createMock(LoggerInterface::class);
        $audit   = $this->createMock(AuditTrailMapper::class);
        $entries = (new AttributeToolScanner())->scanClass(subject: new ToolScanSubject(appId: 'pipelinq', className: AttributeFixtureService::class, logger: $logger));
        foreach ($entries as &$entry) {
            $entry['instance'] = new AttributeFixtureService();
        }

        unset($entry);

        $audit->expects($this->once())->method('recordToolInvocation')->with(
            new ToolInvocation(
                'pipelinq.createLead',
                hash('sha256', '{"company":"Ü/co","email":"a@example.com","score":3}'),
                ['isError' => false, 'id' => 'lead-1'],
                new AuditedObject(null, null, null, 'lead-1')
            )
        )->willReturn(new AuditTrail());

        $provider = new AttributeToolProvider(appId: 'pipelinq', entries: $entries, auditTrailMapper: $audit, logger: $logger);
        $provider->invokeTool('pipelinq.createLead', ['score' => 3, 'email' => 'a@example.com', 'company' => 'Ü/co']);
    }//end testAttributeInvocationAuditRecord()

    /**
     * The schema-derived provider sorts nested argument keys before digesting.
     *
     * @return void
     */
    public function testSchemaDerivedInvocationSortsNestedKeys(): void
    {
        $schema = new Schema();
        $schema->setId(1);
        $schema->setSlug('lead');
        $schema->setProperties(['status' => ['type' => 'string'], 'assignee' => ['type' => 'string'], 'name' => ['type' => 'string']]);
        $schema->setRequired(['name']);
        $schema->setConfiguration(['x-openregister-mcp' => ['enabled' => true, 'tools' => ['search' => ['filters' => ['status', 'assignee']]]]]);

        $objects = $this->createMock(ObjectService::class);
        $objects->method('findAll')->willReturn([]);
        $objects->method('count')->willReturn(0);

        $audit = $this->createMock(AuditTrailMapper::class);
        $audit->expects($this->once())->method('recordToolInvocation')->with(
            $this->callback(
                static fn (ToolInvocation $invocation): bool => $invocation->toolId === 'pipelinq.lead.search'
                    && $invocation->paramsDigest === hash('sha256', '{"filters":{"assignee":"é/x","status":"open"}}')
                    && $invocation->resultSummary['isError'] === false && $invocation->resultSummary['count'] === 0
                    && $invocation->about == new AuditedObject(null, 1, null, null)
            )
        )->willReturn(new AuditTrail());

        $provider = new SchemaDerivedToolProvider(
        	appId: 'pipelinq',
        	schemaEntries: [['schema' => $schema, 'register' => null]],
        	suppressedIds: [],
        	services: new SchemaDerivedToolServices(
        		objectService: $objects,
        		auditTrailMapper: $audit,
        		logger: $this->createMock(LoggerInterface::class),
        	),
        );
        $provider->invokeTool('pipelinq.lead.search', ['filters' => ['status' => 'open', 'assignee' => 'é/x']]);
    }//end testSchemaDerivedInvocationSortsNestedKeys()
}//end class
