<?php

namespace App\Http\Requests\Concerns;

/** The card and delivery fields of a gift box, shared by the cart and order requests. */
trait GiftBoxRules
{
    /** @param  string  $prefix  '' for a single box, 'boxes.*.' inside an order */
    protected function giftBoxRules(string $prefix = '', bool $partial = false): array
    {
        $required = $partial ? 'sometimes|required' : 'required';

        return [
            $prefix.'cardFrom' => "$required|string|max:40",
            $prefix.'cardTo' => "$required|string|max:40",
            $prefix.'cardMessage' => "$required|string|max:150",
            $prefix.'neededBy' => "$required|date_format:Y-m-d",
            $prefix.'shipsToRecipient' => 'sometimes|boolean',
            $prefix.'recipientPhone' => 'nullable|string|max:20',
            // Which gift page brought the shopper. Deliberately unchecked here: an unknown value is dropped, not refused.
            $prefix.'giftPageSlug' => 'nullable',
            // Prices are the server's to decide: a request that names one is refused.
            $prefix.'price' => 'prohibited',
            $prefix.'packagingPrice' => 'prohibited',
        ];
    }

    protected function orderBoxRules(): array
    {
        return [
            'boxes' => 'sometimes|array|max:20',
            'boxes.*.boxId' => 'required|integer',
            ...$this->giftBoxRules('boxes.*.'),
        ];
    }

    public function attributes(): array
    {
        $attributes = [];
        foreach (['', 'boxes.*.'] as $prefix) {
            foreach (['cardFrom', 'cardTo', 'cardMessage', 'neededBy', 'recipientPhone'] as $field) {
                $attributes[$prefix.$field] = __('messages.gift_fields.'.$field);
            }
        }

        return $attributes;
    }
}
