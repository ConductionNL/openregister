<?php

declare(strict_types=1);

/**
 * MdtoXmlGenerator: a declared party without a role is written as a plain betrokkene.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Edepot
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Edepot;

use DOMDocument;
use DOMXPath;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Archival\ArchivalSchemaLookup;
use OCA\OpenRegister\Service\Archival\MdtoMappingResolver;
use OCA\OpenRegister\Service\Archival\ObjectArchivalAnnotation;
use OCA\OpenRegister\Service\Archival\RetentionEvaluator;
use OCA\OpenRegister\Service\Configuration\AppSettingsAccess;
use OCA\OpenRegister\Service\Edepot\MdtoBestandGenerator;
use OCA\OpenRegister\Service\Edepot\MdtoDocumentWriter;
use OCA\OpenRegister\Service\Edepot\MdtoEventMapper;
use OCA\OpenRegister\Service\Edepot\MdtoInputReaders;
use OCA\OpenRegister\Service\Edepot\MdtoPreconditions;
use OCA\OpenRegister\Service\Edepot\MdtoSourceReader;
use OCA\OpenRegister\Service\Edepot\MdtoValueReader;
use OCA\OpenRegister\Service\Edepot\MdtoValueSources;
use OCA\OpenRegister\Service\Edepot\MdtoXmlGenerator;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * The relation label of a party declared without a role.
 */
#[CoversClass(MdtoXmlGenerator::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchivalSchemaLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ObjectArchivalAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\RetentionEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\RetentionClock::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\AppSettingsAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\Edepot\ArchivalFactKey::class)]
#[UsesClass(\OCA\OpenRegister\Service\Edepot\ArchivalSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\Edepot\InformatieobjectRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Edepot\MdtoBegrip::class)]
#[UsesClass(\OCA\OpenRegister\Service\Edepot\MdtoBestandGenerator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Edepot\MdtoDocumentWriter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Edepot\MdtoInputReaders::class)]
#[UsesClass(\OCA\OpenRegister\Service\Edepot\MdtoPreconditions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Edepot\MdtoSourceReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Edepot\MdtoValueReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Edepot\MdtoValueSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Edepot\MdtoVerwijzing::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class MdtoXmlGeneratorPartyRoleTest extends TestCase {

	/**
	 * A party without a role is related as `betrokkene`.
	 *
	 * @return void
	 */
	public function testAPartyWithoutARoleIsAPlainBetrokkene(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnMap(
			[
				['openregister', 'organisation_identifier', '', 'ORG-001'],
				['openregister', 'organisation_name', '', 'Test Organisation'],
				['openregister', 'organisation_name', 'OpenRegister', 'Test Organisation'],
				['openregister', 'organisation_identifier', 'OpenRegister', 'ORG-001'],
			]
		);
		$events = $this->createMock(MdtoEventMapper::class);
		$events->method('forObject')->willReturn([]);

		$annotations  = new ObjectArchivalAnnotation(
			lookup: new ArchivalSchemaLookup(schemaMapper: $this->createMock(SchemaMapper::class), logger: new NullLogger()),
			evaluator: new RetentionEvaluator(logger: new NullLogger())
		);
		$sourceReader = new MdtoSourceReader(new MdtoValueReader(), $annotations);
		$writer       = new MdtoDocumentWriter();
		$preconditions = new MdtoPreconditions(
			new MdtoInputReaders($sourceReader, new MdtoBestandGenerator($writer), $this->createMock(MdtoMappingResolver::class)),
			new AppSettingsAccess($appConfig, $this->createMock(IAppManager::class), $this->createMock(LoggerInterface::class))
		);
		$generator = new MdtoXmlGenerator(new MdtoValueSources($appConfig, $events, $sourceReader), new MdtoBestandGenerator($writer), $preconditions);

		$object = new ObjectEntity();
		$object->setUuid('rec-1');
		$object->setTmlo([]);
		$object->setObject(['title' => 'Aanvraag']);
		$object->setRetention(
			[
				'archiefnominatie' => 'bewaren',
				'bewaartermijn' => 'P20Y',
				'annotation' => ['effectiveRetention' => 'P20Y', 'matchedRule' => null, 'parties' => [['name' => 'Gemeente Zuiddrecht']]],
			]
		);

		$dom = new DOMDocument();
		$dom->loadXML($generator->generate($object, []));
		$xpath = new DOMXPath($dom);
		$xpath->registerNamespace('m', 'https://www.nationaalarchief.nl/mdto');

		$this->assertSame('betrokkene', $xpath->evaluate('string(//m:betrokkene/m:betrokkeneTypeRelatie/m:begripLabel)'));
		$this->assertSame('Gemeente Zuiddrecht', $xpath->evaluate('string(//m:betrokkene/m:betrokkeneActor/m:verwijzingNaam)'));
	}//end testAPartyWithoutARoleIsAPlainBetrokkene()
}//end class
