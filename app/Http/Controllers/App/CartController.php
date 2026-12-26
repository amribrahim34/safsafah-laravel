<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\Cart\AddToCartRequest;
use App\Http\Requests\App\Cart\ApplyPromoCodeRequest;
use App\Http\Requests\App\Cart\UpdateCartItemRequest;
use App\Http\Resources\App\CartResource;
use App\Services\Website\CartService;
use Illuminate\Http\Request;

class CartController extends Controller
{
    protected $cartService;

    public function __construct(CartService $cartService)
    {
        $this->cartService = $cartService;
    }

    public function index(Request $request)
    {
        $cart = $this->cartService->getCart($request->user());
        return new CartResource($cart);
    }

    public function store(AddToCartRequest $request)
    {
        $cart = $this->cartService->addItem($request->user(), $request->validated());
        return new CartResource($cart);
    }

    public function update(UpdateCartItemRequest $request, $cartItem)
    {
        // Note: Route model binding for $cartItem might need adjustement if we want to ensure it belongs to user's cart
        // But for simplicity, we pass ID and service checks ownership
        $cart = $this->cartService->updateItem($request->user(), $cartItem, $request->validated());
        return new CartResource($cart);
    }

    public function destroy(Request $request, $cartItem)
    {
        $cart = $this->cartService->removeItem($request->user(), $cartItem);
        return new CartResource($cart);
    }

    public function removePromoCode(Request $request)
    {
        return new CartResource($this->cartService->removePromo($request->user()));
    }

    public function applyPromoCode(ApplyPromoCodeRequest $request)
    {
        // The app keeps gift boxes on the phone and sends them with the order, so it names them here too.
        $data = $request->validated();
        $boxLines = $this->cartService->boxLines(array_column($data['boxes'] ?? [], 'boxId'));
        $cart = $this->cartService->applyPromo($request->user(), $data['code'], extra: $boxLines);

        return (new CartResource($cart))->withBoxLines($boxLines);
    }
}
