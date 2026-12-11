<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GetSuppliersRequest;
use App\Http\Requests\Admin\StoreSupplierRequest;
use App\Http\Requests\Admin\UpdateSupplierRequest;
use App\Http\Resources\Admin\SupplierResource;
use App\Http\Resources\Admin\SupplierSelectResource;
use App\Services\Admin\SupplierService;

class SupplierController extends Controller
{
    public function __construct(protected SupplierService $service)
    {
    }

    /**
     * Display a listing of the resource.
     */
    public function index(GetSuppliersRequest $request)
    {
        $suppliers = $this->service->getAllSuppliersPaginated($request->search);
        return SupplierResource::collection($suppliers);
    }

    /**
     * Lightweight list for dropdowns.
     */
    public function select()
    {
        return SupplierSelectResource::collection($this->service->getSuppliersForSelect());
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreSupplierRequest $request)
    {
        $supplier = $this->service->createSupplier($request->validated());
        return new SupplierResource($supplier);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $supplier = $this->service->getSupplierById($id);
        return new SupplierResource($supplier);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateSupplierRequest $request, string $id)
    {
        $supplier = $this->service->updateSupplier($id, $request->validated());
        return new SupplierResource($supplier);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $this->service->deleteSupplier($id);
        return response()->noContent();
    }
}
