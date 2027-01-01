<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Tests\Unit\Service;

use OCA\Vinarium\Db\BottleMapper;
use OCA\Vinarium\Db\Cellar;
use OCA\Vinarium\Db\CellarMapper;
use OCA\Vinarium\Db\Compartment;
use OCA\Vinarium\Db\CompartmentMapper;
use OCA\Vinarium\Db\Level;
use OCA\Vinarium\Db\LevelMapper;
use OCA\Vinarium\Db\Shelf;
use OCA\Vinarium\Db\ShelfMapper;
use OCA\Vinarium\Db\Slot;
use OCA\Vinarium\Db\SlotMapper;
use OCA\Vinarium\Service\CellarService;
use OCP\IDBConnection;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CellarServiceLocalizationTest extends TestCase {
	private const EN = [
		'Mein Weinkeller' => 'My wine cellar',
		'Regal %s' => 'Shelf %s',
		'Fach %s' => 'Compartment %s',
	];

	private const FR = [
		'Mein Weinkeller' => 'Ma cave à vin',
		'Regal %s' => 'Étagère %s',
		'Fach %s' => 'Compartiment %s',
	];

	private CellarMapper&MockObject $cellarMapper;
	private ShelfMapper&MockObject $shelfMapper;
	private CompartmentMapper&MockObject $compartmentMapper;
	private LevelMapper&MockObject $levelMapper;
	private SlotMapper&MockObject $slotMapper;
	private IDBConnection&MockObject $db;

	protected function setUp(): void {
		$this->cellarMapper = $this->createMock(CellarMapper::class);
		$this->shelfMapper = $this->createMock(ShelfMapper::class);
		$this->compartmentMapper = $this->createMock(CompartmentMapper::class);
		$this->levelMapper = $this->createMock(LevelMapper::class);
		$this->slotMapper = $this->createMock(SlotMapper::class);
		$this->db = $this->createMock(IDBConnection::class);
	}

	/** @param array<string, string> $translations */
	private function l10n(array $translations): IL10N {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static function (string $text, $parameters = []) use ($translations): string {
				$translated = $translations[$text] ?? $text;
				if ($parameters === [] || $parameters === '') {
					return $translated;
				}
				return vsprintf($translated, is_array($parameters) ? $parameters : [$parameters]);
			}
		);
		return $l10n;
	}

	private function service(IL10N $l10n): CellarService {
		return new CellarService(
			$this->cellarMapper,
			$this->shelfMapper,
			$this->compartmentMapper,
			$this->levelMapper,
			$this->slotMapper,
			$this->createMock(BottleMapper::class),
			$this->db,
			$l10n,
		);
	}

	/** @return array<string, array{array<string,string>, string, string, list<string>}> */
	public static function defaultCellarProvider(): array {
		return [
			'de' => [[], 'Mein Weinkeller', 'Regal 1', ['Fach 1', 'Fach 2', 'Fach 3', 'Fach 4']],
			'en' => [self::EN, 'My wine cellar', 'Shelf 1', [
				'Compartment 1', 'Compartment 2', 'Compartment 3', 'Compartment 4',
			]],
			'fr' => [self::FR, 'Ma cave à vin', 'Étagère 1', [
				'Compartiment 1', 'Compartiment 2', 'Compartiment 3', 'Compartiment 4',
			]],
		];
	}

	/**
	 * @dataProvider defaultCellarProvider
	 * @param array<string, string> $translations
	 * @param list<string> $expectedLabels
	 */
	public function testCreateDefaultCellarLocalizesDefaults(
		array $translations,
		string $expectedCellar,
		string $expectedShelf,
		array $expectedLabels,
	): void {
		$shelfNames = [];
		$compartmentLabels = [];
		$nextId = 1000;

		$this->cellarMapper->method('findByOwner')->willReturn([]);
		$this->cellarMapper->method('insert')->willReturnCallback(static function (Cellar $c): Cellar {
			$c->setId(1);
			return $c;
		});
		$this->shelfMapper->method('insert')->willReturnCallback(
			static function (Shelf $s) use (&$shelfNames): Shelf {
				$s->setId(10);
				$shelfNames[] = $s->getName();
				return $s;
			}
		);
		$this->compartmentMapper->method('insert')->willReturnCallback(
			static function (Compartment $c) use (&$compartmentLabels, &$nextId): Compartment {
				$c->setId($nextId++);
				$compartmentLabels[] = $c->getLabel();
				return $c;
			}
		);
		$this->levelMapper->method('insert')->willReturnCallback(
			static function (Level $l) use (&$nextId): Level {
				$l->setId($nextId++);
				return $l;
			}
		);
		$this->slotMapper->method('insert')->willReturnCallback(
			static function (Slot $s) use (&$nextId): Slot {
				$s->setId($nextId++);
				return $s;
			}
		);

		$cellar = $this->service($this->l10n($translations))->createDefaultCellar('alice');

		$this->assertSame($expectedCellar, $cellar->getName());
		$this->assertSame([$expectedShelf], $shelfNames);
		$this->assertSame($expectedLabels, $compartmentLabels);
	}

	public function testCreateShelfLocalizesCompartmentLabels(): void {
		$cellar = new Cellar();
		$cellar->setId(1);
		$cellar->setOwnerUserId('alice');
		$this->cellarMapper->method('findByOwner')->willReturn([$cellar]);
		$this->shelfMapper->method('findByCellar')->willReturn([]);
		$this->shelfMapper->method('insert')->willReturnCallback(static function (Shelf $s): Shelf {
			$s->setId(10);
			return $s;
		});
		$labels = [];
		$nextId = 100;
		$this->compartmentMapper->method('insert')->willReturnCallback(
			static function (Compartment $c) use (&$labels, &$nextId): Compartment {
				$c->setId($nextId++);
				$labels[] = $c->getLabel();
				return $c;
			}
		);
		$this->levelMapper->method('insert')->willReturnCallback(
			static function (Level $l) use (&$nextId): Level {
				$l->setId($nextId++);
				return $l;
			}
		);
		$this->slotMapper->method('insert')->willReturnCallback(
			static function (Slot $s) use (&$nextId): Slot {
				$s->setId($nextId++);
				return $s;
			}
		);

		$this->service($this->l10n(self::FR))->createShelf(
			'alice',
			'Étagère salon',
			2,
			[['columnsFront' => 1, 'columnsBack' => null]],
		);

		$this->assertSame(['Compartiment 1', 'Compartiment 2'], $labels);
	}

	public function testCreateShelfCreatesLocalizedCellarWhenMissing(): void {
		$cellarNames = [];
		$this->cellarMapper->method('findByOwner')->willReturn([]);
		$this->cellarMapper->method('insert')->willReturnCallback(
			static function (Cellar $c) use (&$cellarNames): Cellar {
				$c->setId(1);
				$cellarNames[] = $c->getName();
				return $c;
			}
		);
		$this->shelfMapper->method('findByCellar')->willReturn([]);
		$this->shelfMapper->method('insert')->willReturnCallback(static function (Shelf $s): Shelf {
			$s->setId(10);
			return $s;
		});
		$nextId = 100;
		$this->compartmentMapper->method('insert')->willReturnCallback(
			static function (Compartment $c) use (&$nextId): Compartment {
				$c->setId($nextId++);
				return $c;
			}
		);
		$this->levelMapper->method('insert')->willReturnCallback(
			static function (Level $l) use (&$nextId): Level {
				$l->setId($nextId++);
				return $l;
			}
		);
		$this->slotMapper->method('insert')->willReturnCallback(
			static function (Slot $s) use (&$nextId): Slot {
				$s->setId($nextId++);
				return $s;
			}
		);

		$this->service($this->l10n(self::FR))->createShelf(
			'alice',
			'Salon',
			1,
			[['columnsFront' => 1, 'columnsBack' => null]],
		);

		$this->assertSame(['Ma cave à vin'], $cellarNames);
	}

	/** @return array<string, array{array<string,string>, list<string>, string}> */
	public static function nextDefaultLabelProvider(): array {
		return [
			'fr localized gap' => [self::FR, ['Compartiment 1', 'Compartiment 3'], 'Compartiment 4'],
			'fr legacy Fach' => [self::FR, ['Fach 1', 'Fach 3'], 'Compartiment 4'],
			'fr android Casier' => [self::FR, ['Casier 1', 'Casier 3'], 'Compartiment 4'],
			'fr custom labels' => [self::FR, ['Cave A', 'Cave B'], 'Compartiment 3'],
			'fr custom Casier label' => [self::FR, ['Casier bois'], 'Compartiment 2'],
			'en localized gap' => [self::EN, ['Compartment 4', 'Custom'], 'Compartment 5'],
			'de legacy Fach' => [[], ['Fach 1', 'Fach 4'], 'Fach 5'],
		];
	}

	/**
	 * @dataProvider nextDefaultLabelProvider
	 * @param array<string, string> $translations
	 * @param list<string> $existingLabels
	 */
	public function testAddCompartmentUsesLocalizedOrLegacyDefaultLabel(
		array $translations,
		array $existingLabels,
		string $expected,
	): void {
		$shelf = new Shelf();
		$shelf->setId(5);
		$shelf->setCellarId(1);
		$cellar = new Cellar();
		$cellar->setId(1);
		$cellar->setOwnerUserId('alice');

		$existing = [];
		foreach ($existingLabels as $i => $label) {
			$comp = new Compartment();
			$comp->setId(100 + $i);
			$comp->setShelfId(5);
			$comp->setLabel($label);
			$comp->setSortOrder($i);
			$existing[] = $comp;
		}

		$this->shelfMapper->method('find')->with(5)->willReturn($shelf);
		$this->cellarMapper->method('find')->with(1)->willReturn($cellar);
		$this->compartmentMapper->method('findByShelf')->with(5)->willReturn($existing);
		$insertedLabel = null;
		$this->compartmentMapper->expects($this->once())->method('insert')
			->willReturnCallback(static function (Compartment $c) use (&$insertedLabel): Compartment {
				$c->setId(200);
				$insertedLabel = $c->getLabel();
				return $c;
			});
		$nextId = 300;
		$this->levelMapper->method('insert')->willReturnCallback(
			static function (Level $l) use (&$nextId): Level {
				$l->setId($nextId++);
				return $l;
			}
		);
		$this->slotMapper->method('insert')->willReturnCallback(
			static function (Slot $s) use (&$nextId): Slot {
				$s->setId($nextId++);
				return $s;
			}
		);

		$this->service($this->l10n($translations))->addCompartmentToShelf(
			5,
			'alice',
			[['columnsFront' => 1, 'columnsBack' => null]],
		);

		$this->assertSame($expected, $insertedLabel);
	}

	/** @return array<string, array{array<string,string>, list<string>, array<int, string>}> */
	public static function renumberProvider(): array {
		return [
			'fr localized' => [
				self::FR,
				['Compartiment 2', 'Ma cave', 'Compartiment 5'],
				[51 => 'Compartiment 1', 53 => 'Compartiment 3'],
			],
			'fr legacy Fach' => [
				self::FR,
				['Fach 2', 'Ma cave', 'Fach 4'],
				[51 => 'Compartiment 1', 53 => 'Compartiment 3'],
			],
			'fr android Casier' => [
				self::FR,
				['Casier 2', 'Ma cave', 'Casier 4'],
				[51 => 'Compartiment 1', 53 => 'Compartiment 3'],
			],
			'de legacy Fach' => [
				[],
				['Fach 2', 'Keller', 'Fach 4'],
				[51 => 'Fach 1', 53 => 'Fach 3'],
			],
			'en localized' => [
				self::EN,
				['Compartment 3', 'Custom'],
				[51 => 'Compartment 1'],
			],
			'already sequential' => [
				self::FR,
				['Compartiment 1', 'Compartiment 2'],
				[],
			],
		];
	}

	/**
	 * @dataProvider renumberProvider
	 * @param array<string, string> $translations
	 * @param list<string> $remainingLabels
	 * @param array<int, string> $expectedUpdates
	 */
	public function testDestroyCompartmentRenumbersLocalizedAndLegacyDefaults(
		array $translations,
		array $remainingLabels,
		array $expectedUpdates,
	): void {
		$target = new Compartment();
		$target->setId(50);
		$target->setShelfId(5);
		$target->setLabel('Compartiment 1');

		$shelf = new Shelf();
		$shelf->setId(5);
		$shelf->setCellarId(1);
		$cellar = new Cellar();
		$cellar->setId(1);
		$cellar->setOwnerUserId('alice');

		$remaining = [];
		foreach ($remainingLabels as $i => $label) {
			$comp = new Compartment();
			$comp->setId(51 + $i);
			$comp->setShelfId(5);
			$comp->setLabel($label);
			$comp->setSortOrder($i);
			$remaining[] = $comp;
		}

		$this->compartmentMapper->method('find')->with(50)->willReturn($target);
		$this->shelfMapper->method('find')->with(5)->willReturn($shelf);
		$this->cellarMapper->method('find')->with(1)->willReturn($cellar);
		$this->slotMapper->method('findByCompartment')->with(50)->willReturn([]);
		$this->levelMapper->method('findByCompartment')->with(50)->willReturn([]);
		$this->compartmentMapper->expects($this->once())->method('delete')->with($target);
		$this->compartmentMapper->method('findByShelf')->with(5)->willReturn($remaining);
		$updates = [];
		$this->compartmentMapper->method('update')->willReturnCallback(
			static function (Compartment $c) use (&$updates): Compartment {
				$updates[(int)$c->getId()] = $c->getLabel();
				return $c;
			}
		);

		$this->service($this->l10n($translations))->destroyCompartment(50, 'alice');

		$this->assertSame($expectedUpdates, $updates);
	}
}
