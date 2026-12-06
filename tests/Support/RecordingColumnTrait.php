<?php
/**
 * SPDX-FileCopyrightText: 2024 Conduction b.v. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A recording column double valid on every Nextcloud major this app declares.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Support
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl
 * @link     https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Support;

use Closure;
use Doctrine\DBAL\Types\Type as DBALType;

/**
 * A column that records writes, for migrations that rewrite a column through the Doctrine API.
 *
 * On NC 35+ it is a {@see ServerShapedColumn}; below that, a Doctrine column double
 * configured to record the same calls. Either way `$record` receives (property, value),
 * with the type as its name.
 */
trait RecordingColumnTrait {
	/**
	 * A recording column of the given type and length.
	 *
	 * @param string   $typeName The current type name (a Types constant).
	 * @param int|null $length   The current length.
	 * @param Closure  $record   Receives (property, value) for every write.
	 *
	 * @return object The column double.
	 */
	private function recordingColumn(string $typeName, ?int $length, Closure $record): object {
		if (interface_exists('\OCP\DB\Schema\IColumn') === true) {
			return new ServerShapedColumn(typeName: $typeName, length: $length, record: $record);
		}

		$column = $this->createMock(originalClassName: '\Doctrine\DBAL\Schema\Column');
		$column->method('getType')->willReturn(DBALType::getType(name: $typeName));
		$column->method('getLength')->willReturn($length);
		$setters = [
			'setType'    => 'type',
			'setLength'  => 'length',
			'setNotnull' => 'notnull',
			'setDefault' => 'default',
			'setComment' => 'comment',
		];
		foreach ($setters as $method => $key) {
			$column->method($method)->willReturnCallback(
				static function ($value) use ($record, $key, $column) {
					if ($value instanceof DBALType) {
						$value = DBALType::lookupName($value);
					}

					$record($key, $value);
					return $column;
				}
			);
		}

		return $column;
	}//end recordingColumn()
}//end trait
