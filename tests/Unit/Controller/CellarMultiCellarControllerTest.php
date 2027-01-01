<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Tests\Unit\Controller;

use DateTime;
use OCA\Vinarium\Controller\CellarController;
use OCA\Vinarium\Db\Cellar;
use OCA\Vinarium\Db\Shelf;
use OCA\Vinarium\Db\SlotMapper;
use OCA\Vinarium\Exception\NotFoundException;
use OCA\Vinarium\Exception\ValidationException;
use OCA\Vinarium\Service\CellarService;
use OCA\Vinarium\Service\CellarShareService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CellarMultiCellarControllerTest extends TestCase {
	private CellarService&MockObject $cellarService;
	private CellarShareService&MockObject $cellarShareService;
	private IRequest&MockObject $request;

	protected function setUp(): void {
		$this->cellarService = $this->createMock(CellarService::class);
		$this->cellarShareService = $this->createMock(CellarShareService::class);
		$this->cellarShareService->method('resolveDataOwner')->willReturnArgument(0);
		$this->request = $this->createMock(IRequest::class);
	}

	/** @param array<string, mixed> $params */
	private function requestParams(array $params): void {
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null) => $params[$key] ?? $default
		);
		$this->request->method('getParams')->willReturn($params);
	}

	private function controller(?string $userId = 'alice'): CellarController {
		return new CellarController(
			$this->request,
			$userId,
			$this->cellarService,
			$this->createMock(SlotMapper::class),
			$this->cellarShareService,
		);
	}

	private function cellar(int $id, string $name, string $currency, string $owner = 'alice'): Cellar {
		$cellar = new Cellar();
		$cellar->setId($id);
		$cellar->setUuid('123e4567-e89b-42d3-a456-42661417400' . $id);
		$cellar->setOwnerUserId($owner);
		$cellar->setName($name);
		$cellar->setCurrency($currency);
		$cellar->setCreatedAt(new DateTime('2027-01-01T10:00:00+00:00'));
		return $cellar;
	}

	public function testListCellarsReturnsRequiredShapeOldestFirst(): void {
		$first = $this->cellar(1, 'Suisse', 'CHF');
		$second = $this->cellar(2, 'Espagne', 'EUR');
		$this->cellarService->expects($this->once())->method('listCellars')
			->with('alice')->willReturn([$first, $second]);

		$response = $this->controller()->listCellars();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame([
			'cellars' => [
				[
					'id' => 1,
					'uuid' => '123e4567-e89b-42d3-a456-426614174001',
					'name' => 'Suisse',
					'currency' => 'CHF',
					'location' => null,
					'createdAt' => '2027-01-01T10:00:00+00:00',
				],
				[
					'id' => 2,
					'uuid' => '123e4567-e89b-42d3-a456-426614174002',
					'name' => 'Espagne',
					'currency' => 'EUR',
					'location' => null,
					'createdAt' => '2027-01-01T10:00:00+00:00',
				],
			],
		], $response->getData());
	}

	public function testListCellarsUsesResolvedDataOwnerForSharee(): void {
		$this->cellarShareService = $this->createMock(CellarShareService::class);
		$this->cellarShareService->method('resolveDataOwner')->with('marina')->willReturn('lucas');
		$this->cellarService->expects($this->once())->method('listCellars')
			->with('lucas')->willReturn([$this->cellar(1, 'Cave', 'CHF', 'lucas')]);

		$response = $this->controller('marina')->listCellars();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertCount(1, $response->getData()['cellars']);
	}

	public function testListCellarsRequiresAuthentication(): void {
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller(null)->listCellars()->getStatus());
	}

	public function testCreateCellarReturns201(): void {
		$cellar = $this->cellar(2, 'Espagne', 'EUR');
		$this->requestParams(['name' => '  Espagne  ', 'currency' => ' eur ']);
		$this->cellarService->expects($this->once())->method('createCellar')
			->with('alice', 'Espagne', ' eur ', null)
			->willReturn($cellar);

		$response = $this->controller()->createCellar();

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame($cellar, $response->getData());
	}

	public function testCreateCellarWithoutCurrencyPassesNull(): void {
		$cellar = $this->cellar(2, 'Espagne', 'EUR');
		$this->requestParams(['name' => 'Espagne']);
		$this->cellarService->expects($this->once())->method('createCellar')
			->with('alice', 'Espagne', null, null)
			->willReturn($cellar);

		$response = $this->controller()->createCellar();

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
	}

	public function testCreateCellarRejectsEmptyName(): void {
		$this->requestParams(['name' => '   ']);
		$this->cellarService->expects($this->never())->method('createCellar');

		$response = $this->controller()->createCellar();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('Name is required', $response->getData()['error']);
	}

	public function testCreateCellarRejectsTooLongName(): void {
		$this->requestParams(['name' => str_repeat('a', 256)]);
		$this->cellarService->expects($this->never())->method('createCellar');

		$response = $this->controller()->createCellar();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('Name too long (max 255 characters)', $response->getData()['error']);
	}

	public function testCreateCellarMapsCurrencyValidationTo400(): void {
		$this->requestParams(['name' => 'Cave', 'currency' => 'EURO']);
		$this->cellarService->method('createCellar')
			->willThrowException(new ValidationException('Currency must be a 3-letter ISO code (e.g. EUR)'));

		$response = $this->controller()->createCellar();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertStringContainsString('Currency', $response->getData()['error']);
	}

	public function testShowCellarReturnsSameShapeAsLegacyShow(): void {
		$cellar = $this->cellar(2, 'Espagne', 'EUR');
		$data = ['cellar' => $cellar, 'shelves' => []];
		$this->cellarService->expects($this->once())->method('getCellar')
			->with(2, 'alice')->willReturn($data);

		$response = $this->controller()->showCellar(2);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$payload = $response->getData();
		$this->assertSame($cellar, $payload['cellar']);
		$this->assertSame([], $payload['shelves']);
		$this->assertFalse($payload['isShared']);
		$this->assertTrue($payload['canManageShares']);
	}

	public function testShowCellarMarksSharedSession(): void {
		$this->cellarShareService = $this->createMock(CellarShareService::class);
		$this->cellarShareService->method('resolveDataOwner')->with('marina')->willReturn('lucas');
		$cellar = $this->cellar(2, 'Cave', 'CHF', 'lucas');
		$this->cellarService->method('getCellar')->with(2, 'lucas')
			->willReturn(['cellar' => $cellar, 'shelves' => []]);

		$response = $this->controller('marina')->showCellar(2);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertTrue($response->getData()['isShared']);
		$this->assertFalse($response->getData()['canManageShares']);
	}

	public function testShowCellarReturns404WhenMissingOrForeign(): void {
		$this->cellarService->method('getCellar')
			->willThrowException(new NotFoundException('Cellar 9 not found'));

		$response = $this->controller()->showCellar(9);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}

	public function testUpdateCellarChangesNameAndCurrency(): void {
		$cellar = $this->cellar(2, 'Neu', 'CHF');
		$this->requestParams(['name' => '  Neu  ', 'currency' => 'chf']);
		$this->cellarService->expects($this->once())->method('updateCellar')
			->with(2, 'alice', 'Neu', 'chf', null, false)
			->willReturn($cellar);

		$response = $this->controller()->updateCellar(2);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($cellar, $response->getData());
	}

	public function testUpdateCellarCurrencyOnly(): void {
		$cellar = $this->cellar(2, 'Cave', 'CHF');
		$this->requestParams(['currency' => 'CHF']);
		$this->cellarService->expects($this->once())->method('updateCellar')
			->with(2, 'alice', null, 'CHF', null, false)
			->willReturn($cellar);

		$response = $this->controller()->updateCellar(2);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	public function testUpdateCellarRejectsEmptyName(): void {
		$this->requestParams(['name' => '   ']);
		$this->cellarService->expects($this->never())->method('updateCellar');

		$response = $this->controller()->updateCellar(2);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('Name is required', $response->getData()['error']);
	}

	public function testUpdateCellarMapsValidationAndNotFound(): void {
		$this->requestParams(['currency' => 'nope']);
		$this->cellarService->method('updateCellar')
			->willThrowException(new ValidationException('Currency must be a 3-letter ISO code (e.g. EUR)'));
		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller()->updateCellar(2)->getStatus());

		$this->cellarService = $this->createMock(CellarService::class);
		$this->cellarService->method('updateCellar')
			->willThrowException(new NotFoundException('Cellar 2 not found'));
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller()->updateCellar(2)->getStatus());
	}

	public function testDestroyCellarReturns204(): void {
		$this->cellarService->expects($this->once())->method('deleteCellar')
			->with(5, 'alice')->willReturn(2);

		$response = $this->controller()->destroyCellar(5);

		$this->assertSame(Http::STATUS_NO_CONTENT, $response->getStatus());
	}

	public function testDestroyCellarMapsLastCellarTo400(): void {
		$this->cellarService->method('deleteCellar')
			->willThrowException(new ValidationException('Cannot delete the last cellar'));

		$response = $this->controller()->destroyCellar(5);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('Cannot delete the last cellar', $response->getData()['error']);
	}

	public function testDestroyCellarReturns404WhenMissingOrForeign(): void {
		$this->cellarService->method('deleteCellar')
			->willThrowException(new NotFoundException('Cellar 5 not found'));

		$response = $this->controller()->destroyCellar(5);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}

	public function testCreateShelfInCellarScopesToGivenCellar(): void {
		$shelf = new Shelf();
		$shelf->setId(12);
		$shelf->setCellarId(2);
		$shelf->setName('Regal');
		$this->requestParams([
			'name' => 'Regal',
			'compartmentCount' => 2,
			'levelsConfig' => [['columnsFront' => 6, 'columnsBack' => 7]],
		]);
		$this->cellarService->expects($this->once())->method('createShelfInCellar')
			->with(2, 'alice', 'Regal', 2, [['columnsFront' => 6, 'columnsBack' => 7]])
			->willReturn($shelf);

		$response = $this->controller()->createShelfInCellar(2);

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame($shelf, $response->getData());
	}

	public function testCreateShelfInCellarForwardsKind(): void {
		$shelf = new Shelf();
		$shelf->setId(12);
		$shelf->setCellarId(2);
		$shelf->setName('Frigo 1');
		$shelf->setKind('fridge');
		$levels = [['columnsFront' => 6, 'columnsBack' => null]];
		$this->requestParams([
			'name' => 'Frigo 1',
			'compartmentCount' => 1,
			'levelsConfig' => $levels,
			'kind' => 'fridge',
		]);
		$this->cellarService->expects($this->once())->method('createShelfInCellar')
			->with(2, 'alice', 'Frigo 1', 1, $levels, 'fridge')
			->willReturn($shelf);

		$response = $this->controller()->createShelfInCellar(2);

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame('fridge', $response->getData()->getKind());
	}

	public function testCreateShelfInCellarMapsInvalidKindTo400(): void {
		$this->requestParams([
			'name' => 'Frigo 1',
			'compartmentCount' => 1,
			'levelsConfig' => [['columnsFront' => 1, 'columnsBack' => null]],
			'kind' => 'garage',
		]);
		$this->cellarService->method('createShelfInCellar')
			->willThrowException(new ValidationException('kind must be one of: fridge, shelf, other'));

		$response = $this->controller()->createShelfInCellar(2);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertStringContainsString('kind', $response->getData()['error']);
	}

	public function testUpdateShelfChangesNameAndKind(): void {
		$shelf = new Shelf();
		$shelf->setId(5);
		$shelf->setName('Frigo 1');
		$shelf->setKind('fridge');
		$this->requestParams(['name' => '  Frigo 1  ', 'kind' => 'fridge']);
		$this->cellarService->expects($this->once())->method('updateShelf')
			->with(5, 'alice', 'Frigo 1', 'fridge')
			->willReturn($shelf);

		$response = $this->controller()->updateShelf(5);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($shelf, $response->getData());
	}

	public function testUpdateShelfChangesKindOnly(): void {
		$shelf = new Shelf();
		$shelf->setId(5);
		$shelf->setKind('other');
		$this->requestParams(['kind' => 'other']);
		$this->cellarService->expects($this->once())->method('updateShelf')
			->with(5, 'alice', null, 'other')
			->willReturn($shelf);

		$response = $this->controller()->updateShelf(5);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($shelf, $response->getData());
	}

	public function testUpdateShelfMapsInvalidKindTo400(): void {
		$this->requestParams(['name' => 'Frigo 1', 'kind' => 'garage']);
		$this->cellarService->method('updateShelf')
			->willThrowException(new ValidationException('kind must be one of: fridge, shelf, other'));

		$response = $this->controller()->updateShelf(5);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertStringContainsString('kind', $response->getData()['error']);
	}

	public function testUpdateShelfRequiresNameOrKind(): void {
		$this->requestParams([]);
		$this->cellarService->expects($this->never())->method('updateShelf');

		$response = $this->controller()->updateShelf(5);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	public function testUpdateShelfRejectsEmptyName(): void {
		$this->requestParams(['name' => '   ', 'kind' => 'fridge']);
		$this->cellarService->expects($this->never())->method('updateShelf');

		$response = $this->controller()->updateShelf(5);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	public function testCreateShelfInCellarMapsErrors(): void {
		$this->requestParams([
			'name' => 'Regal',
			'compartmentCount' => 1,
			'levelsConfig' => [['columnsFront' => 1, 'columnsBack' => null]],
		]);
		$this->cellarService->method('createShelfInCellar')
			->willThrowException(new NotFoundException('Cellar 9 not found'));

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller()->createShelfInCellar(9)->getStatus());

		$this->cellarService = $this->createMock(CellarService::class);
		$this->cellarService->method('createShelfInCellar')
			->willThrowException(new \InvalidArgumentException('compartmentCount must be 1–20'));
		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller()->createShelfInCellar(2)->getStatus());
	}

	public function testCreateCellarPassesLocation(): void {
		$cellar = $this->cellar(2, 'Venthône', 'CHF');
		$cellar->setLocation('Venthône');
		$this->requestParams(['name' => 'Venthône', 'currency' => 'CHF', 'location' => ' Venthône ']);
		$this->cellarService->expects($this->once())->method('createCellar')
			->with('alice', 'Venthône', 'CHF', ' Venthône ')
			->willReturn($cellar);

		$response = $this->controller()->createCellar();

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame($cellar, $response->getData());
	}

	public function testCreateCellarRejectsNonStringLocation(): void {
		$this->requestParams(['name' => 'Cave', 'location' => ['nested']]);
		$this->cellarService->expects($this->never())->method('createCellar');

		$response = $this->controller()->createCellar();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('location must be a string', $response->getData()['error']);
	}

	public function testUpdateCellarSetsLocationAndClearsItWithNullOrEmpty(): void {
		$cellar = $this->cellar(2, 'Venthône', 'CHF');
		$cellar->setLocation('Venthône');
		$this->requestParams(['location' => ' Venthône ']);
		$this->cellarService->expects($this->exactly(3))->method('updateCellar')
			->willReturnCallback(function (int $id, string $owner, ?string $name, ?string $currency, ?string $location, bool $provided) use ($cellar): Cellar {
				$this->assertSame(2, $id);
				$this->assertSame('alice', $owner);
				$this->assertNull($name);
				$this->assertNull($currency);
				$this->assertTrue($provided);
				$cellar->setLocation($location !== null && trim($location) !== '' ? trim($location) : null);
				return $cellar;
			});

		$set = $this->controller()->updateCellar(2);
		$this->assertSame(Http::STATUS_OK, $set->getStatus());
		$this->assertSame('Venthône', $set->getData()->getLocation());

		$this->request = $this->createMock(IRequest::class);
		$this->requestParams(['location' => '']);
		$clearedEmpty = $this->controller()->updateCellar(2);
		$this->assertSame(Http::STATUS_OK, $clearedEmpty->getStatus());
		$this->assertNull($clearedEmpty->getData()->getLocation());

		$this->request = $this->createMock(IRequest::class);
		$this->requestParams(['location' => null]);
		$clearedNull = $this->controller()->updateCellar(2);
		$this->assertSame(Http::STATUS_OK, $clearedNull->getStatus());
		$this->assertNull($clearedNull->getData()->getLocation());
	}

	public function testUpdateCellarWithoutLocationKeepsItUnchanged(): void {
		$cellar = $this->cellar(2, 'Neu', 'CHF');
		$this->requestParams(['name' => 'Neu']);
		$this->cellarService->expects($this->once())->method('updateCellar')
			->with(2, 'alice', 'Neu', null, null, false)
			->willReturn($cellar);

		$response = $this->controller()->updateCellar(2);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	public function testUpdateCellarRejectsNonStringLocation(): void {
		$this->requestParams(['location' => ['nested']]);
		$this->cellarService->expects($this->never())->method('updateCellar');

		$response = $this->controller()->updateCellar(2);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('location must be a string', $response->getData()['error']);
	}

	public function testLegacyPatchAcceptsLocationOnly(): void {
		$cellar = $this->cellar(1, 'Alte', 'CHF');
		$cellar->setLocation('Venthône');
		$this->requestParams(['location' => 'Venthône']);
		$this->cellarService->expects($this->once())->method('updateActiveCellar')
			->with('alice', null, null, 'Venthône', true)->willReturn($cellar);

		$response = $this->controller()->update();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($cellar, $response->getData());
	}

	public function testLegacyShowStillTargetsOldestCellar(): void {
		$cellar = $this->cellar(1, 'Alte', 'CHF');
		$this->cellarService->expects($this->once())->method('getActiveCellar')
			->with('alice')->willReturn(['cellar' => $cellar, 'shelves' => []]);

		$response = $this->controller()->show();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($cellar, $response->getData()['cellar']);
	}

	public function testLegacyCreateStillUsesCreateDefaultCellar(): void {
		$cellar = $this->cellar(1, 'Mein Weinkeller', 'EUR');
		$this->cellarService->expects($this->once())->method('createDefaultCellar')
			->with('alice')->willReturn($cellar);

		$response = $this->controller()->create();

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
	}

	public function testLegacyPatchAcceptsCurrencyOnly(): void {
		$cellar = $this->cellar(1, 'Alte', 'CHF');
		$this->requestParams(['currency' => 'CHF']);
		$this->cellarService->expects($this->once())->method('updateActiveCellar')
			->with('alice', null, 'CHF', null, false)->willReturn($cellar);

		$response = $this->controller()->update();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($cellar, $response->getData());
	}

	public function testLegacyPatchAcceptsNameAndCurrency(): void {
		$cellar = $this->cellar(1, 'Neu', 'CHF');
		$this->requestParams(['name' => ' Neu ', 'currency' => 'chf']);
		$this->cellarService->expects($this->once())->method('updateActiveCellar')
			->with('alice', 'Neu', 'chf', null, false)->willReturn($cellar);

		$response = $this->controller()->update();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	public function testLegacyCreateShelfStillUsesLegacyServiceMethod(): void {
		$shelf = new Shelf();
		$shelf->setId(12);
		$this->requestParams([
			'name' => 'Regal',
			'compartmentCount' => 1,
			'levelsConfig' => [['columnsFront' => 1, 'columnsBack' => null]],
		]);
		$this->cellarService->expects($this->once())->method('createShelf')
			->with('alice', 'Regal', 1, [['columnsFront' => 1, 'columnsBack' => null]])
			->willReturn($shelf);
		$this->cellarService->expects($this->never())->method('createShelfInCellar');

		$response = $this->controller()->createShelf();

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
	}
}
