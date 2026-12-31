<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of public lib/Service methods no test called by name:
 * ReadRuleResolver::matchFor (administrator and owner bypass, no read
 * rules, a public schema, mcp scope entries skipped, the first admitting
 * group entry named with its digest and version, an anonymous caller only
 * admitted by a public entry), MdtoValueReader::valueAt and the readers on
 * top of it (declared from retention, TMLO, then the annotation), GrantHold
 * ::threshold, RuleTrialRequest::schemaSlug and FavouriteService::callerUid.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ReadRuleMatch;
use OCA\OpenRegister\Service\Audit\ReadRuleBlock;
use OCA\OpenRegister\Service\Audit\ReadRuleCaller;
use OCA\OpenRegister\Service\Audit\ReadRuleCallers;
use OCA\OpenRegister\Service\Audit\ReadRuleRequests;
use OCA\OpenRegister\Service\Audit\ReadRuleResolver;
use OCA\OpenRegister\Service\Audit\ReadRuleSchemaBlocks;
use OCA\OpenRegister\Service\Audit\RuleDigest;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Edepot\ArchivalFactKey;
use OCA\OpenRegister\Service\Edepot\ArchivalSource;
use OCA\OpenRegister\Service\Edepot\MdtoValueReader;
use OCA\OpenRegister\Service\Hardening\GrantHold;
use OCA\OpenRegister\Service\Hardening\GrantShare;
use OCA\OpenRegister\Service\Hardening\HardeningAuditWriter;
use OCA\OpenRegister\Service\Interaction\FavouriteService;
use OCA\OpenRegister\Service\Interaction\WatcherService;
use OCA\OpenRegister\Service\Rbac\McpScope;
use OCA\OpenRegister\Service\Rules\RuleTrialRequest;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class ReadRuleMatchAndValueReadersDirectTest extends TestCase
{
    private function resolver(): ReadRuleResolver
    {
        return new ReadRuleResolver(
            new ReadRuleSchemaBlocks($this->createMock(SchemaMapperInterface::class), new NullLogger()),
            new ReadRuleCallers($this->createMock(IUserSession::class), $this->createMock(IGroupManager::class)),
            $this->createMock(ConditionMatcher::class)
        );
    }

    private function matchFor(?array $rules, ?string $version, ObjectEntity $object, ReadRuleCaller $caller): ?ReadRuleMatch
    {
        return $this->resolver()->matchFor(new ReadRuleBlock($rules, $version), new ReadRuleRequests($caller, $object));
    }

    private function object(string $owner = 'eigenaar'): ObjectEntity
    {
        $object = new ObjectEntity();
        $object->setUuid('obj-1');
        $object->setOwner($owner);
        $object->setObject(['titel' => 'Zaak']);
        return $object;
    }

    public function testAdministratorAndOwnerBypassTheRules(): void
    {
        $rules = ['read' => ['redactie', 'admin']];

        $this->assertNull($this->matchFor($rules, '1.0', $this->object(), new ReadRuleCaller('anna', ['admin'])));
        $this->assertSame('admin', $this->matchFor($rules, '1.0', $this->object(), new ReadRuleCaller('anna', ['admin'], false))?->rule);
        $this->assertNull($this->matchFor($rules, '1.0', $this->object('anna'), new ReadRuleCaller('anna', ['redactie'])));
    }

    public function testNoRuleWithoutReadEntriesOrOnAPublicSchema(): void
    {
        $caller = new ReadRuleCaller('anna', ['redactie'], false);

        $this->assertNull($this->matchFor(null, null, $this->object(), $caller));
        $this->assertNull($this->matchFor(['read' => []], null, $this->object(), $caller));
        $this->assertNull($this->matchFor(['read' => 'redactie'], null, $this->object(), $caller));
        $this->assertNull($this->matchFor(['public' => true, 'read' => ['redactie']], null, $this->object(), $caller));
    }

    public function testTheFirstAdmittingEntryIsNamedSkippingScopeEntries(): void
    {
        $rules  = ['read' => [McpScope::SCOPE, 42, 'burgerzaken', 'redactie', 'public']];
        $caller = new ReadRuleCaller('anna', ['redactie'], false);

        $match = $this->matchFor($rules, '2.1', $this->object(), $caller);

        $this->assertNotNull($match);
        $this->assertSame('redactie', $match->rule);
        $this->assertSame(RuleDigest::ofEntry('redactie'), $match->digest);
        $this->assertSame('2.1', $match->version);
    }

    public function testAnAnonymousCallerIsOnlyAdmittedByAPublicEntry(): void
    {
        $anonymous = new ReadRuleCaller(null, ['admin']);

        $this->assertNull($this->matchFor(['read' => ['admin', 'redactie']], null, $this->object(), $anonymous));
        $this->assertSame('public', $this->matchFor(['read' => ['admin', 'public']], null, $this->object(), $anonymous)?->rule);
    }

    public function testMdtoValueReaders(): void
    {
        $reader = new MdtoValueReader();

        $this->assertNull($reader->valueAt('tekst', 'a'));
        $this->assertNull($reader->valueAt(['b' => 1], 'a'));
        $this->assertSame(['x'], $reader->valueAt(['a' => ['x']], 'a'));
        $this->assertSame('5', $reader->textAt(['a' => 5], 'a'));
        $this->assertNull($reader->textAt(['a' => ''], 'a'));
        $this->assertNull($reader->text(['a']));
        $this->assertSame('Besluit', $reader->label(['label' => 'Besluit', 'type' => 'b']));
        $this->assertSame('b', $reader->label(['type' => 'b']));
        $this->assertSame('2026-12-06', $reader->matching('2026-12-06T10:00:00Z', MdtoValueReader::XSD_DATE_PREFIX));
        $this->assertNull($reader->matching('2026-12-06T10:00:00Z', MdtoValueReader::XSD_DATE));
    }

    public function testMdtoDeclaredPrefersRetentionThenTmloThenAnnotation(): void
    {
        $reader = new MdtoValueReader();
        $fact   = new ArchivalFactKey('archiefnominatie', 'archiefnominatieTmlo');

        $object = $this->object();
        $object->setRetention(['archiefnominatie' => 'blijvend_bewaren']);
        $object->setTmlo(['archiefnominatieTmlo' => 'vernietigen']);
        $this->assertSame('blijvend_bewaren', $reader->declared(new ArchivalSource($object, ['archiefnominatie' => 'x']), $fact));

        $object->setRetention([]);
        $this->assertSame('vernietigen', $reader->declared(new ArchivalSource($object, ['archiefnominatie' => 'x']), $fact));

        $object->setTmlo([]);
        $this->assertSame('x', $reader->declared(new ArchivalSource($object, ['archiefnominatie' => 'x']), $fact));
        $this->assertNull($reader->declared(new ArchivalSource($object), $fact));
    }

    public function testGrantHoldThreshold(): void
    {
        foreach (['' => 0.0, 'veel' => 0.0, '-5' => 0.0, ' 12.5 ' => 12.5, '40' => 40.0] as $stored => $expected) {
            $config = $this->createMock(IAppConfig::class);
            $config->method('getValueString')->with('openregister', GrantHold::THRESHOLD_KEY, '')->willReturn((string) $stored);
            $hold = new GrantHold($config, $this->createMock(GrantShare::class), $this->createMock(HardeningAuditWriter::class));

            $this->assertSame($expected, $hold->threshold(), 'stored "'.$stored.'"');
        }
    }

    public function testRuleTrialSchemaSlugAndFavouriteCaller(): void
    {
        $schema = new Schema();
        $this->assertSame('', (new RuleTrialRequest($schema, 'r1'))->schemaSlug());
        $schema->setSlug('zaak');
        $this->assertSame('zaak', (new RuleTrialRequest($schema, 'r1'))->schemaSlug());

        $watchers = $this->createMock(WatcherService::class);
        $watchers->method('callerUid')->willReturnOnConsecutiveCalls('anna', null);
        $favourites = new FavouriteService($watchers);
        $this->assertSame('anna', $favourites->callerUid());
        $this->assertNull($favourites->callerUid());
    }
}
