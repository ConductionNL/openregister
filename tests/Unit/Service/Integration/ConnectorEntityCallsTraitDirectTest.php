<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for ConnectorEntityCallsTrait through a host provider that
 * records what it sends the router. A list asks the source root with its
 * query; get and delete ask the url-encoded entity id with the object's
 * context as query; create and update send the payload merged with that
 * context as body, the context winning over a payload key of the same
 * name; every request asks for JSON and only a request with a body
 * declares its content type; rows come back through the provider's own
 * normalisation.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Integration\AbstractIntegrationProvider;
use OCA\OpenRegister\Service\Integration\ExternalIntegrationRouterInterface;
use OCA\OpenRegister\Service\Integration\IntegrationProvider;
use OCA\OpenRegister\Service\Integration\Providers\ConnectorEntityCallsTrait;
use OCA\OpenRegister\Service\Integration\UpstreamRequest;
use PHPUnit\Framework\TestCase;

class ConnectorEntityCallsTraitDirectTest extends TestCase
{
    private const JSON = ['Accept' => 'application/json'];

    private const JSON_BODY = ['Accept' => 'application/json', 'Content-Type' => 'application/json'];

    /** @var list<UpstreamRequest> */
    private array $sent = [];

    /** @var ObjectRef The object every entity call is made for. */
    private ObjectRef $ref;

    protected function setUp(): void
    {
        $this->ref = new ObjectRef(register: 2, schema: 'zaak', id: 'uuid-1');
    }

    private function host(array $answer = ['id' => 'e1']): object
    {
        $router = $this->createStub(ExternalIntegrationRouterInterface::class);
        $router->method('call')->willReturnCallback(
            function (IntegrationProvider $provider, UpstreamRequest $request) use ($answer): array {
                $this->sent[] = $request;
                return $answer;
            }
        );

        return new class ($router) extends AbstractIntegrationProvider {
            use ConnectorEntityCallsTrait;

            public function __construct(private ExternalIntegrationRouterInterface $router)
            {
            }

            public function getId(): string
            {
                return 'tickets';
            }

            public function getLabel(): string
            {
                return 'Tickets';
            }

            public function getIcon(): string
            {
                return 'Ticket';
            }

            public function getRequiredApp(): ?string
            {
                return null;
            }

            public function getStorageStrategy(): string
            {
                return 'external';
            }

            public function isEnabled(): bool
            {
                return true;
            }

            private function normalizeList(array $response): array
            {
                return ['listed' => $response];
            }

            private function normalizeRow(array $row): array
            {
                return ['row' => $row];
            }

            public function list(array $query): array
            {
                return $this->listFromSource(query: $query);
            }
        };
    }

    private function onlySent(): UpstreamRequest
    {
        $this->assertCount(1, $this->sent);
        return $this->sent[0];
    }

    public function testAListAsksTheSourceRootWithItsQuery(): void
    {
        $this->assertSame(['listed' => ['id' => 'e1']], $this->host()->list(['status' => 'open']));

        $request = $this->onlySent();
        $this->assertSame('GET', $request->method);
        $this->assertSame('', $request->path);
        $this->assertSame(['query' => ['status' => 'open'], 'headers' => self::JSON], $request->options);
    }

    public function testAGetAsksTheEncodedEntityWithTheObjectsContext(): void
    {
        $this->assertSame(['row' => ['id' => 'e1']], $this->host()->get($this->ref, 'a/b c'));

        $request = $this->onlySent();
        $this->assertSame('GET', $request->method);
        $this->assertSame('a%2Fb%20c', $request->path);
        $this->assertSame(
            ['query' => ['register' => 2, 'schema' => 'zaak', 'object' => 'uuid-1'], 'headers' => self::JSON],
            $request->options
        );
    }

    public function testACreateSendsThePayloadWithTheContextWinning(): void
    {
        $this->assertSame(['row' => ['id' => 'e1']], $this->host()->create($this->ref, ['title' => 'Lek', 'object' => 'other']));

        $request = $this->onlySent();
        $this->assertSame('POST', $request->method);
        $this->assertSame('', $request->path);
        $this->assertSame(
            ['body' => ['title' => 'Lek', 'object' => 'uuid-1', 'register' => 2, 'schema' => 'zaak'], 'headers' => self::JSON_BODY],
            $request->options
        );
    }

    public function testAnUpdatePutsThePayloadOnTheEncodedEntity(): void
    {
        $this->host()->update($this->ref, 'e 1', ['title' => 'Lek']);

        $request = $this->onlySent();
        $this->assertSame('PUT', $request->method);
        $this->assertSame('e%201', $request->path);
        $this->assertSame(['title' => 'Lek', 'register' => 2, 'schema' => 'zaak', 'object' => 'uuid-1'], $request->options['body']);
        $this->assertSame(self::JSON_BODY, $request->options['headers']);
    }

    public function testADeleteAsksTheEncodedEntityWithoutABody(): void
    {
        $this->host()->delete($this->ref, 'e1');

        $request = $this->onlySent();
        $this->assertSame('DELETE', $request->method);
        $this->assertSame('e1', $request->path);
        $this->assertArrayNotHasKey('body', $request->options);
        $this->assertSame(self::JSON, $request->options['headers']);
        $this->assertSame(['register' => 2, 'schema' => 'zaak', 'object' => 'uuid-1'], $request->options['query']);
    }
}
