<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Tests\Unit\Controller;

use OCA\Vinarium\Controller\ProducerController;
use OCA\Vinarium\Controller\PurchaseController;
use OCA\Vinarium\Controller\TastingController;
use OCA\Vinarium\Controller\VintageController;
use OCA\Vinarium\Controller\WineController;
use OCA\Vinarium\Db\Bottle;
use OCA\Vinarium\Db\Producer;
use OCA\Vinarium\Db\Purchase;
use OCA\Vinarium\Db\Tasting;
use OCA\Vinarium\Db\Vintage;
use OCA\Vinarium\Db\Wine;
use OCA\Vinarium\Service\BottleService;
use OCA\Vinarium\Service\CellarShareService;
use OCA\Vinarium\Service\PhotoService;
use OCA\Vinarium\Service\ProducerService;
use OCA\Vinarium\Service\PurchaseService;
use OCA\Vinarium\Service\PurchaseWizardService;
use OCA\Vinarium\Service\TastingService;
use OCA\Vinarium\Service\VintageService;
use OCA\Vinarium\Service\WineService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class MobileSyncControllersTest extends TestCase {
	private const UUID_A = '11111111-1111-4111-8111-111111111111';
	private const UUID_B = '22222222-2222-4222-a222-222222222222';
	private const UUID_C = '33333333-3333-4333-9333-333333333333';

	private CellarShareService&MockObject $shares;
	private IRequest&MockObject $request;

	protected function setUp(): void {
		$this->shares = $this->createMock(CellarShareService::class);
		$this->shares->method('resolveDataOwner')->willReturnArgument(0);
		$this->request = $this->createMock(IRequest::class);
	}

	public function testProducerCreateWithExistingUuidReturnsExisting200(): void {
		$service = $this->createMock(ProducerService::class);
		$existing = new Producer();
		$existing->setId(5);
		$service->expects($this->once())->method('findByUuid')
			->with(self::UUID_A, 'alice')->willReturn($existing);
		$service->expects($this->never())->method('create');

		$controller = new ProducerController($this->request, 'alice', $service, $this->shares);
		$response = $controller->create('Domaine', uuid: self::UUID_A);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($existing, $response->getData());
	}

	public function testProducerCreateWithNewUuidPassesUuidAndReturns201(): void {
		$service = $this->createMock(ProducerService::class);
		$service->method('findByUuid')->willReturn(null);
		$created = new Producer();
		$service->expects($this->once())->method('create')
			->with('alice', 'Domaine', null, null, null, null, self::UUID_A)
			->willReturn($created);

		$controller = new ProducerController($this->request, 'alice', $service, $this->shares);
		$response = $controller->create('Domaine', uuid: self::UUID_A);

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
	}

	public function testProducerCreateWithInvalidUuidReturns400(): void {
		$service = $this->createMock(ProducerService::class);
		$service->expects($this->never())->method('findByUuid');
		$service->expects($this->never())->method('create');

		$controller = new ProducerController($this->request, 'alice', $service, $this->shares);
		$response = $controller->create('Domaine', uuid: 'not-a-uuid');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	public function testWineCreateIsIdempotentByUuid(): void {
		$service = $this->createMock(WineService::class);
		$existing = new Wine();
		$service->expects($this->once())->method('findByUuid')
			->with(self::UUID_A, 'alice')->willReturn($existing);
		$service->expects($this->never())->method('create');

		$controller = new WineController($this->request, 'alice', $service, $this->shares);
		$response = $controller->create(3, 'Cuvée', 'red', [], self::UUID_A);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($existing, $response->getData());
	}

	public function testWineCreateWithNewUuidPassesUuid(): void {
		$service = $this->createMock(WineService::class);
		$service->method('findByUuid')->willReturn(null);
		$created = new Wine();
		$service->expects($this->once())->method('create')
			->with('alice', 3, 'Cuvée', 'red', [], self::UUID_A)
			->willReturn($created);

		$controller = new WineController($this->request, 'alice', $service, $this->shares);
		$response = $controller->create(3, 'Cuvée', 'red', [], self::UUID_A);

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
	}

	public function testVintageCreateIsIdempotentByUuid(): void {
		$service = $this->createMock(VintageService::class);
		$existing = new Vintage();
		$service->expects($this->once())->method('findByUuid')
			->with(self::UUID_A, 'alice')->willReturn($existing);
		$service->expects($this->never())->method('create');

		$controller = new VintageController($this->request, 'alice', $service, $this->createMock(PhotoService::class), $this->shares);
		$response = $controller->create(3, 2020, [], self::UUID_A);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	public function testVintageCreateWithNewUuidPassesUuid(): void {
		$service = $this->createMock(VintageService::class);
		$service->method('findByUuid')->willReturn(null);
		$created = new Vintage();
		$service->expects($this->once())->method('create')
			->with('alice', 3, 2020, [], self::UUID_A)
			->willReturn($created);

		$controller = new VintageController($this->request, 'alice', $service, $this->createMock(PhotoService::class), $this->shares);
		$response = $controller->create(3, 2020, [], self::UUID_A);

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
	}

	public function testPurchaseCreateWithExistingUuidReturnsPurchaseAndBottles200(): void {
		$purchaseService = $this->createMock(PurchaseService::class);
		$bottleService = $this->createMock(BottleService::class);
		$existing = new Purchase();
		$existing->setId(42);
		$bottle = new Bottle();
		$purchaseService->expects($this->once())->method('findByUuid')
			->with(self::UUID_A, 'alice')->willReturn($existing);
		$purchaseService->expects($this->never())->method('create');
		$bottleService->expects($this->once())->method('listByPurchase')
			->with(42, 'alice')->willReturn([$bottle]);
		$bottleService->expects($this->never())->method('createBottlesForPurchase');

		$controller = new PurchaseController(
			$this->request, 'alice', $purchaseService, $bottleService,
			$this->createMock(PurchaseWizardService::class), $this->shares
		);
		$response = $controller->create(7, ['quantity' => 1], self::UUID_A);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($existing, $response->getData()['purchase']);
		$this->assertSame([$bottle], $response->getData()['bottles']);
	}

	public function testPurchaseCreateWithUuidAndBottleUuids(): void {
		$purchaseService = $this->createMock(PurchaseService::class);
		$bottleService = $this->createMock(BottleService::class);
		$purchase = new Purchase();
		$purchase->setId(42);
		$data = ['quantity' => 2, 'bottleSizeMl' => 750];
		$purchaseService->method('findByUuid')->willReturn(null);
		$purchaseService->expects($this->never())->method('create');
		$bottleService->expects($this->once())->method('createPurchaseWithBottles')
			->with('alice', 7, $data, self::UUID_A, [self::UUID_B, self::UUID_C])
			->willReturn(['purchase' => $purchase, 'bottles' => [new Bottle(), new Bottle()]]);

		$controller = new PurchaseController(
			$this->request, 'alice', $purchaseService, $bottleService,
			$this->createMock(PurchaseWizardService::class), $this->shares
		);
		$response = $controller->create(7, $data, self::UUID_A, [self::UUID_B, self::UUID_C]);

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame($purchase, $response->getData()['purchase']);
		$this->assertCount(2, $response->getData()['bottles']);
	}

	public function testPurchaseCreateRejectsWrongBottleUuidCount(): void {
		$purchaseService = $this->createMock(PurchaseService::class);
		$bottleService = $this->createMock(BottleService::class);
		$purchaseService->expects($this->never())->method('create');
		$bottleService->expects($this->never())->method('createPurchaseWithBottles');
		$bottleService->expects($this->never())->method('createBottlesForPurchase');

		$controller = new PurchaseController(
			$this->request, 'alice', $purchaseService, $bottleService,
			$this->createMock(PurchaseWizardService::class), $this->shares
		);
		$response = $controller->create(7, ['quantity' => 2], null, [self::UUID_B]);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	public function testPurchaseCreateRejectsInvalidBottleUuidFormat(): void {
		$purchaseService = $this->createMock(PurchaseService::class);
		$bottleService = $this->createMock(BottleService::class);
		$purchaseService->expects($this->never())->method('create');

		$controller = new PurchaseController(
			$this->request, 'alice', $purchaseService, $bottleService,
			$this->createMock(PurchaseWizardService::class), $this->shares
		);
		$response = $controller->create(7, ['quantity' => 1], null, ['bad-uuid']);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	public function testTastingCreateIsIdempotentByUuid(): void {
		$service = $this->createMock(TastingService::class);
		$existing = new Tasting();
		$service->expects($this->once())->method('findByUuid')
			->with(self::UUID_A, 'alice')->willReturn($existing);
		$service->expects($this->never())->method('create');

		$controller = new TastingController(
			$this->request, 'alice', $service, $this->createMock(PhotoService::class), $this->shares
		);
		$response = $controller->create(42, [], self::UUID_A);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	public function testConsumeIsIdempotentByTastingUuid(): void {
		$service = $this->createMock(TastingService::class);
		$existing = new Tasting();
		$existing->setId(7);
		$existing->setBottleId(42);
		$bottle = new Bottle();
		$service->expects($this->once())->method('findByUuid')
			->with(self::UUID_A, 'alice')->willReturn($existing);
		$service->expects($this->once())->method('getBottle')
			->with(42, 'alice')->willReturn($bottle);
		$service->expects($this->never())->method('consumeWithTasting');

		$controller = new TastingController(
			$this->request, 'alice', $service, $this->createMock(PhotoService::class), $this->shares
		);
		$response = $controller->consume(42, [], self::UUID_A);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($existing, $response->getData()['tasting']);
		$this->assertSame($bottle, $response->getData()['bottle']);
	}

	public function testConsumeWithNewUuidPassesUuid(): void {
		$service = $this->createMock(TastingService::class);
		$service->method('findByUuid')->willReturn(null);
		$result = ['bottle' => new Bottle(), 'tasting' => new Tasting()];
		$service->expects($this->once())->method('consumeWithTasting')
			->with('alice', 42, ['rating' => 8], self::UUID_A)->willReturn($result);

		$controller = new TastingController(
			$this->request, 'alice', $service, $this->createMock(PhotoService::class), $this->shares
		);
		$response = $controller->consume(42, ['rating' => 8], self::UUID_A);

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
	}

	public function testConsumeWithInvalidUuidReturns400(): void {
		$service = $this->createMock(TastingService::class);
		$service->expects($this->never())->method('consumeWithTasting');

		$controller = new TastingController(
			$this->request, 'alice', $service, $this->createMock(PhotoService::class), $this->shares
		);
		$response = $controller->consume(42, [], 'bad');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	public function testTastingGetPhotoRejectsFileNotListedOnTasting(): void {
		$service = $this->createMock(TastingService::class);
		$photoService = $this->createMock(PhotoService::class);
		$tasting = new Tasting();
		$tasting->setPhotoFileIds([5, 6]);
		$service->method('get')->with(1, 'alice')->willReturn($tasting);
		$photoService->expects($this->never())->method('serveTastingPhoto');

		$controller = new TastingController($this->request, 'alice', $service, $photoService, $this->shares);
		$response = $controller->getPhoto(1, 99);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}

	public function testTastingGetPhotoRequiresAuthentication(): void {
		$service = $this->createMock(TastingService::class);
		$controller = new TastingController(
			$this->request, null, $service, $this->createMock(PhotoService::class), $this->shares
		);
		$response = $controller->getPhoto(1, 5);
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}
}
