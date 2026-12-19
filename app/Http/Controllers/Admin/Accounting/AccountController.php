<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\StoreAccountRequest;
use App\Http\Resources\Admin\Accounting\AccountResource;
use App\Models\Account;
use App\Services\Admin\Accounting\AccountService;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    public function __construct(private readonly AccountService $service)
    {
    }

    /** The whole chart is small, so it is returned unpaginated. Pass active=1 for dropdowns. */
    public function index(Request $request)
    {
        return AccountResource::collection(
            $this->service->all($request->query('search'), $request->query('type'), $request->boolean('active')),
        );
    }

    public function store(StoreAccountRequest $request)
    {
        return (new AccountResource($this->service->create($request->validated())))
            ->response()
            ->setStatusCode(201);
    }

    public function update(StoreAccountRequest $request, Account $account)
    {
        return new AccountResource($this->service->update($account, $request->validated()));
    }

    public function destroy(Account $account)
    {
        $this->service->delete($account);

        return response()->noContent();
    }
}
