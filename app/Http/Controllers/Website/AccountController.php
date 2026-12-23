<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccountDeletionService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Shared by the website and the mobile apps. */
class AccountController extends Controller
{
    public function destroy(Request $request, AccountDeletionService $accounts): Response
    {
        $user = $request->user();

        // Guest checkout hands a token to whoever types the mobile number, which proves nothing.
        abort_unless(
            $user instanceof User && ($user->currentAccessToken()->name ?? null) !== 'guest_token',
            403,
            __('website/auth.delete_needs_sign_in'),
        );

        $accounts->delete($user);

        return response()->noContent();
    }
}
