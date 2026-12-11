<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the two controller traits no test named, through a
 * small host class. RequiresJsonBodyTrait lets a JSON or empty content type
 * through (parameters ignored, case-insensitive) and refuses anything else
 * with 415 naming the route. ObjectLinkActionsTrait answers 404 for a
 * missing object (null, or not found while resolving or while acting),
 * maps other failures through the controller (or 500 for a listing),
 * wraps fetched results with their total, requires a name before creating
 * a named link (201 with the link), builds the link target from the
 * object, and reports an absent app as 501.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Trait;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Closure;
use Exception;
use OCA\OpenRegister\Controller\Support\ObjectLinkRoute;
use OCA\OpenRegister\Controller\Trait\ObjectLinkActionsTrait;
use OCA\OpenRegister\Controller\Trait\RequiresJsonBodyTrait;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\LinkTarget;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A link controller in miniature: the object service resolves to a fixed
 * answer, and mapException turns any failure into a 409.
 */
final class LinkTraitsHost
{
    use ObjectLinkActionsTrait;
    use RequiresJsonBodyTrait;

    /**
     * What the object service was asked for.
     *
     * @var array<string, string>
     */
    public array $resolved = [];

    /**
     * The object service the traits read through.
     *
     * @var object
     */
    public object $objectService;

    public function __construct(public IRequest $request, ObjectEntity|Exception|null $answer)
    {
        $host = $this;
        $this->objectService = new class ($host, $answer) {
            public function __construct(private LinkTraitsHost $host, private ObjectEntity|Exception|null $answer)
            {
            }

            public function setRegister(string $register): void
            {
                $this->host->resolved['register'] = $register;
            }

            public function setSchema(string $schema): void
            {
                $this->host->resolved['schema'] = $schema;
            }

            public function setObject(string $id): void
            {
                $this->host->resolved['id'] = $id;
            }

            public function getObject(): ?ObjectEntity
            {
                if ($this->answer instanceof Exception) {
                    throw $this->answer;
                }

                return $this->answer;
            }
        };
    }

    protected function mapException(Exception $exception): JSONResponse
    {
        return new JSONResponse(['mapped' => $exception->getMessage()], 409);
    }

    public function call(string $method, mixed ...$args): mixed
    {
        return $this->$method(...$args);
    }
}

class LinkControllerTraitsTest extends TestCase
{
    private function host(ObjectEntity|Exception|null $answer = null, array $headers = [], array $params = []): LinkTraitsHost
    {
        $request = $this->createStub(IRequest::class);
        $request->method('getHeader')->willReturnCallback(fn (string $name): string => $headers[$name] ?? '');
        $request->method('getParam')->willReturnCallback(fn (string $key, mixed $default = null): mixed => $params[$key] ?? $default);
        return new LinkTraitsHost($request, $answer);
    }

    private function object(): ObjectEntity
    {
        $object = new ObjectEntity();
        $object->setUuid('obj-1');
        $object->setRegister('3');
        $object->setSchema('7');
        return $object;
    }

    private function route(): ObjectLinkRoute
    {
        return new ObjectLinkRoute('zaken', 'zaak', 'obj-1');
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function contentTypes(): array
    {
        return [
            'json'                 => ['application/json', true],
            'json with charset'    => ['application/json; charset=utf-8', true],
            'upper case, spaced'   => ['  Application/JSON ', true],
            'none'                 => ['', true],
            'form'                 => ['application/x-www-form-urlencoded', false],
            'multipart'            => ['multipart/form-data; boundary=x', false],
            'json-like but not it' => ['application/json-patch+json', false],
        ];
    }

    #[DataProvider('contentTypes')]
    public function testOnlyAJsonOrEmptyContentTypeGetsThrough(string $contentType, bool $allowed): void
    {
        $refusal = $this->host(headers: ['Content-Type' => $contentType])->call('refuseNonJsonBody', 'POST /api/links');
        if ($allowed === true) {
            self::assertNull($refusal);
            return;
        }

        self::assertSame(415, $refusal->getStatus());
        self::assertSame(
            ['error' => 'unsupported_media_type', 'reason' => 'POST /api/links requires Content-Type: application/json'],
            $refusal->getData()
        );
    }

    public function testTheActionRunsOnTheResolvedObject(): void
    {
        $object = $this->object();
        $host   = $this->host($object);
        $seen   = null;
        $answer = $host->call('onLinkedObject', $this->route(), function (ObjectEntity $o) use (&$seen): JSONResponse {
            $seen = $o;
            return new JSONResponse(['ok' => true]);
        });

        self::assertSame($object, $seen);
        self::assertSame(['ok' => true], $answer->getData());
        self::assertSame(['register' => 'zaken', 'schema' => 'zaak', 'id' => 'obj-1'], $host->resolved);
    }

    /**
     * @return array<string, array{ObjectEntity|Exception|string|null, bool}>
     */
    public static function missingObjects(): array
    {
        return [
            'resolves to null'             => [null, false],
            'not found while resolving'    => [new DoesNotExistException('gone'), false],
            'not found inside the action'  => ['object', true],
        ];
    }

    #[DataProvider('missingObjects')]
    public function testAMissingObjectAnswers404(ObjectEntity|Exception|string|null $answer, bool $actionThrows): void
    {
        if ($answer === 'object') {
            $answer = $this->object();
        }

        $host   = $this->host($answer);
        $action = function () use ($actionThrows): JSONResponse {
            if ($actionThrows === true) {
                throw new DoesNotExistException('gone');
            }

            self::fail('the action must not run without an object');
        };

        foreach (['onLinkedObject', 'listLinkedObject'] as $method) {
            $response = $host->call($method, $this->route(), $action);
            self::assertSame(404, $response->getStatus());
            self::assertSame(['error' => 'Object not found'], $response->getData());
        }
    }

    public function testOtherFailuresAreMappedForActionsAnd500ForListings(): void
    {
        $host   = $this->host($this->object());
        $action = fn (): JSONResponse => throw new RuntimeException('backend down');

        $mapped = $host->call('onLinkedObject', $this->route(), $action);
        self::assertSame(409, $mapped->getStatus());
        self::assertSame(['mapped' => 'backend down'], $mapped->getData());

        $listed = $host->call('listLinkedObject', $this->route(), $action);
        self::assertSame(500, $listed->getStatus());
        self::assertSame(['error' => 'backend down'], $listed->getData());
    }

    public function testResultsAreWrappedWithTheirTotal(): void
    {
        $object  = $this->object();
        $wrapped = $this->host()->call('resultsOf', fn (ObjectEntity $o): array => [['id' => 1], ['id' => 2]]);
        self::assertInstanceOf(Closure::class, $wrapped);
        self::assertSame(['results' => [['id' => 1], ['id' => 2]], 'total' => 2], $wrapped($object)->getData());
    }

    public function testANamedLinkNeedsANameAndIsCreatedOnTheObjectsTarget(): void
    {
        $created = null;
        $create  = function (LinkTarget $target, string $name) use (&$created): object {
            $created = [$target, $name];
            return new class ($name) {
                public function __construct(private string $name)
                {
                }

                public function jsonSerialize(): array
                {
                    return ['name' => $this->name];
                }
            };
        };

        $blank = $this->host(params: ['name' => '   '])->call('namedLinkOf', $create)($this->object());
        self::assertSame(400, $blank->getStatus());
        self::assertSame(['error' => 'name is required'], $blank->getData());
        self::assertNull($created);

        $made = $this->host(params: ['name' => 'Overleg'])->call('namedLinkOf', $create)($this->object());
        self::assertSame(201, $made->getStatus());
        self::assertSame(['name' => 'Overleg'], $made->getData());
        self::assertSame('Overleg', $created[1]);
        self::assertSame(['obj-1', 3, 7], [$created[0]->objectUuid, $created[0]->registerId, $created[0]->schemaId()]);
    }

    public function testAnAbsentAppAnswers501(): void
    {
        $response = $this->host()->call('appNotInstalled', 'Deck');
        self::assertSame(501, $response->getStatus());
        self::assertSame(['error' => 'Deck app is not installed', 'code' => 'APP_NOT_AVAILABLE'], $response->getData());
    }
}
