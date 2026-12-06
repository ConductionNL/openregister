<?php

/**
 * Direct tests for small lib/Db schema and statistics carriers no test called.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\AuditTrail\AuditStatisticsScope;
use OCA\OpenRegister\Db\RuleRunSummary\RuleEvaluation;
use OCA\OpenRegister\Db\Schema\AuthorizationEntry;
use OCA\OpenRegister\Db\Schema\ConfigurationValidator;
use OCA\OpenRegister\Db\Schema\ObjectSourceDeclaration;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\TestCase;

/**
 * RuleEvaluation::isError, AuthorizationEntry::where, ObjectSourceDeclaration::declared,
 * ConfigurationValidator::droppedKeys and AuditStatisticsScope::narrow.
 */
class DbSchemaCarriersDirectTest extends TestCase
{
    /**
     * Only a non-empty error makes an evaluation an error.
     *
     * @return void
     */
    public function testRuleEvaluationIsError(): void
    {
        $moment = new DateTime('2026-12-06T10:00:00+00:00');

        self::assertFalse((new RuleEvaluation(verdict: 'pass', moment: $moment))->isError());
        self::assertFalse((new RuleEvaluation(verdict: 'pass', moment: $moment, error: ''))->isError());
        self::assertTrue((new RuleEvaluation(verdict: 'error', moment: $moment, error: 'boom'))->isError());
    }//end testRuleEvaluationIsError()

    /**
     * An authorization entry names its action and where it was declared.
     *
     * @return void
     */
    public function testAuthorizationEntryWhere(): void
    {
        self::assertSame("action 'read' in the schema \"zaak\"", (new AuthorizationEntry(key: 'read', value: ['admin'], context: 'the schema "zaak"'))->where());
        self::assertSame('action \'0\' in x', (new AuthorizationEntry(key: 0, value: null, context: 'x'))->where());
    }//end testAuthorizationEntryWhere()

    /**
     * An explicit source must name a provider; without one a saved view makes a read-only view source.
     *
     * @return void
     */
    public function testObjectSourceDeclared(): void
    {
        $declaration = new ObjectSourceDeclaration();
        $source      = ['provider' => 'sql', 'config' => ['table' => 't']];

        self::assertSame($source, $declaration->declared(['x-openregister-object-source' => $source]));
        self::assertNull($declaration->declared(['x-openregister-object-source' => ['provider' => '']]));
        self::assertSame(
            $source,
            $declaration->declared(['x-openregister-object-source' => $source, 'x-openregister-view' => ['view' => 'v-1']])
        );
        self::assertSame(
            ['provider' => 'view', 'config' => ['view' => 'v-1'], 'readOnly' => true],
            $declaration->declared(['x-openregister-view' => ['view' => 'v-1']])
        );
        self::assertSame(
            ['provider' => 'view', 'config' => ['view' => 7], 'readOnly' => true],
            $declaration->declared(['x-openregister-view' => ['view' => 7]])
        );
        self::assertNull($declaration->declared(['x-openregister-view' => ['view' => '']]));
        self::assertNull($declaration->declared(null));
    }//end testObjectSourceDeclared()

    /**
     * droppedKeys lists what validate() left out, and nothing before it ran.
     *
     * @return void
     */
    public function testConfigurationValidatorDroppedKeys(): void
    {
        $validator = new ConfigurationValidator(properties: []);
        self::assertSame([], $validator->droppedKeys());

        $kept = $validator->validate(['x-openregister-nope' => 1, 'plainUnknown' => 2]);

        self::assertNotSame([], $validator->droppedKeys());
        foreach ($validator->droppedKeys() as $key) {
            self::assertArrayNotHasKey($key, $kept);
        }
    }//end testConfigurationValidatorDroppedKeys()

    /**
     * The statistics scope narrows by register and schema when given, as strings.
     *
     * @return void
     */
    public function testAuditStatisticsScopeNarrow(): void
    {
        $calls = [];
        $expr  = $this->createMock(IExpressionBuilder::class);
        $expr->method('eq')->willReturnCallback(static function (string $column, string $param) use (&$calls): string {
            $calls[] = $column.'='.$param;
            return 'eq';
        });
        $qb = $this->createMock(IQueryBuilder::class);
        $qb->method('expr')->willReturn($expr);
        $qb->method('createNamedParameter')->willReturnCallback(static function (mixed $value, mixed $type) use (&$calls): string {
            self::assertSame(IQueryBuilder::PARAM_STR, $type);
            $calls[] = 'param '.var_export($value, true);
            return ':p';
        });
        $qb->method('andWhere')->willReturnSelf();

        (new AuditStatisticsScope(registerId: 3, schemaId: 9))->narrow($qb);
        (new AuditStatisticsScope(schemaId: 4))->narrow($qb);
        (new AuditStatisticsScope())->narrow($qb);

        self::assertSame(["param '3'", 'register=:p', "param '9'", 'schema=:p', "param '4'", 'schema=:p'], $calls);
    }//end testAuditStatisticsScopeNarrow()
}//end class
