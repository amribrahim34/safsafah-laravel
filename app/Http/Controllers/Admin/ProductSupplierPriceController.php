<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreProductSupplierPriceRequest;
use App\Http\Requests\Admin\UpdateProductSupplierPriceRequest;
use App\Http\Resources\Admin\ProductSupplierPriceResource;
use App\Services\Admin\ProductSupplierPriceService;
use Illuminate\Http\Request;

class ProductSupplierPriceController extends Controller
{
    public function __construct(protected ProductSupplierPriceService $service)
    {
    }

    /**
     * Display every supplier price recorded for a product.
     */
    public function index(Request $request, string $product)
    {
        return ProductSupplierPriceResource::collection($this->service->getPricesForProduct($product));
    }

    /**
     * Record a supplier's price for a product.
     */
    public function store(StoreProductSupplierPriceRequest $request, string $product)
    {
        $price = $this->service->createPrice($product, $request->validated());

        return (new ProductSupplierPriceResource($price))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Update a supplier price and stamp it as checked.
     */
    public function update(UpdateProductSupplierPriceRequest $request, string $supplierPrice)
    {
        $price = $this->service->updatePrice($supplierPrice, $request->validated());
        return new ProductSupplierPriceResource($price);
    }

    /**
     * Stamp a supplier price as checked now without changing it.
     */
    public function markChecked(Request $request, string $supplierPrice)
    {
        return new ProductSupplierPriceResource($this->service->markChecked($supplierPrice));
    }

    /**
     * Remove a supplier price.
     */
    public function destroy(string $supplierPrice)
    {
        $this->service->deletePrice($supplierPrice);
        return response()->noContent();
    }
}
