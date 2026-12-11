<?php

namespace App\Services\Admin;

use App\Models\Supplier;

class SupplierService
{
    public function getAllSuppliersPaginated($search = null)
    {
        return Supplier::query()
            ->search($search)
            ->withCount('productPrices')
            ->orderBy('name')
            ->paginate(15);
    }

    public function getSuppliersForSelect()
    {
        return Supplier::query()
            ->orderBy('name')
            ->get(['id', 'name', 'is_active']);
    }

    public function getSupplierById($id): Supplier
    {
        return Supplier::query()
            ->withCount('productPrices')
            ->findOrFail($id);
    }

    public function createSupplier($data): Supplier
    {
        return Supplier::create($data);
    }

    public function updateSupplier($id, $data): Supplier
    {
        $supplier = Supplier::findOrFail($id);
        $supplier->update($data);

        return $supplier;
    }

    public function deleteSupplier($id)
    {
        $supplier = Supplier::findOrFail($id);

        return $supplier->delete();
    }
}
