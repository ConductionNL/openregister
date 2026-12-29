<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of public lib/Service methods no test called by name:
 * AlwaysMatchOverride::refusal (only a release of an always-redact match is
 * refused; an administrator or supervisor with a reason passes, without a
 * reason needs one, anyone else needs a supervisor), PolicyIndex::rules (per
 * list, sorted by uuid, request-scoped rules only for their request),
 * BrokeredKeys::put (a 32-byte key minted url-safe base64 for the
 * organisation, other lengths refused before the broker),
 * TextDisclosureSource::fileId and HierarchyDescender::forget (the table
 * scan is memoised until forgotten).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\RedactionPolicy;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ReviewPolicyInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\AlwaysMatchRelease;
use OCA\OpenRegister\Service\Anonymisation\TextDisclosureSource;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\CredentialMint;
use OCA\OpenRegister\Kernel\Contracts\Value\CredentialMintOptions;
use OCA\OpenRegister\Service\Exchange\BrokeredKeyRecord;
use OCA\OpenRegister\Service\Exchange\BrokeredKeys;
use OCA\OpenRegister\Service\Rbac\HierarchyDescender;
use OCA\OpenRegister\Service\RedactionPolicy\AlwaysMatchOverride;
use OCA\OpenRegister\Service\RedactionPolicy\PolicyIndex;
use OCA\OpenRegister\Service\RedactionPolicy\PolicyIndexCache;
use OCA\OpenRegister\Service\RedactionPolicy\TermRule;
use OCP\IDBConnection;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class AlwaysMatchOverrideAndKeysDirectTest extends TestCase
{
    private function index(): PolicyIndex
    {
        return new PolicyIndex(
            [
                new TermRule(['uuid' => 'u-3', 'list' => TermRule::LIST_ALWAYS, 'entityType' => 'bsn', 'slug' => 'bsn-altijd']),
                new TermRule(['uuid' => 'u-1', 'list' => TermRule::LIST_ALWAYS, 'entityType' => 'naam', 'requestRef' => 'verzoek-9', 'slug' => 'naam-verzoek']),
                new TermRule(['uuid' => 'u-2', 'list' => TermRule::LIST_NEVER, 'entityType' => 'naam', 'slug' => 'burgemeester']),
            ]
        );
    }

    private function override(): AlwaysMatchOverride
    {
        $cache = $this->createMock(PolicyIndexCache::class);
        $cache->method('index')->willReturn($this->index());

        $groups = $this->createMock(IGroupManager::class);
        $groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => $uid === 'beheerder');
        $groups->method('isInGroup')->willReturnCallback(
            static fn (string $uid, string $gid): bool => $uid === 'chef' && $gid === 'supervisors'
        );

        return new AlwaysMatchOverride($cache, $groups);
    }

    private function policy(): ReviewPolicyInterface
    {
        $policy = $this->createMock(ReviewPolicyInterface::class);
        $policy->method('getSupervisors')->willReturn(['juristen', 'supervisors']);
        return $policy;
    }

    public function testOnlyAReleaseOfAnAlwaysMatchIsLookedAt(): void
    {
        $release = ['decision' => 'release'];

        $this->assertNull($this->override()->refusal(new AlwaysMatchRelease(null, $release, null), 'anna', $this->policy()));
        $this->assertNull($this->override()->refusal(new AlwaysMatchRelease('u-3', ['decision' => 'redact'], null), 'anna', $this->policy()));
        $this->assertNull($this->override()->refusal(new AlwaysMatchRelease('u-3', ['skipAnonymization' => false], null), 'anna', $this->policy()));
        $this->assertNull($this->override()->refusal(new AlwaysMatchRelease('u-2', $release, null), 'anna', $this->policy()), 'never-list rule');
        $this->assertNull($this->override()->refusal(new AlwaysMatchRelease('u-404', $release, null), 'anna', $this->policy()), 'unknown rule');
    }

    public function testWhoMayReleaseAndWhatTheyNeed(): void
    {
        $refusal = $this->override()->refusal(new AlwaysMatchRelease('u-3', ['skipAnonymization' => true], 'toch'), 'anna', $this->policy());
        $this->assertSame(
            [AlwaysMatchOverride::ERROR, 'u-3', 'bsn-altijd', 'supervisor'],
            [$refusal['error'], $refusal['rule'], $refusal['ruleSlug'], $refusal['needs']]
        );

        $this->assertSame('reason', $this->override()->refusal(new AlwaysMatchRelease('u-3', ['decision' => 'release'], ''), 'chef', $this->policy())['needs']);
        $this->assertSame('reason', $this->override()->refusal(new AlwaysMatchRelease('u-3', ['decision' => 'release'], null), 'beheerder', $this->policy())['needs']);
        $this->assertNull($this->override()->refusal(new AlwaysMatchRelease('u-3', ['decision' => 'release'], 'Openbaar ambt'), 'chef', $this->policy()));
        $this->assertNull($this->override()->refusal(new AlwaysMatchRelease('u-3', ['decision' => 'release'], 'Openbaar ambt'), 'beheerder', $this->policy()));
    }

    public function testPolicyIndexRulesPerListAndRequest(): void
    {
        $index = $this->index();
        $uuids = static fn (array $rules): array => array_map(static fn (TermRule $r): string => $r->uuid, $rules);

        $this->assertSame(['u-1', 'u-3'], $uuids($index->rules(TermRule::LIST_ALWAYS, 'verzoek-9')));
        $this->assertSame(['u-3'], $uuids($index->rules(TermRule::LIST_ALWAYS, 'verzoek-1')));
        $this->assertSame(['u-3'], $uuids($index->rules(TermRule::LIST_ALWAYS, null)));
        $this->assertSame(['u-2'], $uuids($index->rules(TermRule::LIST_NEVER, null)));
        $this->assertSame([], $index->rules('onbekend', null));
    }

    public function testBrokeredKeysPutMintsTheEncodedKey(): void
    {
        $key  = str_repeat("\x01", SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES);
        $seen = [];

        $saved = new ObjectEntity();
        $saved->setUuid('cred-1');
        $broker = $this->createMock(CredentialBrokerInterface::class);
        $broker->expects($this->once())->method('mintCredential')->willReturnCallback(
            static function (CredentialMint $mint, CredentialMintOptions $options) use (&$seen, $saved): ObjectEntity {
                $seen = [
                    $mint->name, $mint->provider, $mint->owner,
                    $options->allowedApps, $options->secret(), $options->scope, $options->organisation,
                ];
                return $saved;
            }
        );
        $keys = new BrokeredKeys($broker, new NullLogger());

        $record = new BrokeredKeyRecord(BrokeredKeys::EXPORT_PROVIDER, 'Export sleutel', 'org-1', 'anna');
        $this->assertSame('cred-1', $keys->put($record, $key));
        $this->assertSame(
            ['Export sleutel', BrokeredKeys::EXPORT_PROVIDER, 'anna', ['openregister'], BrokeredKeys::encode($key), 'organisation', 'org-1'],
            $seen
        );
        $this->assertSame($key, BrokeredKeys::decode($seen[4]));

        $this->expectException(InvalidArgumentException::class);
        $keys->put($record, 'te-kort');
    }

    public function testTextDisclosureSourceFileId(): void
    {
        $this->assertSame(12, (new TextDisclosureSource('file', 12))->fileId());
        $this->assertNull((new TextDisclosureSource('object', 12))->fileId());
    }

    public function testHierarchyTablesAreMemoisedUntilForgotten(): void
    {
        $schemas = $this->createMock(SchemaMapperInterface::class);
        $schemas->expects($this->exactly(2))->method('findAll')->willReturn([]);
        $registers = $this->createMock(RegisterMapperInterface::class);
        $registers->method('findAll')->willReturn([]);

        $descender = new HierarchyDescender($this->createMock(IDBConnection::class), $schemas, $registers, new NullLogger());

        $this->assertSame([], $descender->hierarchicalTables());
        $this->assertSame([], $descender->hierarchicalTables());
        $descender->forget();
        $this->assertSame([], $descender->hierarchicalTables());
    }
}
