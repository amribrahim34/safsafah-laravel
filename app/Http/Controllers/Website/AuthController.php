<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Http\Requests\Website\Auth\GoogleLoginRequest;
use App\Http\Requests\Website\Auth\ForgotPasswordRequest;
use App\Http\Requests\Website\Auth\LoginRequest;
use App\Http\Requests\Website\Auth\RegisterRequest;
use App\Http\Requests\Website\Auth\ResetPasswordRequest;
use App\Http\Resources\Website\UserResource;
use App\Services\Website\AuthService;
use App\Services\Website\GoogleAuthService;
use App\Services\Website\PasswordResetService;
use Illuminate\Auth\AuthenticationException;
use RuntimeException;

class AuthController extends Controller
{
    protected $authService;

    public function __construct(AuthService $authService)
    {
        $this->authService = $authService;
    }

    public function login(LoginRequest $request)
    {
        try {
            $data = $this->authService->login($request->validated());

            return response()->json([
                'user' => new UserResource($data['user']),
                'token' => $data['token'],
            ]);
        } catch (AuthenticationException $e) {
            return response()->json(['message' => __('website/auth.wrong_credentials')], 401);
        }
    }

    public function register(RegisterRequest $request)
    {
        $data = $this->authService->register($request->validated());

        return response()->json([
            'user' => new UserResource($data['user']),
            'token' => $data['token'],
        ], 201);
    }

    /**
     * Sign in or sign up with a Google ID token (the "credential" from Google Identity Services).
     * Same response as login, plus is_new_user.
     */
    public function google(GoogleLoginRequest $request, GoogleAuthService $googleAuthService)
    {
        try {
            $data = $googleAuthService->authenticate($request->validated('credential'));
        } catch (AuthenticationException $e) {
            return response()->json(['message' => __('website/auth.google_invalid_token')], 401);
        } catch (RuntimeException $e) {
            report($e);

            return response()->json(['message' => __('website/auth.google_unavailable')], 503);
        }

        return response()->json([
            'user' => new UserResource($data['user']),
            'token' => $data['token'],
            'is_new_user' => $data['is_new_user'],
        ]);
    }

    /**
     * POST auth/forgot-password { email | mobile, locale? }
     * Always the same answer, whether or not the account exists.
     */
    public function forgotPassword(ForgotPasswordRequest $request, PasswordResetService $passwordResetService)
    {
        $passwordResetService->sendResetLink(
            $request->validated('email'),
            $request->validated('mobile'),
            $request->validated('locale') ?? 'ar',
        );

        return response()->json(['message' => __('website/auth.reset_link_sent')]);
    }

    /**
     * POST auth/reset-password { token, email, password, password_confirmation }
     */
    public function resetPassword(ResetPasswordRequest $request, PasswordResetService $passwordResetService)
    {
        $ok = $passwordResetService->reset(
            $request->validated('email'),
            $request->validated('token'),
            $request->validated('password'),
        );

        if (! $ok) {
            return response()->json(['message' => __('website/auth.reset_link_invalid')], 422);
        }

        return response()->json(['message' => __('website/auth.password_reset_done')]);
    }
}
